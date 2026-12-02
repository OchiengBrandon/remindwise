import { useEffect, useState } from 'react';

/** Debounced copy of a value (search inputs use 250 ms per spec 23 speed rules). */
export function useDebounce<T>(value: T, delay = 250): T {
    const [debounced, setDebounced] = useState(value);
    useEffect(() => {
        const t = window.setTimeout(() => setDebounced(value), delay);
        return () => window.clearTimeout(t);
    }, [value, delay]);
    return debounced;
}
