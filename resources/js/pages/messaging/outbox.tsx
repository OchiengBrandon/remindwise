import { Head, Link, router } from '@inertiajs/react';
import { RotateCcw, Send, Trash2, XCircle } from 'lucide-react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { SimplePagination, type PageMeta } from '@/components/data/pagination';
import { EmptyState } from '@/components/foundation/states';
import { PageHeader } from '@/components/layout/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Sheet, SheetContent, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { useLive } from '@/hooks/use-live';
import { useTrans } from '@/lib/i18n';
import { useCan } from '@/lib/permissions';
import {
    cancel,
    deleteFailed,
    events as eventsRoute,
    index,
    retry,
    retryFailed,
} from '@/routes/outbox';
import { show as personShow } from '@/routes/people';
import { create as sendCreate } from '@/routes/send';

type Row = {
    id: string;
    to: string;
    person_id: string | null;
    person_name: string | null;
    body: string;
    status: string;
    skip_reason: string | null;
    category: string;
    source_type: string;
    segments: number;
    template_key: string | null;
    scheduled_for: string;
    submitted_at: string | null;
    delivered_at: string | null;
    error: string | null;
    created_at: string;
};
type Event = { type: string; at: string; data: Record<string, unknown> | null };

const tone: Record<string, 'default' | 'secondary' | 'destructive' | 'outline'> = {
    delivered: 'default',
    failed: 'destructive',
    rejected: 'destructive',
    expired: 'destructive',
    skipped: 'secondary',
    cancelled: 'secondary',
};
const STATUSES = [
    'scheduled',
    'queued',
    'submitted',
    'delivered',
    'failed',
    'skipped',
    'cancelled',
];

