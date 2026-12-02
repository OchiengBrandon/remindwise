import { Link, router, usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, History } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useTrans } from '@/lib/i18n';
import { AuditDiff } from './audit-diff';

export type AuditEntry = {
    id: string;
    at: string;
    event: string | null;
    description: string;
    subject_type: string | null;
    subject_id: string | null;
    causer: string | null;
    causer_kind: 'user' | 'platform' | 'system';
    impersonated_by: string | null;
    ip_address: string | null;
    diff: { old: Record<string, unknown>; new: Record<string, unknown> };
    extra: Record<string, unknown>;
};

export type AuditFilters = {
    causer: string;
    subject_type: string;
    event: string;
    from: string;
    to: string;
    search: string;
};

type Page<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

/** Shared audit trail table + filters + detail drawer (tenant and platform viewers). */
export function AuditLog({
    url,
    entries,
    filters,
    subjectTypes,
    events,
    actors,
}: {
    url: string;
    entries: Page<AuditEntry>;
    filters: AuditFilters;
    subjectTypes: string[];
    events: string[];
    actors: { id: string; name: string }[];
}) {
    const __ = useTrans();
    const { locale } = usePage().props;
    const [selected, setSelected] = useState<AuditEntry | null>(null);
    const dateTime = new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' });

    const apply = (patch: Partial<AuditFilters>) =>
        router.get(
            url,
            { ...filters, ...patch },
            { preserveState: true, replace: true, only: ['entries', 'filters'] },
        );

    const select = (
        label: string,
        value: string,
        options: { value: string; label: string }[],
        key: keyof AuditFilters,
    ) => (
        <select
            aria-label={label}
            className="h-9 rounded-md border bg-background px-2 text-sm"
            value={value}
            onChange={(e) => apply({ [key]: e.target.value })}
        >
            <option value="">{label}</option>
            {options.map((o) => (
                <option key={o.value} value={o.value}>
                    {o.label}
                </option>
            ))}
        </select>
    );

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap gap-2">
                <Input
                    type="search"
                    defaultValue={filters.search}
                    placeholder={__('Search descriptions or record id')}
                    aria-label={__('Search descriptions or record id')}
                    className="w-full sm:w-64"
                    onKeyDown={(e) => e.key === 'Enter' && apply({ search: e.currentTarget.value })}
                />
                {select(
                    __('All actors'),
                    filters.causer,
                    actors.map((a) => ({ value: a.id, label: a.name })),
                    'causer',
                )}
                {select(
                    __('All record types'),
                    filters.subject_type,
                    subjectTypes.map((t) => ({ value: t, label: t })),
                    'subject_type',
                )}
                {select(
                    __('All events'),
                    filters.event,
                    events.map((e) => ({ value: e, label: e })),
                    'event',
                )}
                <Input
                    type="date"
                    aria-label={__('From')}
                    value={filters.from}
                    onChange={(e) => apply({ from: e.target.value })}
                    className="w-auto"
                />
                <Input
                    type="date"
                    aria-label={__('To')}
                    value={filters.to}
                    onChange={(e) => apply({ to: e.target.value })}
                    className="w-auto"
                />
            </div>

            {entries.data.length === 0 ? (
                <div
                    className="flex flex-col items-center gap-2 rounded-lg border border-dashed p-10 text-center"
                    role="status"
                >
                    <History className="size-8 text-muted-foreground" aria-hidden />
                    <p className="text-sm text-muted-foreground">
                        {__('No audit entries match these filters.')}
                    </p>
                </div>
            ) : (
                <div className="overflow-x-auto rounded-lg border bg-background">
                    <table className="w-full min-w-[720px] text-sm">
                        <thead className="bg-muted/50 text-xs text-muted-foreground">
                            <tr>
                                <th scope="col" className="p-3 text-start font-medium">
                                    {__('When')}
                                </th>
                                <th scope="col" className="p-3 text-start font-medium">
                                    {__('Who')}
                                </th>
                                <th scope="col" className="p-3 text-start font-medium">
                                    {__('What')}
                                </th>
                                <th scope="col" className="p-3 text-start font-medium">
                                    {__('Record')}
                                </th>
                                <th scope="col" className="p-3 text-start font-medium">
                                    {__('IP')}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {entries.data.map((entry) => (
                                <tr
                                    key={entry.id}
                                    className="cursor-pointer border-t hover:bg-accent/50"
                                    onClick={() => setSelected(entry)}
                                >
                                    <td className="p-3 whitespace-nowrap text-muted-foreground">
                                        <time dateTime={entry.at}>
                                            {dateTime.format(new Date(entry.at))}
                                        </time>
                                    </td>
                                    <td className="p-3">
                                        <span>{entry.causer ?? __('System')}</span>
                                        {entry.causer_kind === 'platform' && (
                                            <Badge variant="outline" className="ms-1">
                                                {__('Platform')}
                                            </Badge>
                                        )}
                                        {entry.impersonated_by && (
                                            <Badge variant="destructive" className="ms-1">
                                                {__('via :operator', {
                                                    operator: entry.impersonated_by,
                                                })}
                                            </Badge>
                                        )}
                                    </td>
                                    <td className="p-3">
                                        <button
                                            type="button"
                                            className="text-start hover:underline"
                                            onClick={() => setSelected(entry)}
                                        >
                                            {entry.event && (
                                                <Badge variant="secondary" className="me-1">
                                                    {entry.event}
                                                </Badge>
                                            )}
                                            {entry.description}
                                        </button>
                                    </td>
                                    <td className="p-3 text-muted-foreground">
                                        {entry.subject_type ?? '—'}
                                    </td>
                                    <td className="p-3 text-muted-foreground tabular-nums">
                                        {entry.ip_address ?? '—'}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            {entries.last_page > 1 && (
                <nav
                    className="flex items-center justify-end gap-2 text-sm"
                    aria-label={__('Pagination')}
                >
                    <span className="text-muted-foreground">
                        {__('Page :current of :last', {
                            current: entries.current_page,
                            last: entries.last_page,
                        })}
                    </span>
                    <Button
                        variant="outline"
                        size="icon"
                        disabled={!entries.prev_page_url}
                        asChild={!!entries.prev_page_url}
                        aria-label={__('Previous page')}
                    >
                        {entries.prev_page_url ? (
                            <Link href={entries.prev_page_url} preserveState>
                                <ChevronLeft className="size-4" />
                            </Link>
                        ) : (
                            <ChevronLeft className="size-4" />
                        )}
                    </Button>
                    <Button
                        variant="outline"
                        size="icon"
                        disabled={!entries.next_page_url}
                        asChild={!!entries.next_page_url}
                        aria-label={__('Next page')}
                    >
                        {entries.next_page_url ? (
                            <Link href={entries.next_page_url} preserveState>
                                <ChevronRight className="size-4" />
                            </Link>
                        ) : (
                            <ChevronRight className="size-4" />
                        )}
                    </Button>
                </nav>
            )}

            <Sheet open={selected !== null} onOpenChange={(open) => !open && setSelected(null)}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-xl">
                    {selected && (
                        <>
                            <SheetHeader>
                                <SheetTitle>{selected.description}</SheetTitle>
                                <SheetDescription>
                                    {dateTime.format(new Date(selected.at))} ·{' '}
                                    {selected.causer ?? __('System')}
                                    {selected.impersonated_by
                                        ? ` · ${__('via :operator', { operator: selected.impersonated_by })}`
                                        : ''}
                                </SheetDescription>
                            </SheetHeader>
                            <div className="space-y-4 px-4 pb-6">
                                <dl className="grid grid-cols-3 gap-2 text-sm">
                                    <dt className="text-muted-foreground">{__('Event')}</dt>
                                    <dd className="col-span-2">{selected.event ?? '—'}</dd>
                                    <dt className="text-muted-foreground">{__('Record')}</dt>
                                    <dd className="col-span-2 break-all">
                                        {selected.subject_type
                                            ? `${selected.subject_type} · ${selected.subject_id}`
                                            : '—'}
                                    </dd>
                                    <dt className="text-muted-foreground">{__('IP')}</dt>
                                    <dd className="col-span-2">{selected.ip_address ?? '—'}</dd>
                                </dl>
                                <AuditDiff old={selected.diff.old} new={selected.diff.new} />
                                {Object.keys(selected.extra).length > 0 && (
                                    <pre className="overflow-auto rounded-md bg-muted p-2 text-xs">
                                        {JSON.stringify(selected.extra, null, 2)}
                                    </pre>
                                )}
                            </div>
                        </>
                    )}
                </SheetContent>
            </Sheet>
        </div>
    );
}
