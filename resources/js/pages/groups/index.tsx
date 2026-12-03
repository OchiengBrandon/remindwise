import { Head, Link } from '@inertiajs/react';
import { Archive, Plus, Sparkles, Users } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/foundation/states';
import { PageHeader } from '@/components/layout/page-header';
import { GroupForm, type GroupRow } from '@/components/records/group-form';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Sheet, SheetContent, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { useAudienceLabel } from '@/lib/audience';
import { useTrans } from '@/lib/i18n';
import { useCan } from '@/lib/permissions';
import { useTerm } from '@/lib/terms';
import { index, show } from '@/routes/groups';

export default function GroupsIndex({
    groups,
    rules,
    palette,
    archived,
}: {
    groups: GroupRow[];
    rules: string[];
    palette: string[];
    archived: boolean;
}) {
    const __ = useTrans();
    const term = useTerm();
    const can = useCan();
    const audienceLabel = useAudienceLabel();
    const [creating, setCreating] = useState(false);
    const people = term('person', true).toLowerCase();

    return (
        <>
            <Head title={__('Groups')} />
            <div className="flex flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title={__('Groups')}
                    description={__(
                        'Lists of :people to message together. Fixed lists are managed by hand; smart groups follow a rule.',
                        { people },
                    )}
                    actions={
                        <div className="flex gap-2">
                            <Button variant="outline" size="sm" asChild>
                                <Link
                                    href={index.url(
                                        undefined,
                                        archived ? {} : { query: { archived: 1 } },
                                    )}
                                >
                                    <Archive className="size-4" />
                                    {archived ? __('Active groups') : __('Archived')}
                                </Link>
                            </Button>
                            {can('records.edit') && (
                                <Button size="sm" onClick={() => setCreating(true)}>
                                    <Plus className="size-4" />
                                    {__('New group')}
                                </Button>
                            )}
                        </div>
                    }
                />
                {groups.length === 0 ? (
                    <EmptyState
                        icon={<Users className="size-6" />}
                        title={archived ? __('No archived groups') : __('No groups yet')}
                        description={
                            archived
                                ? undefined
                                : __('Create a group to send one message to many :people.', {
                                      people,
                                  })
                        }
                        action={
                            !archived && can('records.edit') ? (
                                <Button onClick={() => setCreating(true)}>{__('New group')}</Button>
                            ) : undefined
                        }
                    />
                ) : (
                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        {groups.map((g) => (
                            <Link
                                key={g.id}
                                href={show.url({ group: g.id })}
                                className="group flex flex-col gap-3 rounded-3xl border border-border/70 bg-card p-5 shadow-xs transition hover:-translate-y-0.5 hover:shadow-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none dark:border-transparent"
                            >
                                <div className="flex items-start gap-3">
                                    <span
                                        className="flex size-10 shrink-0 items-center justify-center rounded-lg text-white"
                                        style={{ backgroundColor: g.color ?? 'var(--primary)' }}
                                    >
                                        {g.type === 'dynamic' ? (
                                            <Sparkles className="size-5" />
                                        ) : (
                                            <Users className="size-5" />
                                        )}
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate font-semibold group-hover:underline">
                                            {g.name}
                                        </p>
                                        <p className="line-clamp-2 text-sm text-muted-foreground">
                                            {g.description ?? (g.rule ? audienceLabel(g.rule) : '')}
                                        </p>
                                    </div>
                                </div>
                                <div className="mt-auto flex items-center gap-2 text-sm">
                                    <span className="text-2xl font-semibold tabular-nums">
                                        {g.members}
                                    </span>
                                    <span className="text-muted-foreground">{people}</span>
                                    <Badge variant="secondary" className="ms-auto">
                                        {g.type === 'dynamic'
                                            ? __('Smart group')
                                            : __('Fixed list')}
                                    </Badge>
                                </div>
                            </Link>
                        ))}
                    </div>
                )}
            </div>
            <Sheet open={creating} onOpenChange={setCreating}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
                    <SheetHeader>
                        <SheetTitle>{__('New group')}</SheetTitle>
                    </SheetHeader>
                    {creating && (
                        <GroupForm
                            group={null}
                            rules={rules}
                            palette={palette}
                            onDone={() => setCreating(false)}
                        />
                    )}
                </SheetContent>
            </Sheet>
        </>
    );
}
