import { Head, Link, router } from '@inertiajs/react';
import {
    Archive,
    ArchiveRestore,
    MessageSquare,
    Pencil,
    Search,
    Trash2,
    UserMinus,
} from 'lucide-react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { SimplePagination, type PageMeta } from '@/components/data/pagination';
import { EmptyState } from '@/components/foundation/states';
import { PageHeader } from '@/components/layout/page-header';
import { GroupForm, type GroupRow } from '@/components/records/group-form';
import { PersonPicker } from '@/components/records/person-picker';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Sheet, SheetContent, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { GROUP_PREFIX, useAudienceLabel } from '@/lib/audience';
import { useTrans } from '@/lib/i18n';
import { useCan } from '@/lib/permissions';
import { useTerm } from '@/lib/terms';
import { destroy, index, show, update } from '@/routes/groups';
import membersRoutes from '@/routes/groups/members';
import { show as personShow } from '@/routes/people';
import { create as sendCreate } from '@/routes/send';

type Member = { id: string; number: string; display_name: string; phone: string | null };

export default function GroupShow({
    group,
    members,
    rules,
    palette,
    filters,
}: {
    group: GroupRow;
    members: PageMeta & { data: Member[]; total: number };
    rules: string[];
    palette: string[];
    filters: { q: string };
}) {
    const __ = useTrans();
    const term = useTerm();
    const can = useCan();
    const audienceLabel = useAudienceLabel();
    const [editing, setEditing] = useState(false);
    const [selected, setSelected] = useState<string[]>([]);
    const [q, setQ] = useState(filters.q);
    const people = term('person', true).toLowerCase();
    const manual = group.type === 'static' && can('records.edit');

    const add = (personId: string) =>
        router.post(
            membersRoutes.add.url({ group: group.id }),
            { person_ids: [personId] },
            { preserveScroll: true },
        );
    const remove = (ids: string[]) =>
        router.delete(membersRoutes.remove.url({ group: group.id }), {
            data: { person_ids: ids },
            preserveScroll: true,
            onSuccess: () => setSelected([]),
        });
    const setArchived = (is_archived: boolean) =>
        router.put(
            update.url({ group: group.id }),
            {
                name: group.name,
                description: group.description,
                color: group.color,
                ...(group.type === 'dynamic' ? { rule: group.rule } : {}),
                is_archived,
            },
            { preserveScroll: true },
        );
    const search = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(show.url({ group: group.id }), q ? { q } : {}, {
            preserveState: true,
            replace: true,
        });
    };
    const allOnPage = members.data.length > 0 && members.data.every((m) => selected.includes(m.id));

    return (
        <>
            <Head title={group.name} />
            <div className="flex flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    back={index.url()}
                    title={
                        <span className="flex items-center gap-3">
                            <span
                                className="size-3 rounded-full"
                                style={{ backgroundColor: group.color ?? 'var(--primary)' }}
                                aria-hidden
                            />
                            {group.name}
                        </span>
                    }
                    description={
                        group.type === 'dynamic' && group.rule
                            ? __('Smart group: :rule', { rule: audienceLabel(group.rule) })
                            : (group.description ?? undefined)
                    }
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {can('messages.send_bulk') && !group.is_archived && (
                                <Button size="sm" asChild>
                                    <Link
                                        href={sendCreate.url(undefined, {
                                            query: { audience: `${GROUP_PREFIX}${group.id}` },
                                        })}
                                    >
                                        <MessageSquare className="size-4" />
                                        {__('Send SMS')}
                                    </Link>
                                </Button>
                            )}
                            {can('records.edit') && (
                                <>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => setEditing(true)}
                                    >
                                        <Pencil className="size-4" />
                                        {__('Edit')}
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => setArchived(!group.is_archived)}
                                    >
                                        {group.is_archived ? (
                                            <ArchiveRestore className="size-4" />
                                        ) : (
                                            <Archive className="size-4" />
                                        )}
                                        {group.is_archived ? __('Restore') : __('Archive')}
                                    </Button>
                                </>
                            )}
                            {can('records.delete') && (
                                <ConfirmDialog
                                    trigger={
                                        <Button size="sm" variant="ghost" aria-label={__('Delete')}>
                                            <Trash2 className="size-4" />
                                        </Button>
                                    }
                                    title={__('Delete this group?')}
                                    description={__(
                                        'The group is removed. The :people in it are not deleted.',
                                        { people },
                                    )}
                                    confirmLabel={__('Delete')}
                                    onConfirm={(close) =>
                                        router.delete(destroy.url({ group: group.id }), {
                                            onFinish: close,
                                        })
                                    }
                                />
                            )}
                        </div>
                    }
                />

                <div className="flex flex-wrap items-center gap-3">
                    <Badge variant="secondary">
                        {group.type === 'dynamic' ? __('Smart group') : __('Fixed list')}
                    </Badge>
                    {group.is_archived && <Badge variant="outline">{__('Archived')}</Badge>}
                    <span className="text-sm text-muted-foreground">
                        {__(':count :people', { count: members.total, people })}
                    </span>
                </div>

                <div className="flex flex-col gap-3 md:flex-row md:items-start">
                    <form onSubmit={search} className="relative md:w-72">
                        <Search className="absolute top-2.5 left-3 size-4 text-muted-foreground" />
                        <Input
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder={__('Search name, number or phone')}
                            className="ps-9"
                            aria-label={__('Search')}
                        />
                    </form>
                    {manual && (
                        <div className="md:ms-auto md:w-80">
                            <PersonPicker value={null} onChange={(p) => add(p.id)} />
                        </div>
                    )}
                </div>

                {manual && selected.length > 0 && (
                    <div className="flex items-center gap-3 rounded-2xl border bg-muted/40 px-3 py-2 text-sm">
                        {__(':count selected', { count: selected.length })}
                        <Button
                            size="sm"
                            variant="outline"
                            className="ms-auto"
                            onClick={() => remove(selected)}
                        >
                            <UserMinus className="size-4" />
                            {__('Remove from group')}
                        </Button>
                    </div>
                )}

                {members.data.length === 0 ? (
                    <EmptyState
                        title={
                            filters.q
                                ? __('No matches')
                                : __('No :people in this group yet', { people })
                        }
                        description={
                            manual && !filters.q
                                ? __('Search above to add :people.', { people })
                                : undefined
                        }
                    />
                ) : (
                    <div className="overflow-x-auto rounded-2xl border border-border/70 bg-card dark:border-transparent">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-muted-foreground">
                                <tr>
                                    {manual && (
                                        <th className="w-10 px-3 py-2">
                                            <Checkbox
                                                checked={allOnPage}
                                                onCheckedChange={(c) =>
                                                    setSelected(
                                                        c ? members.data.map((m) => m.id) : [],
                                                    )
                                                }
                                                aria-label={__('Select all')}
                                            />
                                        </th>
                                    )}
                                    <th className="px-3 py-2 text-start font-medium">
                                        {__('Name')}
                                    </th>
                                    <th className="px-3 py-2 text-start font-medium">
                                        {__('Phone')}
                                    </th>
                                    {manual && <th className="w-12" />}
                                </tr>
                            </thead>
                            <tbody>
                                {members.data.map((m) => (
                                    <tr key={m.id} className="border-t hover:bg-muted/30">
                                        {manual && (
                                            <td className="px-3 py-2">
                                                <Checkbox
                                                    checked={selected.includes(m.id)}
                                                    onCheckedChange={(c) =>
                                                        setSelected((s) =>
                                                            c
                                                                ? [...s, m.id]
                                                                : s.filter((x) => x !== m.id),
                                                        )
                                                    }
                                                    aria-label={__('Select :name', {
                                                        name: m.display_name,
                                                    })}
                                                />
                                            </td>
                                        )}
                                        <td className="px-3 py-2">
                                            <Link
                                                href={personShow.url({ person: m.id })}
                                                className="font-medium hover:underline"
                                            >
                                                {m.display_name}
                                            </Link>
                                            <div className="text-xs text-muted-foreground">
                                                {m.number}
                                            </div>
                                        </td>
                                        <td className="px-3 py-2 font-mono text-xs">
                                            {m.phone ?? '—'}
                                        </td>
                                        {manual && (
                                            <td className="px-2 py-2 text-end">
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    onClick={() => remove([m.id])}
                                                    aria-label={__('Remove :name', {
                                                        name: m.display_name,
                                                    })}
                                                >
                                                    <UserMinus className="size-4" />
                                                </Button>
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <SimplePagination page={members} />
            </div>
            <Sheet open={editing} onOpenChange={setEditing}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
                    <SheetHeader>
                        <SheetTitle>{__('Edit group')}</SheetTitle>
                    </SheetHeader>
                    {editing && (
                        <GroupForm
                            group={group}
                            rules={rules}
                            palette={palette}
                            onDone={() => setEditing(false)}
                        />
                    )}
                </SheetContent>
            </Sheet>
        </>
    );
}