export default function Outbox({
    messages,
    filters,
    counts,
    failed_total: failedTotal,
}: {
    messages: PageMeta & { data: Row[]; total: number };
    filters: { status: string | null; q: string; batch: string | null; category: string | null };
    counts: Record<string, number>;
    failed_total: number;
}) {
    const __ = useTrans();
    const can = useCan();
    const [q, setQ] = useState(filters.q);
    const [open, setOpen] = useState<Row | null>(null);
    const [timeline, setTimeline] = useState<Event[]>([]);
    useLive('messages', () => router.reload({ only: ['messages', 'counts', 'failed_total'] }));
    const go = (next: Record<string, string | null | undefined>) =>
        router.get(
            index.url(),
            Object.fromEntries(Object.entries({ ...filters, q, ...next }).filter(([, v]) => v)),
            { preserveState: true, preserveScroll: true },
        );
    const dt = (v: string | null) =>
        v ? new Date(v).toLocaleString([], { dateStyle: 'short', timeStyle: 'short' }) : '—';

    const openRow = (row: Row) => {
        setOpen(row);
        setTimeline([]);
        fetch(eventsRoute.url({ message: row.id }), { headers: { Accept: 'application/json' } })
            .then((r) => r.json())
            .then(setTimeline)
            .catch(() => undefined);
    };

    return (
        <>
            <Head title={__('Message log')} />
            <div className="flex flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title={__('Message log')}
                    description={__(':count messages', { count: messages.total })}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {failedTotal > 0 && can('messages.delete') && (
                                <ConfirmDialog
                                    trigger={
                                        <Button size="sm" variant="outline">
                                            <Trash2 className="size-4" />
                                            {__('Delete all failed')}
                                        </Button>
                                    }
                                    title={__('Delete all failed messages?')}
                                    description={__(
                                        ':count failed messages and their history will be removed from the log. This cannot be undone.',
                                        { count: failedTotal },
                                    )}
                                    confirmText={String(failedTotal)}
                                    confirmLabel={__('Delete')}
                                    onConfirm={(close) =>
                                        router.delete(deleteFailed.url(), {
                                            data: {
                                                category: filters.category,
                                                batch: filters.batch,
                                            },
                                            preserveScroll: true,
                                            onFinish: close,
                                        })
                                    }
                                />
                            )}
                            {failedTotal > 0 && can('messages.send') && (
                                <ConfirmDialog
                                    destructive={false}
                                    trigger={
                                        <Button size="sm" variant="outline">
                                            <RotateCcw className="size-4" />
                                            {__('Retry all failed (:count)', {
                                                count: failedTotal,
                                            })}
                                        </Button>
                                    }
                                    title={__('Retry all failed messages?')}
                                    description={__(
                                        ':count failed messages will be sent again now. Each one uses SMS credit again.',
                                        { count: failedTotal },
                                    )}
                                    confirmLabel={__('Retry all')}
                                    onConfirm={(close) =>
                                        router.post(
                                            retryFailed.url(),
                                            {
                                                category: filters.category,
                                                batch: filters.batch,
                                            },
                                            { preserveScroll: true, onFinish: close },
                                        )
                                    }
                                />
                            )}
                            <Button size="sm" asChild>
                                <Link href={sendCreate.url()}>
                                    <Send className="size-4" />
                                    {__('Send SMS')}
                                </Link>
                            </Button>
                        </div>
                    }
                />
                <div className="flex flex-wrap items-center gap-2">
                    <Input
                        type="search"
                        className="sm:max-w-xs"
                        placeholder={__('Search phone number…')}
                        aria-label={__('Search')}
                        value={q}
                        onChange={(e) => setQ(e.target.value)}
                        onKeyDown={(e) => e.key === 'Enter' && go({ q })}
                    />
                    <Button
                        size="sm"
                        variant={filters.status ? 'outline' : 'default'}
                        onClick={() => go({ status: null })}
                    >
                        {__('All')}
                    </Button>
                    {STATUSES.map((s) => (
                        <Button
                            key={s}
                            size="sm"
                            variant={filters.status === s ? 'default' : 'outline'}
                            onClick={() => go({ status: s })}
                        >
                            {__(`message.${s}`)}
                            {counts[s] ? (
                                <span className="ms-1 text-xs opacity-70">{counts[s]}</span>
                            ) : null}
                        </Button>
                    ))}
                    {filters.batch && (
                        <Badge variant="secondary" className="gap-1">
                            {__('This send only')}
                            <button
                                type="button"
                                aria-label={__('Clear')}
                                onClick={() => go({ batch: null })}
                            >
                                <XCircle className="size-3" />
                            </button>
                        </Badge>
                    )}
                </div>
                {messages.data.length === 0 ? (
                    <EmptyState
                        title={__('No messages')}
                        description={__('Messages you send and reminders appear here.')}
                    />
                ) : (
                    <ul className="divide-y rounded-2xl border">
                        {messages.data.map((m) => (
                            <li key={m.id}>
                                <button
                                    type="button"
                                    onClick={() => openRow(m)}
                                    className="grid w-full gap-1 p-3 text-start text-sm hover:bg-muted/30"
                                >
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-medium">{m.person_name ?? m.to}</span>
                                        {m.person_name && (
                                            <span className="font-mono text-xs text-muted-foreground">
                                                {m.to}
                                            </span>
                                        )}
                                        <Badge variant={tone[m.status] ?? 'outline'}>
                                            {__(`message.${m.status}`)}
                                        </Badge>
                                        {m.skip_reason && (
                                            <span className="text-xs text-muted-foreground">
                                                {__(`skip.${m.skip_reason}`, { count: 1 })}
                                            </span>
                                        )}
                                        <span className="ms-auto text-xs text-muted-foreground">
                                            {dt(
                                                m.status === 'scheduled'
                                                    ? m.scheduled_for
                                                    : m.created_at,
                                            )}
                                        </span>
                                    </div>
                                    <p className="line-clamp-2 text-muted-foreground">{m.body}</p>
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
                <SimplePagination page={messages} />
            </div>
            <Sheet open={open !== null} onOpenChange={(o) => !o && setOpen(null)}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
                    <SheetHeader>
                        <SheetTitle>{open?.person_name ?? open?.to}</SheetTitle>
                    </SheetHeader>
                    {open && (
                        <div className="grid gap-4 px-4 pb-6 text-sm">
                            <p className="rounded-md bg-muted/40 p-3 whitespace-pre-wrap">
                                {open.body}
                            </p>
                            <dl className="grid grid-cols-[8rem_1fr] gap-1">
                                <dt className="text-muted-foreground">{__('Status')}</dt>
                                <dd>{__(`message.${open.status}`)}</dd>
                                <dt className="text-muted-foreground">{__('Category')}</dt>
                                <dd>{__(`category.${open.category}`)}</dd>
                                <dt className="text-muted-foreground">{__('SMS parts')}</dt>
                                <dd>{open.segments}</dd>
                                <dt className="text-muted-foreground">{__('Scheduled for')}</dt>
                                <dd>{dt(open.scheduled_for)}</dd>
                                <dt className="text-muted-foreground">{__('Delivered')}</dt>
                                <dd>{dt(open.delivered_at)}</dd>
                                {open.error && (
                                    <>
                                        <dt className="text-muted-foreground">{__('Error')}</dt>
                                        <dd className="text-destructive">{open.error}</dd>
                                    </>
                                )}
                            </dl>
                            <ol className="grid gap-1 border-s ps-3">
                                {timeline.map((e, i) => (
                                    <li key={i} className="text-xs">
                                        <span className="font-medium">{e.type}</span> · {dt(e.at)}
                                    </li>
                                ))}
                            </ol>
                            <div className="flex flex-wrap gap-2">
                                {open.person_id && (
                                    <Button variant="outline" size="sm" asChild>
                                        <Link href={personShow.url({ person: open.person_id })}>
                                            {__('Open record')}
                                        </Link>
                                    </Button>
                                )}
                                {['failed', 'rejected', 'expired', 'unknown'].includes(
                                    open.status,
                                ) && (
                                    <Button
                                        size="sm"
                                        onClick={() =>
                                            router.post(
                                                retry.url({ message: open.id }),
                                                {},
                                                {
                                                    preserveScroll: true,
                                                    onSuccess: () => setOpen(null),
                                                },
                                            )
                                        }
                                    >
                                        <RotateCcw className="size-4" />
                                        {__('Retry')}
                                    </Button>
                                )}
                                {['scheduled', 'queued'].includes(open.status) && (
                                    <Button
                                        size="sm"
                                        variant="destructive"
                                        onClick={() =>
                                            router.post(
                                                cancel.url({ message: open.id }),
                                                {},
                                                {
                                                    preserveScroll: true,
                                                    onSuccess: () => setOpen(null),
                                                },
                                            )
                                        }
                                    >
                                        {__('Cancel')}
                                    </Button>
                                )}
                            </div>
                        </div>
                    )}
                </SheetContent>
            </Sheet>
        </>
    );
}
