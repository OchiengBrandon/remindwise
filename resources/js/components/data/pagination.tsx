import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/lib/i18n';

export type PageMeta = {
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

/** Previous/next pager for Laravel length-aware paginators (hidden on a single page). */
export function SimplePagination({ page }: { page: PageMeta }) {
    const __ = useTrans();
    if (page.last_page <= 1) return null;

    const step = (url: string | null, label: string, icon: React.ReactNode) => (
        <Button variant="outline" size="icon" disabled={!url} asChild={!!url} aria-label={label}>
            {url ? (
                <Link href={url} preserveState preserveScroll>
                    {icon}
                </Link>
            ) : (
                icon
            )}
        </Button>
    );

    return (
        <nav className="flex items-center justify-end gap-2 text-sm" aria-label={__('Pagination')}>
            <span className="text-muted-foreground">
                {__('Page :current of :last', { current: page.current_page, last: page.last_page })}
            </span>
            {step(page.prev_page_url, __('Previous page'), <ChevronLeft className="size-4" />)}
            {step(page.next_page_url, __('Next page'), <ChevronRight className="size-4" />)}
        </nav>
    );
}
