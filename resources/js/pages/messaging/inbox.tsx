import { Head, Link, router } from '@inertiajs/react';
import {
    AlarmClock,
    ArrowLeft,
    CalendarClock,
    CheckCheck,
    Inbox as InboxIcon,
    RotateCcw,
    Search,
    Send,
    UserPlus,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useLive } from '@/hooks/use-live';
import { SimplePagination, type PageMeta } from '@/components/data/pagination';
import { EmptyState } from '@/components/foundation/states';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/lib/i18n';
import { useCan } from '@/lib/permissions';
import { analyseSms } from '@/lib/segments';
import { useTerm } from '@/lib/terms';
import { cn } from '@/lib/utils';
import { index, reply, update } from '@/routes/inbox';
import { index as peopleIndex, show as personShow } from '@/routes/people';

type Row = {
    id: string;
    name: string | null;
    address: string;
    status: string;
    unread: number;
    labels: string[];
    last_message_at: string | null;
    preview: string | null;
    preview_direction: string | null;
};

type Detail = Row & {
    assigned_user_id: string | null;
    snoozed_until: string | null;
    person: {
        id: string;
        number: string;
        name: string;
        phone: string | null;
        next_appointment: {
            starts_at: string;
            type: string | null;
            status: string;
            confirmation_status: string;
        } | null;
    } | null;
    messages: { id: string; direction: string; body: string; status: string; at: string }[];
};

type Props = {
    conversations: PageMeta & { data: Row[] };
    filter: string;
    q: string;
    counts: { open: number; unread: number; mine: number };
    selected: Detail | null;
    templates: { key: string; name: string }[];
    members: { id: string; name: string }[];
    max_segments: number;
};

const FILTERS = ['open', 'unread', 'mine', 'unknown', 'resolved', 'all'] as const;
const NOBODY = '__nobody';
const FREE = '__free';

function when(iso: string | null): string {
    if (!iso) return '';
    const d = new Date(iso);
    const today = new Date();
    return d.toDateString() === today.toDateString()
        ? d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
        : d.toLocaleDateString([], { day: 'numeric', month: 'short' });
}

