import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Download, Plus, Upload, Users } from 'lucide-react';
import { useEffect, useState } from 'react';
import { SimplePagination, type PageMeta } from '@/components/data/pagination';
import { EmptyState } from '@/components/foundation/states';
import { PageHeader } from '@/components/layout/page-header';
import { PersonForm, type PersonFormOptions } from '@/components/records/person-form';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Sheet, SheetContent, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { useDebounce } from '@/hooks/use-debounce';
import { useTrans } from '@/lib/i18n';
import { useCan } from '@/lib/permissions';
import { useTerm } from '@/lib/terms';
import { exportMethod, importMethod, index, show } from '@/routes/people';

type Row = {
    id: string;
    number: string;
    display_name: string;
    phone: string | null;
    gender: string | null;
    last_visit_at: string | null;
    next_appointment_at: string | null;
    recall_due_at: string | null;
};

type ImportResult = {
    created: number;
    duplicates: number;
    invalid: number;
    grouped?: number;
    group?: string | null;
    errors: string[];
};

export default function People({
    people,
    filters,
    form,
}: {
    people: PageMeta & { data: Row[]; total: number };
    filters: { q: string; filter: string | null };
    form: PersonFormOptions;
}) {
    const __ = useTrans();
    const term = useTerm();
    const can = useCan();
    const [q, setQ] = useState(filters.q);
    const debounced = useDebounce(q, 300);
    const newPhone =
        new URLSearchParams(usePage().url.split('?')[1] ?? '').get('new_phone') ?? undefined;
    const [creating, setCreating] = useState(newPhone !== undefined);
    const [importing, setImporting] = useState(false);
    const importResult = usePage().flash?.import_result as ImportResult | undefined;
    const upload = useForm<{ file: File | null; group: string }>({ file: null, group: '' });

    useEffect(() => {
        if (debounced !== filters.q)
            router.get(
                index.url(),
                { q: debounced || undefined, filter: filters.filter ?? undefined },
                { preserveState: true, replace: true },
            );
        // eslint-disable-next-line react-hooks/exhaustive-deps -- only a new search term reloads
    }, [debounced]);

    const setFilter = (filter: string | null) =>
        router.get(
            index.url(),
            { q: q || undefined, filter: filter ?? undefined },
            { preserveState: true },
        );
    const date = (v: string | null) => (v ? new Date(v).toLocaleDateString() : '—');

    return (
        <>
            <Head title={term('person', true)} />
            <div className="flex flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title={term('person', true)}
                    description={__(':count records', { count: people.total })}
                    actions={
                        <>
                            {can('records.export') && (
                                <Button variant="outline" size="sm" asChild>
                                    <a href={exportMethod.url()}>
                                        <Download className="size-4" />
                                        {__('Export')}
                                    </a>
                                </Button>
                            )}
                            {can('records.import') && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setImporting(true)}
                                >
                                    <Upload className="size-4" />
                                    {__('Import')}
                                </Button>
                            )}
                            {can('records.create') && (
                                <Button size="sm" onClick={() => setCreating(true)}>
                                    <Plus className="size-4" />
                                    {__('Add :term', { term: term('person') })}
                                </Button>
                            )}
                        </>
                    }
                />
                <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <Input
                        type="search"
                        className="sm:max-w-sm"
                        placeholder={__('Search name, number or phone…')}
                        aria-label={__('Search')}
                        value={q}
                        onChange={(e) => setQ(e.target.value)}
                    />
                    <div className="flex flex-wrap gap-1">
                        {[
                            [null, __('All')],
                            ['recall_due', __('Recall due (30 days)')],
                            [
                                'no_upcoming',
                                __('No upcoming :term', {
                                    term: term('appointment').toLowerCase(),
                                }),
                            ],
                        ].map(([key, label]) => (
                            <Button
                                key={key ?? 'all'}
                                size="sm"
                                variant={filters.filter === key ? 'default' : 'outline'}
                                onClick={() => setFilter(key)}
                            >
                                {label}
                            </Button>
                        ))}
                    </div>
                </div>

                {people.data.length === 0 ? (
                    <EmptyState
                        icon={<Users className="size-6" />}
                        title={
                            filters.q || filters.filter
                                ? __('No matches')
                                : __('No :term yet', { term: term('person', true).toLowerCase() })
                        }
                        description={
                            filters.q || filters.filter
                                ? __('Try another search.')
                                : __('Add one or import a spreadsheet.')
                        }
                        action={
                            can('records.create') && !filters.q ? (
                                <Button onClick={() => setCreating(true)}>
                                    {__('Add :term', { term: term('person') })}
                                </Button>
                            ) : undefined
                        }
                    />
                ) : (
                    <div className="overflow-x-auto rounded-2xl border border-border/70 bg-card dark:border-transparent">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-muted-foreground">
                                <tr>
                                    <th className="px-3 py-2 text-start font-medium">
                                        {__('Name')}
                                    </th>
                                    <th className="px-3 py-2 text-start font-medium">
                                        {__('Phone')}
                                    </th>
                                    <th className="hidden px-3 py-2 text-start font-medium md:table-cell">
                                        {__('Last visit')}
                                    </th>
                                    <th className="hidden px-3 py-2 text-start font-medium md:table-cell">
                                        {__('Next')}
                                    </th>
                                    <th className="hidden px-3 py-2 text-start font-medium lg:table-cell">
                                        {__('Recall due')}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {people.data.map((p) => (
                                    <tr key={p.id} className="border-t hover:bg-muted/30">
                                        <td className="px-3 py-2">
                                            <Link
                                                href={show.url({ person: p.id })}
                                                className="font-medium hover:underline"
                                            >
                                                {p.display_name}
                                            </Link>
                                            <div className="text-xs text-muted-foreground">
                                                {p.number}
                                            </div>
                                        </td>
                                        <td className="px-3 py-2 font-mono text-xs">
                                            {p.phone ?? '—'}
                                        </td>
                                        <td className="hidden px-3 py-2 md:table-cell">
                                            {date(p.last_visit_at)}
                                        </td>
                                        <td className="hidden px-3 py-2 md:table-cell">
                                            {date(p.next_appointment_at)}
                                        </td>
                                        <td className="hidden px-3 py-2 lg:table-cell">
                                            {p.recall_due_at ? (
                                                <Badge variant="outline">
                                                    {date(p.recall_due_at)}
                                                </Badge>
                                            ) : (
                                                '—'
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <SimplePagination page={people} />
            </div>

            <Sheet open={creating} onOpenChange={setCreating}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-2xl">
                    <SheetHeader>
                        <SheetTitle>{__('Add :term', { term: term('person') })}</SheetTitle>
                    </SheetHeader>
                    <div className="px-4 pb-6">
                        <PersonForm
                            options={form}
                            defaultPhone={newPhone}
                            onDone={() => setCreating(false)}
                        />
                    </div>
                </SheetContent>
            </Sheet>

            <Dialog open={importing} onOpenChange={setImporting}>
                <DialogContent>
                    <DialogTitle>
                        {__('Import :term', { term: term('person', true).toLowerCase() })}
                    </DialogTitle>
                    <DialogDescription>
                        {__(
                            'CSV or Excel with columns such as first_name, last_name, phone, email, gender, date_of_birth. Existing phone numbers are skipped.',
                        )}
                    </DialogDescription>
                    <form
                        className="grid gap-3"
                        onSubmit={(e) => {
                            e.preventDefault();
                            upload.post(importMethod.url(), {
                                forceFormData: true,
                                onSuccess: () => upload.reset('file'),
                            });
                        }}
                    >
                        <Input
                            type="file"
                            accept=".csv,.xlsx,text/csv"
                            aria-label={__('File')}
                            onChange={(e) => upload.setData('file', e.target.files?.[0] ?? null)}
                        />
                        {upload.errors.file && (
                            <p className="text-sm text-destructive">{upload.errors.file}</p>
                        )}
                        <Input
                            value={upload.data.group}
                            aria-label={__('Add to group (optional)')}
                            placeholder={__('Add to group (optional), e.g. 2024 Patients')}
                            maxLength={120}
                            onChange={(e) => upload.setData('group', e.target.value)}
                        />
                        {upload.errors.group && (
                            <p className="text-sm text-destructive">{upload.errors.group}</p>
                        )}
                        {importResult && (
                            <div className="rounded-md border p-3 text-sm">
                                <p>
                                    {__(
                                        ':created imported, :duplicates duplicates skipped, :invalid invalid.',
                                        {
                                            created: importResult.created,
                                            duplicates: importResult.duplicates,
                                            invalid: importResult.invalid,
                                        },
                                    )}
                                </p>
                                {importResult.group && (
                                    <p>
                                        {__(':grouped added to the group ":group".', {
                                            grouped: importResult.grouped ?? 0,
                                            group: importResult.group,
                                        })}
                                    </p>
                                )}
                                {importResult.errors.length > 0 && (
                                    <ul className="mt-2 max-h-40 list-disc overflow-y-auto ps-5 text-xs text-muted-foreground">
                                        {importResult.errors.map((err) => (
                                            <li key={err}>{err}</li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                        )}
                        <Button type="submit" disabled={!upload.data.file || upload.processing}>
                            {upload.processing ? __('Importing…') : __('Import')}
                        </Button>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
