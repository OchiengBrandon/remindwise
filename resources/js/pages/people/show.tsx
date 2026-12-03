import { Head, Link, router } from '@inertiajs/react';
import { MessageSquare, Pencil, Trash2, X } from 'lucide-react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { useLive } from '@/hooks/use-live';
import { formatMinor } from '@/lib/money';
import { EmptyState } from '@/components/foundation/states';
import { PageHeader } from '@/components/layout/page-header';
import {
    PersonForm,
    type PersonData,
    type PersonFormOptions,
} from '@/components/records/person-form';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Sheet, SheetContent, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useTrans } from '@/lib/i18n';
import { useCan } from '@/lib/permissions';
import { useTerm } from '@/lib/terms';
import { show as groupShow } from '@/routes/groups';
import groupMembers from '@/routes/groups/members';
import { consent as consentRoute, destroy, index } from '@/routes/people';
import { create as sendCreate } from '@/routes/send';

type Person = PersonData & {
    id: string;
    number: string;
    display_name: string;
    last_visit_at: string | null;
    next_appointment_at: string | null;
    recall_due_at: string | null;
    lifetime_visits: number;
    no_show_count: number;
};

type Props = {
    person: Person;
    consent: Record<string, boolean>;
    appointments: { id: string; starts_at: string; status: string; type: string | null }[];
    orders: {
        id: string;
        number: string;
        stage: string;
        balance_minor: number;
        currency: string;
        created_at: string;
    }[];
    messages: { id: string; body: string; status: string; created_at: string }[];
    form: PersonFormOptions;
    labels: { status: Record<string, string>; stage: Record<string, string> };
    groups: { id: string; name: string; color: string | null; member: boolean }[];
};

