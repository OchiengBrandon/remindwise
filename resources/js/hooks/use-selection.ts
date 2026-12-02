import { useCallback, useMemo, useState } from 'react';

/**
 * Row selection with shift-click range and "select all matching" (spec 23 §3 DataTable).
 * `allMatching` means the selection covers every row of the query, not just the loaded page.
 */
export function useSelection<K extends string | number>(orderedKeys: K[]) {
    const [selected, setSelected] = useState<Set<K>>(new Set());
    const [anchor, setAnchor] = useState<K | null>(null);
    const [allMatching, setAllMatching] = useState(false);

    const toggle = useCallback(
        (key: K, opts: { range?: boolean } = {}) => {
            setAllMatching(false);
            setSelected((prev) => {
                const next = new Set(prev);
                if (opts.range && anchor !== null) {
                    const a = orderedKeys.indexOf(anchor);
                    const b = orderedKeys.indexOf(key);
                    if (a >= 0 && b >= 0) {
                        const on = !prev.has(key);
                        for (const k of orderedKeys.slice(Math.min(a, b), Math.max(a, b) + 1)) {
                            if (on) next.add(k);
                            else next.delete(k);
                        }
                        return next;
                    }
                }
                if (next.has(key)) next.delete(key);
                else next.add(key);
                return next;
            });
            setAnchor(key);
        },
        [anchor, orderedKeys],
    );

    const allOnPage = orderedKeys.length > 0 && orderedKeys.every((k) => selected.has(k));

    return useMemo(
        () => ({
            selected,
            count: selected.size,
            allOnPage,
            allMatching,
            isSelected: (key: K) => allMatching || selected.has(key),
            toggle,
            togglePage: () => setSelected(allOnPage ? new Set() : new Set(orderedKeys)),
            selectAllMatching: () => {
                setSelected(new Set(orderedKeys));
                setAllMatching(true);
            },
            clear: () => {
                setSelected(new Set());
                setAllMatching(false);
                setAnchor(null);
            },
        }),
        [selected, allOnPage, allMatching, toggle, orderedKeys],
    );
}
