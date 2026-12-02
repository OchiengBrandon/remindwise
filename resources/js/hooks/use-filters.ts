import { router } from '@inertiajs/react';
import { useCallback, useState } from 'react';

export type FilterValues = Record<string, string | string[] | undefined>;

/** Serialises filters into a query string (empty values dropped, arrays as key[]). */
export function filtersToQuery(filters: FilterValues): Record<string, string | string[]> {
    const out: Record<string, string | string[]> = {};
    for (const [key, value] of Object.entries(filters)) {
        if (value === undefined || value === '' || (Array.isArray(value) && value.length === 0))
            continue;
        out[key] = value;
    }
    return out;
}

/** Filter state kept in the URL (shareable, back-button friendly) and applied with a partial reload. */
export function useFilters(initial: FilterValues, options: { only?: string[] } = {}) {
    const [filters, setFilters] = useState<FilterValues>(initial);

    const apply = useCallback(
        (next: FilterValues) => {
            setFilters(next);
            router.get(window.location.pathname, filtersToQuery(next), {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: options.only,
            });
        },
        [options.only],
    );

    return {
        filters,
        set: (key: string, value: string | string[] | undefined) =>
            apply({ ...filters, [key]: value }),
        reset: () => apply({}),
        apply,
    };
}
