import { usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { live } from '@/routes';

/**
 * Live updates (spec 23 §7). Every open page shares one small checker that asks the server, every
 * `runtime.live.poll_seconds` while the tab is visible, whether the channels it follows have changed
 * (`messages`, `inbox`, `notifications`). Only a changed channel triggers its callback, which usually
 * reloads just that part of the page. Works on shared hosting without websockets.
 */

type Listener = { channel: string; callback: () => void };

const listeners = new Set<Listener>();
const lastStamps = new Map<string, string>();
let timer: number | null = null;
let intervalMs = 0;
let tenantSlug: string | null = null;
let inFlight = false;

export function changedChannels(
    previous: ReadonlyMap<string, string>,
    next: Record<string, string>,
): string[] {
    return Object.entries(next)
        .filter(([channel, stamp]) => previous.has(channel) && previous.get(channel) !== stamp)
        .map(([channel]) => channel);
}

async function check(): Promise<void> {
    if (inFlight || tenantSlug === null || listeners.size === 0) return;
    if (document.visibilityState !== 'visible' || !navigator.onLine) return;
    const channels = [...new Set([...listeners].map((l) => l.channel))];
    inFlight = true;
    try {
        const response = await fetch(
            live.url({ tenant: tenantSlug }, { query: { channels: channels.join(',') } }),
            { headers: { Accept: 'application/json' }, credentials: 'same-origin' },
        );
        if (!response.ok) return;
        const { stamps } = (await response.json()) as { stamps: Record<string, string> };
        const changed = changedChannels(lastStamps, stamps);
        for (const [channel, stamp] of Object.entries(stamps)) lastStamps.set(channel, stamp);
        for (const listener of listeners) {
            if (changed.includes(listener.channel)) listener.callback();
        }
    } catch {
        // Network blip: the next tick tries again.
    } finally {
        inFlight = false;
    }
}

function restart(ms: number): void {
    if (timer !== null) window.clearInterval(timer);
    intervalMs = ms;
    timer = window.setInterval(() => void check(), ms);
}

function onVisible(): void {
    if (document.visibilityState === 'visible') void check();
}

export function useLive(channel: string, onUpdate: () => void): void {
    const { runtime, tenant } = usePage().props;
    const callback = useRef(onUpdate);
    callback.current = onUpdate;
    const slug = tenant?.in_context ? tenant.slug : null;
    const seconds = Math.max(2, runtime?.live.poll_seconds ?? 5);

    useEffect(() => {
        if (slug === null) return;
        if (tenantSlug !== slug) {
            tenantSlug = slug;
            lastStamps.clear();
        }
        const listener: Listener = { channel, callback: () => callback.current() };
        listeners.add(listener);
        if (timer === null || intervalMs !== seconds * 1000) restart(seconds * 1000);
        if (listeners.size === 1) document.addEventListener('visibilitychange', onVisible);
        // Learn the current stamps straight away, so the first change is noticed.
        void check();

        return () => {
            listeners.delete(listener);
            if (listeners.size === 0) {
                if (timer !== null) window.clearInterval(timer);
                timer = null;
                document.removeEventListener('visibilitychange', onVisible);
            }
        };
    }, [channel, slug, seconds]);
}