export default function PersonShow({
    person,
    consent,
    appointments,
    orders,
    messages,
    form,
    labels,
    groups,
}: Props) {
    const __ = useTrans();
    const term = useTerm();
    const can = useCan();
    useLive('messages', () => router.reload({ only: ['messages'] }));
    const [editing, setEditing] = useState(false);
    const dt = (v: string | null) =>
        v ? new Date(v).toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' }) : '—';
    const d = (v: string | null) => (v ? new Date(v).toLocaleDateString() : '—');

    return (
        <>
            <Head title={person.display_name} />
            <div className="flex flex-col gap-5 p-4 md:p-6">
                <PageHeader
                    back={index.url()}
                    title={person.display_name}
                    description={[person.number, person.phone_primary].filter(Boolean).join(' · ')}
                    actions={
                        <>
                            {can('messages.send') && person.phone_primary && (
                                <Button size="sm" asChild>
                                    <Link
                                        href={sendCreate.url(undefined, {
                                            query: { person: person.id },
                                        })}
                                    >
                                        <MessageSquare className="size-4" />
                                        {__('Send SMS')}
                                    </Link>
                                </Button>
                            )}
                            {can('records.edit') && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => setEditing(true)}
                                >
                                    <Pencil className="size-4" />
                                    {__('Edit')}
                                </Button>
                            )}
                            {can('records.delete') && (
                                <ConfirmDialog
                                    trigger={
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            className="text-destructive"
                                            aria-label={__('Delete')}
                                        >
                                            <Trash2 className="size-4" />
                                        </Button>
                                    }
                                    title={__('Delete :name?', { name: person.display_name })}
                                    confirmLabel={__('Delete')}
                                    onConfirm={(close) =>
                                        router.delete(destroy.url({ person: person.id }), {
                                            onFinish: close,
                                        })
                                    }
                                />
                            )}
                        </>
                    }
                />

                <div className="grid gap-4 md:grid-cols-3">
                    <Card className="gap-2 py-4">
                        <CardHeader className="px-4">
                            <CardTitle className="text-sm text-muted-foreground">
                                {__('Last visit')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="px-4 text-lg font-medium">
                            {d(person.last_visit_at)}
                        </CardContent>
                    </Card>
                    <Card className="gap-2 py-4">
                        <CardHeader className="px-4">
                            <CardTitle className="text-sm text-muted-foreground">
                                {__('Next :term', { term: term('appointment').toLowerCase() })}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="px-4 text-lg font-medium">
                            {dt(person.next_appointment_at)}
                        </CardContent>
                    </Card>
                    <Card className="gap-2 py-4">
                        <CardHeader className="px-4">
                            <CardTitle className="text-sm text-muted-foreground">
                                {__('Recall due')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="px-4 text-lg font-medium">
                            {d(person.recall_due_at)}
                        </CardContent>
                    </Card>
                </div>

                <Card className="gap-3 py-4">
                    <CardHeader className="px-4">
                        <CardTitle className="text-base">{__('SMS consent')}</CardTitle>
                    </CardHeader>
                    <CardContent className="flex flex-wrap gap-6 px-4">
                        {Object.entries(consent).map(([category, allowed]) => (
                            <label key={category} className="flex items-center gap-2 text-sm">
                                <Switch
                                    checked={allowed}
                                    disabled={!can('records.edit')}
                                    onCheckedChange={(granted) =>
                                        router.post(
                                            consentRoute.url({ person: person.id }),
                                            { category, granted },
                                            { preserveScroll: true },
                                        )
                                    }
                                />
                                {__(`category.${category}`)}
                            </label>
                        ))}
                    </CardContent>
                </Card>

                <Card className="gap-3 py-4">
                    <CardHeader className="px-4">
                        <CardTitle className="text-base">{__('Groups')}</CardTitle>
                    </CardHeader>
                    <CardContent className="flex flex-wrap items-center gap-2 px-4">
                        {groups.filter((g) => g.member).length === 0 && (
                            <span className="text-sm text-muted-foreground">
                                {__('Not in any group.')}
                            </span>
                        )}
                        {groups
                            .filter((g) => g.member)
                            .map((g) => (
                                <Badge key={g.id} variant="outline" className="gap-1.5 py-1 ps-2">
                                    <span
                                        className="size-2 rounded-full"
                                        style={{ backgroundColor: g.color ?? 'var(--primary)' }}
                                        aria-hidden
                                    />
                                    <Link
                                        href={groupShow.url({ group: g.id })}
                                        className="hover:underline"
                                    >
                                        {g.name}
                                    </Link>
                                    {can('records.edit') && (
                                        <button
                                            type="button"
                                            className="rounded-full p-0.5 hover:bg-muted"
                                            aria-label={__('Remove from :group', { group: g.name })}
                                            onClick={() =>
                                                router.delete(
                                                    groupMembers.remove.url({ group: g.id }),
                                                    {
                                                        data: { person_ids: [person.id] },
                                                        preserveScroll: true,
                                                    },
                                                )
                                            }
                                        >
                                            <X className="size-3" />
                                        </button>
                                    )}
                                </Badge>
                            ))}
                        {can('records.edit') && groups.some((g) => !g.member) && (
                            <Select
                                value=""
                                onValueChange={(id) =>
                                    router.post(
                                        groupMembers.add.url({ group: id }),
                                        { person_ids: [person.id] },
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <SelectTrigger
                                    size="sm"
                                    className="w-44"
                                    aria-label={__('Add to group')}
                                >
                                    <SelectValue placeholder={__('Add to group')} />
                                </SelectTrigger>
                                <SelectContent>
                                    {groups
                                        .filter((g) => !g.member)
                                        .map((g) => (
                                            <SelectItem key={g.id} value={g.id}>
                                                {g.name}
                                            </SelectItem>
                                        ))}
                                </SelectContent>
                            </Select>
                        )}
                    </CardContent>
                </Card>

                <Tabs defaultValue="appointments">
                    <TabsList>
                        <TabsTrigger value="appointments">{term('appointment', true)}</TabsTrigger>
                        <TabsTrigger value="orders">{term('order', true)}</TabsTrigger>
                        <TabsTrigger value="messages">{__('Messages')}</TabsTrigger>
                    </TabsList>
                    <TabsContent value="appointments">
                        {appointments.length === 0 ? (
                            <EmptyState title={__('None yet')} />
                        ) : (
                            <ul className="divide-y rounded-2xl border">
                                {appointments.map((a) => (
                                    <li
                                        key={a.id}
                                        className="flex flex-wrap items-center gap-2 p-3 text-sm"
                                    >
                                        <span className="font-medium">{dt(a.starts_at)}</span>
                                        <span className="text-muted-foreground">{a.type}</span>
                                        <Badge variant="outline" className="ms-auto">
                                            {labels.status[a.status] ?? a.status}
                                        </Badge>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </TabsContent>
                    <TabsContent value="orders">
                        {orders.length === 0 ? (
                            <EmptyState title={__('None yet')} />
                        ) : (
                            <ul className="divide-y rounded-2xl border">
                                {orders.map((o) => (
                                    <li
                                        key={o.id}
                                        className="flex flex-wrap items-center gap-2 p-3 text-sm"
                                    >
                                        <span className="font-medium">{o.number}</span>
                                        <Badge variant="outline">
                                            {labels.stage[o.stage] ?? o.stage}
                                        </Badge>
                                        {o.balance_minor > 0 && (
                                            <span className="ms-auto text-destructive">
                                                {formatMinor(o.balance_minor, o.currency)}
                                            </span>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </TabsContent>
                    <TabsContent value="messages">
                        {messages.length === 0 ? (
                            <EmptyState title={__('No messages yet')} />
                        ) : (
                            <ul className="divide-y rounded-2xl border">
                                {messages.map((m) => (
                                    <li key={m.id} className="grid gap-1 p-3 text-sm">
                                        <div className="flex items-center gap-2 text-xs text-muted-foreground">
                                            {dt(m.created_at)}
                                            <Badge variant="outline">
                                                {__(`message.${m.status}`)}
                                            </Badge>
                                        </div>
                                        <p className="whitespace-pre-wrap">{m.body}</p>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </TabsContent>
                </Tabs>
            </div>

            <Sheet open={editing} onOpenChange={setEditing}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-2xl">
                    <SheetHeader>
                        <SheetTitle>{__('Edit :name', { name: person.display_name })}</SheetTitle>
                    </SheetHeader>
                    <div className="px-4 pb-6">
                        <PersonForm
                            person={person}
                            options={form}
                            onDone={() => setEditing(false)}
                        />
                    </div>
                </SheetContent>
            </Sheet>
        </>
    );
}
