import { Head, router, usePage, usePoll } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, RefreshCw, RotateCcw, Trash2, XCircle } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import type { PageMeta } from '@/components/data/pagination';
import { SimplePagination } from '@/components/data/pagination';
import { RelativeTime } from '@/components/foundation/display';
import { EmptyState } from '@/components/foundation/states';
import { PageHeader } from '@/components/layout/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useDebounce } from '@/hooks/use-debounce';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { index } from '@/routes/platform/system';
import { destroy, flush, retry, retryAll } from '@/routes/platform/system/failed-jobs';

export type HealthStatus = 'ok' | 'warning' | 'failing';

type CheckRow = {
    key: string;
    label: string;
    status: HealthStatus;
    summary: string;
    meta: Record<string, unknown>;
    duration_ms: number;
};

type QueueRow = { queue: string; size: number; lag_seconds: number; status: HealthStatus };

type FailedJob = {
    uuid: string;
    queue: string;
    connection: string;
    job: string;
    tenant_id: string | null;
    exception: string;
    failed_at: string;
};

type Props = {
    report: { status: HealthStatus; checked_at: string; checks: CheckRow[] };
    failed_jobs: PageMeta & { data: FailedJob[]; total: number };
    filters: { queue: string | null; search: string | null };
    queues: string[];
    runtime_mode: string;
    can_manage: boolean;
};

const ALL = '__all';

export const statusStyle: Record<HealthStatus, { icon: typeof CheckCircle2; className: string }> = {
    ok: { icon: CheckCircle2, className: 'text-success' },
    warning: { icon: AlertTriangle, className: 'text-warning' },
    failing: { icon: XCircle, className: 'text-destructive' },
};

/** Queue rows from the `queues` check meta (empty when the check could not run). */
export function queueRows(checks: CheckRow[]): QueueRow[] {
    const meta = checks.find((c) => c.key === 'queues')?.meta;
    return Array.isArray(meta?.queues) ? (meta.queues as QueueRow[]) : [];
}

function StatusIcon({ status, label }: { status: HealthStatus; label: string }) {
    const { icon: Icon, className } = statusStyle[status];
    return <Icon className={cn('size-5 shrink-0', className)} aria-label={label} />;
}

