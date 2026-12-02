import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

export type CursorPage<T> = { data: T[]; next_cursor: string | null };

/**
 * Infinite scrolling over a cursor-paginated Inertia prop: loads the next page with a partial
 * reload and appends it (spec 18 §3 "infinite scroll or pagination").
 */
export function useInfiniteInertia<T>(propName: string, page: CursorPage<T>) {
    const [items, setItems] = useState<T[]>(page.data);
    const [cursor, setCursor] = useState<string | null>(page.next_cursor);
    const [loading, setLoading] = useState(false);

    useEffect(() => {
        setItems(page.data);
        setCursor(page.next_cursor);
    }, [page]);

    const loadMore = () => {
        if (!cursor || loading) return;
        setLoading(true);
        router.reload({
            only: [propName],
            data: { cursor },
            preserveUrl: true,
            onSuccess: (next) => {
                const fresh = next.props[propName] as CursorPage<T> | undefined;
                if (fresh) {
                    setItems((prev) => [...prev, ...fresh.data]);
                    setCursor(fresh.next_cursor);
                }
            },
            onFinish: () => setLoading(false),
        });
    };

    return { items, hasMore: cursor !== null, loading, loadMore };
}
