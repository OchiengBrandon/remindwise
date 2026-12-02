import { useCallback, useEffect, useRef, useState } from 'react';

/**
 * Autosaves a form draft to localStorage (per user + form key) and restores it — a per-viewer
 * convenience for long forms (spec 18 §3). Storage failures are ignored; the form still works.
 */
export function useLocalDraft<T>(key: string, initial: T, delay = 800) {
    const storageKey = `rw.draft.${key}`;
    const [restored, setRestored] = useState<T | null>(() => {
        try {
            const raw = window.localStorage.getItem(storageKey);
            return raw ? (JSON.parse(raw) as T) : null;
        } catch {
            return null;
        }
    });
    const timer = useRef<number | undefined>(undefined);

    const save = useCallback(
        (value: T) => {
            window.clearTimeout(timer.current);
            timer.current = window.setTimeout(() => {
                try {
                    window.localStorage.setItem(storageKey, JSON.stringify(value));
                } catch {
                    // storage unavailable
                }
            }, delay);
        },
        [storageKey, delay],
    );

    const clear = useCallback(() => {
        window.clearTimeout(timer.current);
        setRestored(null);
        try {
            window.localStorage.removeItem(storageKey);
        } catch {
            // storage unavailable
        }
    }, [storageKey]);

    useEffect(() => () => window.clearTimeout(timer.current), []);

    return { draft: restored ?? initial, hasDraft: restored !== null, save, clear };
}