export default function InboxPage(props: Props) {
    const { conversations, filter, q, counts, selected } = props;
    const __ = useTrans();
    const [search, setSearch] = useState(q);
    useLive('inbox', () => router.reload({ only: ['conversations', 'counts', 'selected'] }));

    const visit = (params: Record<string, string | undefined>) =>
        router.get(
            index.url(),
            Object.fromEntries(
                Object.entries({ filter, q: q || undefined, c: selected?.id, ...params }).filter(
                    ([, v]) => v !== undefined && v !== '',
                ),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );

    return (
        <>
            <Head title={__('Inbox')} />
            <div className="flex h-[calc(100svh-4rem)] min-h-[480px] overflow-hidden md:h-[calc(100svh-5rem)]">
                <aside
                    className={cn(
                        'flex w-full flex-col border-e md:w-80 lg:w-96',
                        selected && 'hidden md:flex',
                    )}
                >
                    <div className="space-y-3 border-b p-3">
                        <div className="flex items-center gap-2">
                            <h1 className="text-lg font-semibold">{__('Inbox')}</h1>
                            {counts.unread > 0 && <Badge>{counts.unread}</Badge>}
                        </div>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                visit({ q: search || undefined, c: undefined });
                            }}
                            className="relative"
                        >
                            <Search className="absolute top-2.5 left-3 size-4 text-muted-foreground" />
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder={__('Search name or phone')}
                                className="ps-9"
                                aria-label={__('Search')}
                            />
                        </form>
                        <div className="-mx-1 flex gap-1 overflow-x-auto pb-1" role="tablist">
                            {FILTERS.map((f) => (
                                <button
                                    key={f}
                                    type="button"
                                    role="tab"
                                    aria-selected={filter === f}
                                    onClick={() => visit({ filter: f, c: undefined })}
                                    className={cn(
                                        'shrink-0 rounded-full px-3 py-1 text-xs font-medium transition',
                                        filter === f
                                            ? 'bg-primary text-primary-foreground'
                                            : 'bg-muted text-muted-foreground hover:text-foreground',
                                    )}
                                >
                                    {__(`inbox.filter.${f}`)}
                                    {f in counts && counts[f as keyof typeof counts] > 0 && (
                                        <span className="ms-1 tabular-nums opacity-80">
                                            {counts[f as keyof typeof counts]}
                                        </span>
                                    )}
                                </button>
                            ))}
                        </div>
                    </div>
                    <div className="flex-1 overflow-y-auto">
                        {conversations.data.length === 0 ? (
                            <EmptyState
                                className="m-3"
                                icon={<InboxIcon className="size-6" />}
                                title={__('No conversations')}
                                description={__('Replies to your messages appear here.')}
                            />
                        ) : (
                            <ul>
                                {conversations.data.map((c) => (
                                    <li key={c.id}>
                                        <button
                                            type="button"
                                            onClick={() => visit({ c: c.id })}
                                            className={cn(
                                                'flex w-full gap-3 border-b px-3 py-3 text-start transition hover:bg-muted/50',
                                                selected?.id === c.id && 'bg-muted',
                                            )}
                                        >
                                            <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-semibold text-primary">
                                                {(c.name ?? '#').slice(0, 2).toUpperCase()}
                                            </span>
                                            <span className="min-w-0 flex-1">
                                                <span className="flex items-baseline gap-2">
                                                    <span
                                                        className={cn(
                                                            'truncate text-sm',
                                                            c.unread > 0
                                                                ? 'font-semibold'
                                                                : 'font-medium',
                                                        )}
                                                    >
                                                        {c.name ?? c.address}
                                                    </span>
                                                    <span className="ms-auto shrink-0 text-xs text-muted-foreground">
                                                        {when(c.last_message_at)}
                                                    </span>
                                                </span>
                                                <span className="flex items-center gap-2">
                                                    <span className="truncate text-xs text-muted-foreground">
                                                        {c.preview_direction === 'outbound' &&
                                                            `${__('You')}: `}
                                                        {c.preview}
                                                    </span>
                                                    {c.unread > 0 && (
                                                        <span className="ms-auto flex size-5 shrink-0 items-center justify-center rounded-full bg-primary text-[10px] font-semibold text-primary-foreground">
                                                            {c.unread}
                                                        </span>
                                                    )}
                                                </span>
                                                {c.labels.length > 0 && (
                                                    <span className="mt-1 flex flex-wrap gap-1">
                                                        {c.labels.map((l) => (
                                                            <Badge
                                                                key={l}
                                                                variant="secondary"
                                                                className="px-1.5 py-0 text-[10px]"
                                                            >
                                                                {__(`inbox.label.${l}`)}
                                                            </Badge>
                                                        ))}
                                                    </span>
                                                )}
                                            </span>
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                        <div className="p-3">
                            <SimplePagination page={conversations} />
                        </div>
                    </div>
                </aside>

                <section
                    className={cn('min-w-0 flex-1 flex-col', selected ? 'flex' : 'hidden md:flex')}
                >
                    {selected ? (
                        <Thread
                            key={selected.id}
                            conversation={selected}
                            {...props}
                            onBack={() => visit({ c: undefined })}
                        />
                    ) : (
                        <div className="flex flex-1 items-center justify-center p-6">
                            <EmptyState
                                icon={<InboxIcon className="size-6" />}
                                title={__('Select a conversation')}
                                description={__(
                                    'Pick a conversation on the left to read and reply.',
                                )}
                            />
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}

function Thread({
    conversation: c,
    templates,
    members,
    max_segments,
    onBack,
}: Props & { conversation: Detail; onBack: () => void }) {
    const __ = useTrans();
    const term = useTerm();
    const can = useCan();
    const [body, setBody] = useState('');
    const [template, setTemplate] = useState(FREE);
    const [sending, setSending] = useState(false);
    const [error, setError] = useState<string | undefined>();
    const end = useRef<HTMLDivElement>(null);
    const info = analyseSms(body);

    useEffect(() => end.current?.scrollIntoView({ block: 'end' }), [c.messages.length]);

    const patch = (data: Record<string, string | null>) =>
        router.patch(update.url({ conversation: c.id }), data, { preserveScroll: true });
    const snooze = (hours: number) =>
        patch({
            status: 'snoozed',
            snoozed_until: new Date(Date.now() + hours * 3_600_000).toISOString(),
        });
    const send = (e: React.FormEvent) => {
        e.preventDefault();
        setSending(true);
        setError(undefined);
        router.post(
            reply.url({ conversation: c.id }),
            template === FREE ? { body } : { template_key: template },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setBody('');
                    setTemplate(FREE);
                },
                onError: (errors) => setError(errors.body ?? errors.template_key),
                onFinish: () => setSending(false),
            },
        );
    };
    const appt = c.person?.next_appointment;

    return (
        <>
            <header className="flex flex-wrap items-center gap-2 border-b p-3">
                <Button
                    variant="ghost"
                    size="icon"
                    className="md:hidden"
                    onClick={onBack}
                    aria-label={__('Back')}
                >
                    <ArrowLeft className="size-4" />
                </Button>
                <div className="min-w-0">
                    <p className="truncate font-semibold">{c.name ?? c.address}</p>
                    <p className="font-mono text-xs text-muted-foreground">{c.address}</p>
                </div>
                <div className="ms-auto flex flex-wrap items-center gap-2">
                    <Select
                        value={c.assigned_user_id ?? NOBODY}
                        onValueChange={(v) => patch({ assigned_user_id: v === NOBODY ? null : v })}
                    >
                        <SelectTrigger size="sm" className="w-40" aria-label={__('Assigned to')}>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={NOBODY}>{__('Unassigned')}</SelectItem>
                            {members.map((m) => (
                                <SelectItem key={m.id} value={m.id}>
                                    {m.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    {c.status !== 'resolved' && (
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button size="sm" variant="outline">
                                    <AlarmClock className="size-4" />
                                    {__('Snooze')}
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                <DropdownMenuItem onSelect={() => snooze(1)}>
                                    {__('1 hour')}
                                </DropdownMenuItem>
                                <DropdownMenuItem onSelect={() => snooze(4)}>
                                    {__('4 hours')}
                                </DropdownMenuItem>
                                <DropdownMenuItem onSelect={() => snooze(24)}>
                                    {__('Tomorrow')}
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    )}
                    {c.status === 'resolved' ? (
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() => patch({ status: 'open' })}
                        >
                            <RotateCcw className="size-4" />
                            {__('Reopen')}
                        </Button>
                    ) : (
                        <Button size="sm" onClick={() => patch({ status: 'resolved' })}>
                            <CheckCheck className="size-4" />
                            {__('Resolve')}
                        </Button>
                    )}
                </div>
            </header>

            <div className="flex items-center gap-3 border-b bg-muted/30 px-4 py-2 text-sm">
                {c.person ? (
                    <>
                        <Link
                            href={personShow.url({ person: c.person.id })}
                            className="font-medium hover:underline"
                        >
                            {c.person.name}
                        </Link>
                        <span className="text-xs text-muted-foreground">{c.person.number}</span>
                        {appt ? (
                            <span className="ms-auto flex items-center gap-1.5 text-xs">
                                <CalendarClock className="size-3.5 text-muted-foreground" />
                                {new Date(appt.starts_at).toLocaleString([], {
                                    dateStyle: 'medium',
                                    timeStyle: 'short',
                                })}
                                {appt.type && (
                                    <span className="text-muted-foreground">· {appt.type}</span>
                                )}
                                <Badge variant="outline" className="ms-1">
                                    {__(`confirmation.${appt.confirmation_status}`)}
                                </Badge>
                            </span>
                        ) : (
                            <span className="ms-auto text-xs text-muted-foreground">
                                {__('No upcoming :appointment', {
                                    appointment: term('appointment').toLowerCase(),
                                })}
                            </span>
                        )}
                    </>
                ) : (
                    <>
                        <span className="text-muted-foreground">{__('Unknown number')}</span>
                        {can('records.create') && (
                            <Button size="sm" variant="outline" className="ms-auto" asChild>
                                <Link
                                    href={peopleIndex.url(undefined, {
                                        query: { new_phone: c.address },
                                    })}
                                >
                                    <UserPlus className="size-4" />
                                    {__('Add as :term', { term: term('person').toLowerCase() })}
                                </Link>
                            </Button>
                        )}
                    </>
                )}
            </div>

            <div className="flex-1 space-y-2 overflow-y-auto p-4">
                {c.messages.map((m) => {
                    const mine = m.direction === 'outbound';
                    return (
                        <div
                            key={m.id}
                            className={cn('flex', mine ? 'justify-end' : 'justify-start')}
                        >
                            <div
                                className={cn(
                                    'max-w-[80%] rounded-2xl px-3.5 py-2 text-sm shadow-xs',
                                    mine
                                        ? 'rounded-br-md bg-primary text-primary-foreground'
                                        : 'rounded-bl-md bg-muted',
                                )}
                            >
                                <p className="break-words whitespace-pre-wrap">{m.body}</p>
                                <p
                                    className={cn(
                                        'mt-1 text-[10px]',
                                        mine
                                            ? 'text-primary-foreground/70'
                                            : 'text-muted-foreground',
                                    )}
                                >
                                    {when(m.at)}
                                    {mine && ` · ${__(`message.${m.status}`)}`}
                                </p>
                            </div>
                        </div>
                    );
                })}
                <div ref={end} />
            </div>

            {can('messages.send') && (
                <form onSubmit={send} className="space-y-2 border-t p-3">
                    <div className="flex items-center gap-2">
                        <Select value={template} onValueChange={setTemplate}>
                            <SelectTrigger size="sm" className="w-56" aria-label={__('Template')}>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={FREE}>{__('Write my own')}</SelectItem>
                                {templates.map((t) => (
                                    <SelectItem key={t.key} value={t.key}>
                                        {t.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {template === FREE && body !== '' && (
                            <span
                                className={cn(
                                    'ms-auto text-xs text-muted-foreground',
                                    info.segments > max_segments && 'text-destructive',
                                )}
                            >
                                {__(':n SMS · :left left', {
                                    n: info.segments,
                                    left: info.remaining,
                                })}
                            </span>
                        )}
                    </div>
                    <div className="flex items-end gap-2">
                        {template === FREE ? (
                            <Textarea
                                value={body}
                                onChange={(e) => setBody(e.target.value)}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter' && (e.metaKey || e.ctrlKey)) send(e);
                                }}
                                placeholder={__('Type a reply…')}
                                rows={2}
                                maxLength={1000}
                                className="min-h-11 resize-none"
                                aria-label={__('Reply')}
                            />
                        ) : (
                            <p className="flex-1 rounded-md border bg-muted/40 px-3 py-2.5 text-sm text-muted-foreground">
                                {__('The template is filled in for this :term when sent.', {
                                    term: term('person').toLowerCase(),
                                })}
                            </p>
                        )}
                        <Button
                            type="submit"
                            size="icon"
                            className="size-11 shrink-0 rounded-full"
                            disabled={
                                sending ||
                                (template === FREE &&
                                    (body.trim() === '' || info.segments > max_segments))
                            }
                            aria-label={__('Send')}
                        >
                            {sending ? <Spinner /> : <Send className="size-4" />}
                        </Button>
                    </div>
                    <InputError message={error} />
                </form>
            )}
        </>
    );
}
