import { usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

/**
 * Live updates with one API for both runtime modes (spec 23 §7): on shared hosting it polls every
 * `runtime.live.poll_seconds`; on vps the Reverb transport triggers the same callback when
 * broadcasting is wired (the poll stays as a safety net, at a slower cadence).
 */
export function useLive(channel: string, onUpdate: () => void): void {
    const { runtime } = usePage().props;
    const callback = useRef(onUpdate);
    callback.current = onUpdate;

    useEffect(() => {
        const seconds =
            Math.max(5, runtime?.live.poll_seconds ?? 15) *
            (runtime?.live.transport === 'reverb' ? 4 : 1);
        const timer = window.setInterval(() => {
            if (document.visibilityState === 'visible') callback.current();
        }, seconds * 1000);
        return () => window.clearInterval(timer);
    }, [channel, runtime?.live.poll_seconds, runtime?.live.transport]);
}