export default function SystemHealth({
    report,
    failed_jobs,
    filters,
    queues,
    runtime_mode,
    can_manage,
}: Props) {
    const __ = useTrans();
    const { runtime } = usePage().props;
    const statusLabel: Record<HealthStatus, string> = {
        ok: __('Healthy'),
        warning: __('Warning'),
        failing: __('Failing'),
    };
    const [search, setSearch] = useState(filters.search ?? '');
    const [refreshing, setRefreshing] = useState(false);
    const debounced = useDebounce(search, 300);

    usePoll(runtime.live.poll_seconds * 1000, { only: ['report'] });

    const applyFilters = (next: { queue?: string | null; search?: string }) => {
        const query = {
            queue: next.queue !== undefined ? next.queue : filters.queue,
            search: next.search ?? debounced,
        };
        router.get(index.url(), Object.fromEntries(Object.entries(query).filter(([, v]) => v)), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['failed_jobs', 'filters'],
        });
    };

    useEffect(() => {
        if (debounced !== (filters.search ?? '')) applyFilters({ search: debounced });
        // eslint-disable-next-line react-hooks/exhaustive-deps -- only a new debounced term triggers a reload
    }, [debounced]);

    const refresh = () => {
        setRefreshing(true);
        router.reload({ only: ['report', 'failed_jobs'], onFinish: () => setRefreshing(false) });
    };

    const queueTable = queueRows(report.checks);

    return (
        <>
            <Head title={__('System health')} />
            <div className="flex flex-col gap-6">
                <PageHeader
                    title={__('System health')}
                    description={
                        <span className="inline-flex flex-wrap items-center gap-x-2">
                            <span>{__('Runtime mode: :mode', { mode: runtime_mode })}</span>
                            <span aria-hidden>·</span>
                            <span>
                                {__('Checked')} <RelativeTime value={report.checked_at} />
                            </span>
                        </span>
                    }
                    actions={
                        <>
                            <Badge
                                variant={
                                    report.status === 'failing'
                                        ? 'destructive'
                                        : report.status === 'warning'
                                          ? 'secondary'
                                          : 'outline'
                                }
                                className="gap-1.5"
                            >
                                <StatusIcon
                                    status={report.status}
                                    label={statusLabel[report.status]}
                                />
                                {statusLabel[report.status]}
                            </Badge>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={refresh}
                                disabled={refreshing}
                            >
                                <RefreshCw className={cn('size-4', refreshing && 'animate-spin')} />
                                {__('Refresh')}
                            </Button>
                        </>
                    }
                />

                <section
                    aria-label={__('Checks')}
                    className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3"
                >
                    {report.checks.map((check) => (
                        <Card key={check.key} className="gap-2 py-4">
                            <CardHeader className="flex flex-row items-center gap-2 px-4">
                                <StatusIcon
                                    status={check.status}
                                    label={statusLabel[check.status]}
                                />
                                <CardTitle className="text-base">{check.label}</CardTitle>
                                <span className="ms-auto text-xs text-muted-foreground tabular-nums">
                                    {__(':ms ms', { ms: check.duration_ms })}
                                </span>
                            </CardHeader>
                            <CardContent className="px-4 text-sm text-muted-foreground">
                                {check.summary}
                            </CardContent>
                        </Card>
                    ))}
                </section>

                {queueTable.length > 0 && (
                    <section className="flex flex-col gap-2">
                        <h2 className="text-base font-semibold">{__('Queues')}</h2>
                        <div className="overflow-x-auto rounded-3xl border border-border/70 bg-card dark:border-transparent">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-start text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2 text-start font-medium">
                                            {__('Queue')}
                                        </th>
                                        <th className="px-3 py-2 text-end font-medium">
                                            {__('Waiting')}
                                        </th>
                                        <th className="px-3 py-2 text-end font-medium">
                                            {__('Oldest (seconds)')}
                                        </th>
                                        <th className="px-3 py-2 text-start font-medium">
                                            {__('Status')}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {queueTable.map((row) => (
                                        <tr key={row.queue} className="border-t">
                                            <td className="px-3 py-2 font-mono">{row.queue}</td>
                                            <td className="px-3 py-2 text-end tabular-nums">
                                                {row.size}
                                            </td>
                                            <td className="px-3 py-2 text-end tabular-nums">
                                                {row.lag_seconds}
                                            </td>
                                            <td className="px-3 py-2">
                                                <span className="inline-flex items-center gap-1.5">
                                                    <StatusIcon
                                                        status={row.status}
                                                        label={statusLabel[row.status]}
                                                    />
                                                    {statusLabel[row.status]}
                                                </span>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                )}

                <section className="flex flex-col gap-3">
                    <div className="flex flex-wrap items-center gap-2">
                        <h2 className="flex-1 text-base font-semibold">
                            {__('Failed jobs')}{' '}
                            <span className="text-muted-foreground tabular-nums">
                                ({failed_jobs.total})
                            </span>
                        </h2>
                        {can_manage && failed_jobs.total > 0 && (
                            <>
                                <ConfirmDialog
                                    destructive={false}
                                    trigger={
                                        <Button variant="outline" size="sm">
                                            <RotateCcw className="size-4" />
                                            {__('Retry all')}
                                        </Button>
                                    }
                                    title={__('Retry all failed jobs?')}
                                    description={__(
                                        'Every failed job is pushed back onto its queue.',
                                    )}
                                    confirmLabel={__('Retry all')}
                                    onConfirm={(close) =>
                                        router.post(
                                            retryAll.url(),
                                            {},
                                            { preserveScroll: true, onFinish: close },
                                        )
                                    }
                                />
                                <ConfirmDialog
                                    trigger={
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            className="text-destructive"
                                        >
                                            <Trash2 className="size-4" />
                                            {__('Delete all')}
                                        </Button>
                                    }
                                    title={__('Delete all failed jobs?')}
                                    description={__('They cannot be retried afterwards.')}
                                    confirmLabel={__('Delete all')}
                                    confirmText={String(failed_jobs.total)}
                                    onConfirm={(close) =>
                                        router.delete(flush.url(), {
                                            preserveScroll: true,
                                            onFinish: close,
                                        })
                                    }
                                />
                            </>
                        )}
                    </div>

                    <div className="flex flex-col gap-2 sm:flex-row">
                        <Input
                            type="search"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder={__('Search job or error…')}
                            aria-label={__('Search failed jobs')}
                            className="sm:max-w-xs"
                        />
                        <Select
                            value={filters.queue ?? ALL}
                            onValueChange={(v) => applyFilters({ queue: v === ALL ? null : v })}
                        >
                            <SelectTrigger className="sm:w-48" aria-label={__('Queue')}>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>{__('All queues')}</SelectItem>
                                {queues.map((q) => (
                                    <SelectItem key={q} value={q}>
                                        {q}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>

                    {failed_jobs.data.length === 0 ? (
                        <EmptyState
                            title={
                                filters.queue || filters.search
                                    ? __('No failed jobs match')
                                    : __('No failed jobs')
                            }
                            description={
                                filters.queue || filters.search
                                    ? __('Try another queue or search.')
                                    : __('Background work is running cleanly.')
                            }
                        />
                    ) : (
                        <ul className="divide-y rounded-2xl border">
                            {failed_jobs.data.map((job) => (
                                <li
                                    key={job.uuid}
                                    className="flex flex-col gap-2 p-3 sm:flex-row sm:items-start"
                                >
                                    <div className="min-w-0 flex-1 space-y-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-medium break-all">{job.job}</span>
                                            <Badge variant="outline" className="font-mono">
                                                {job.queue}
                                            </Badge>
                                            {job.tenant_id && (
                                                <Badge
                                                    variant="secondary"
                                                    className="font-mono"
                                                    title={__('Workspace')}
                                                >
                                                    {job.tenant_id}
                                                </Badge>
                                            )}
                                        </div>
                                        <p className="font-mono text-xs break-all text-destructive">
                                            {job.exception}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            <RelativeTime value={job.failed_at} />
                                        </p>
                                    </div>
                                    {can_manage && (
                                        <div className="flex gap-1">
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() =>
                                                    router.post(
                                                        retry.url(job.uuid),
                                                        {},
                                                        { preserveScroll: true },
                                                    )
                                                }
                                            >
                                                <RotateCcw className="size-4" />
                                                {__('Retry')}
                                            </Button>
                                            <ConfirmDialog
                                                trigger={
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={__('Delete')}
                                                        className="text-destructive"
                                                    >
                                                        <Trash2 className="size-4" />
                                                    </Button>
                                                }
                                                title={__('Delete this failed job?')}
                                                confirmLabel={__('Delete')}
                                                onConfirm={(close) =>
                                                    router.delete(destroy.url(job.uuid), {
                                                        preserveScroll: true,
                                                        onFinish: close,
                                                    })
                                                }
                                            />
                                        </div>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}

                    <SimplePagination page={failed_jobs} />
                </section>
            </div>
        </>
    );
}
