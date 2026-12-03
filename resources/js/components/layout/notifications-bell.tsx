import { router, usePage } from '@inertiajs/react';
import { Bell, CheckCheck } from 'lucide-react';
import { useEffect, useState } from 'react';
import { formatLastActive } from '@/components/browser-sessions';
import { Button } from '@/components/ui/button';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { useLive } from '@/hooks/use-live';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { index as notificationsIndex, read as readOne, readAll } from '@/routes/notifications';

type Item = {
    id: string;
    title: string;
    body: string | null;
    url: string | null;
    read: boolean;
    at: string;
};

function csrf(): string {
    return decodeURIComponent(
        document.cookie
            .split('; ')
            .find((c) => c.startsWith('XSRF-TOKEN='))
            ?.split('=')[1] ?? '',
    );
}

/** In-app notifications for the active workspace; unread count refreshes live (spec 23 §2). */
export function NotificationsBell() {
    const __ = useTrans();
    const { notifications_unread: unread, locale } = usePage().props;
    const [open, setOpen] = useState(false);
    const [items, setItems] = useState<Item[] | null>(null);
    const [failed, setFailed] = useState(false);

    useLive('notifications', () => router.reload({ only: ['notifications_unread'] }));

    const load = () => {
        setFailed(false);
        fetch(notificationsIndex.url(), { headers: { Accept: 'application/json' } })
            .then((r) => (r.ok ? r.json() : Promise.reject(new Error(String(r.status)))))
            .then((json: { items: Item[] }) => setItems(json.items))
            .catch(() => setFailed(true));
    };

    useEffect(() => {
        if (open) load();
    }, [open]);

    const post = (url: string) =>
        fetch(url, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': csrf() },
        }).then(() => {
            load();
            router.reload({ only: ['notifications_unread'] });
        });

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    className="relative size-10 bg-card hover:bg-accent"
                    aria-label={
                        unread > 0
                            ? __(':count unread notifications', { count: unread })
                            : __('Notifications')
                    }
                >
                    <Bell className="size-5" />
                    {unread > 0 && (
                        <span className="absolute -end-0.5 -top-0.5 inline-flex min-w-5 items-center justify-center rounded-full bg-brand-accent px-1 text-[10px] leading-5 font-semibold text-brand-accent-foreground">
                            {unread > 99 ? '99+' : unread}
                        </span>
                    )}
                </Button>
            </PopoverTrigger>
            <PopoverContent align="end" className="w-80 p-0">
                <div className="flex items-center justify-between border-b px-3 py-2">
                    <p className="text-sm font-medium">{__('Notifications')}</p>
                    <Button
                        variant="ghost"
                        size="xs"
                        disabled={unread === 0}
                        onClick={() => post(readAll.url())}
                    >
                        <CheckCheck className="size-3.5" aria-hidden />
                        {__('Mark all read')}
                    </Button>
                </div>
                <div className="max-h-96 overflow-y-auto">
                    {failed ? (
                        <p className="p-4 text-sm text-destructive" role="alert">
                            {__('Could not load notifications.')}{' '}
                            <button type="button" className="underline" onClick={load}>
                                {__('Retry')}
                            </button>
                        </p>
                    ) : items === null ? (
                        <p className="p-4 text-sm text-muted-foreground" role="status">
                            {__('Loading…')}
                        </p>
                    ) : items.length === 0 ? (
                        <p className="p-6 text-center text-sm text-muted-foreground">
                            {__('You are all caught up.')}
                        </p>
                    ) : (
                        <ul>
                            {items.map((item) => (
                                <li key={item.id}>
                                    <button
                                        type="button"
                                        className={cn(
                                            'flex w-full gap-2 border-b px-3 py-2 text-start text-sm hover:bg-accent',
                                            !item.read && 'bg-primary/5',
                                        )}
                                        onClick={() => {
                                            if (!item.read)
                                                void post(readOne.url({ notification: item.id }));
                                            if (item.url) router.visit(item.url);
                                        }}
                                    >
                                        {!item.read && (
                                            <span
                                                className="mt-1.5 size-2 shrink-0 rounded-full bg-primary"
                                                aria-label={__('Unread')}
                                            />
                                        )}
                                        <span className="min-w-0 flex-1">
                                            <span className="block font-medium">{item.title}</span>
                                            {item.body && (
                                                <span className="line-clamp-2 block text-muted-foreground">
                                                    {item.body}
                                                </span>
                                            )}
                                            <span className="text-xs text-muted-foreground">
                                                {formatLastActive(item.at, locale)}
                                            </span>
                                        </span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </PopoverContent>
        </Popover>
    );
}
