import type { PendingVisit } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

/** Delay before the bar appears, so fast (prefetched) visits never flash it. */
export const SHOW_AFTER_MS = 180;

/** Next width for the indeterminate trickle: approaches but never reaches 90%. */
export function trickle(width: number): number {
    return Math.min(90, width + (90 - width) * 0.12);
}

/**
 * Thin top progress bar for Inertia navigation, in the tenant's primary colour (spec 23 §8).
 * Uses real upload progress when the request reports it.
 */
export function PageLoader() {
    const [width, setWidth] = useState<number | null>(null);
    const showTimer = useRef<number | undefined>(undefined);
    const trickleTimer = useRef<number | undefined>(undefined);
    const active = useRef<PendingVisit | null>(null);

    useEffect(() => {
        const stopTimers = () => {
            window.clearTimeout(showTimer.current);
            window.clearInterval(trickleTimer.current);
        };

        // Only foreground visits drive the bar; polls, prefetches and async reloads stay silent.
        const offStart = router.on('start', (event) => {
            const { visit } = event.detail;
            if (visit.prefetch || !visit.showProgress) return;
            active.current = visit;
            stopTimers();
            showTimer.current = window.setTimeout(() => {
                setWidth(8);
                trickleTimer.current = window.setInterval(
                    () => setWidth((w) => (w === null ? w : trickle(w))),
                    200,
                );
            }, SHOW_AFTER_MS);
        });
        const offProgress = router.on('progress', (event) => {
            if (active.current === null) return;
            const pct = event.detail.progress?.percentage;
            if (pct !== undefined)
                setWidth((w) => (w === null ? w : Math.max(w, Math.min(90, pct))));
        });
        const offFinish = router.on('finish', (event) => {
            if (event.detail.visit !== active.current) return;
            active.current = null;
            stopTimers();
            setWidth((w) => (w === null ? null : 100));
            window.setTimeout(() => setWidth(null), 200);
        });

        return () => {
            stopTimers();
            offStart();
            offProgress();
            offFinish();
        };
    }, []);

    if (width === null) return null;

    return (
        <div
            role="progressbar"
            aria-valuemin={0}
            aria-valuemax={100}
            aria-valuenow={Math.round(width)}
            className="pointer-events-none fixed inset-x-0 top-0 z-[60] h-0.5"
        >
            <div
                className="h-full bg-primary transition-[width] duration-200 ease-out motion-reduce:transition-none"
                style={{ width: `${width}%` }}
            />
        </div>
    );
}
