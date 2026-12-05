import { Head, Link, router } from '@inertiajs/react';
import { Download, RotateCcw, UserCheck } from 'lucide-react';
import { useState } from 'react';
import { ResponsiveDialog } from '@/components/foundation/responsive-dialog';
import { EmptyState } from '@/components/foundation/states';
import { PageHeader } from '@/components/layout/page-header';
import { SmsComposer, type Variable } from '@/components/messaging/sms-composer';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useLive } from '@/hooks/use-live';
import { useTrans } from '@/lib/i18n';
import { useCan } from '@/lib/permissions';
import { exportMethod as exportRoute, index, resend } from '@/routes/not-received';
import { show as personShow } from '@/routes/people';

type SendRow = {
    batch: string;
    at: string;
    total: number;
    reached: number;
    missing: number;
    category: string;
    body: string;
};

type Missing = {
    id: string;
    person_id: string | null;
    name: string | null;
    to: string;
    status: string;
    error: string | null;
};

/** Pick a send and see who never got it; send it to them again or download the list. */
export default function NotReceived({
    sends,
    batch,
    missing,
    variables,
    max_segments: maxSegments,
}: {
    sends: SendRow[];
    batch: string | null;
    missing: Missing[];
    variables: Variable[];
    max_segments: number;
}) {
    const __ = useTrans();
    const can = useCan();
    useLive('messages', () => router.reload({ only: ['sends', 'missing'] }));
    const current = sends.find((s) => s.batch === batch) ?? null;
    const [editing, setEditing] = useState(false);
    const [body, setBody] = useState('');
    const [sending, setSending] = useState(false);
    const openEditor = () => {
        setBody(current?.body ?? '');
        setEditing(true);
    };
    const sendAgain = () => {
        if (!current) return;
        setSending(true);
        router.post(
            resend.url(),
            { batch: current.batch, body },
            {
                preserveScroll: true,
                onSuccess: () => setEditing(false),
                onFinish: () => setSending(false),
            },
        );
    };
    const dt = (v: string) =>
        new Date(v).toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' });

    return (
        <>
            <Head title={__('Not received')} />
            <div className="flex flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title={__('Not received')}
                    description={__(
                        'Pick a message you sent to see who never got it. People who got the same text from another send are counted as received.',
                    )}
                />

                {sends.length === 0 ? (
                    <EmptyState
                        title={__('No sends yet')}
                        description={__('Messages you send to many people appear here.')}
                    />
                ) : (
                    <>
                        <Select
                            value={batch ?? undefined}
                            onValueChange={(v) =>
                                router.get(index.url(), { batch: v }, { preserveScroll: true })
                            }
                        >
                            <SelectTrigger
                                className="h-auto min-h-11 w-full text-start md:max-w-2xl"
                                aria-label={__('Message')}
                            >
                                <SelectValue placeholder={__('Choose a message')} />
                            </SelectTrigger>
                            <SelectContent className="max-w-[calc(100vw-2rem)]">
                                {sends.map((s) => (
                                    <SelectItem key={s.batch} value={s.batch}>
                                        <span className="block max-w-[34rem] truncate">
                                            {dt(s.at)} · {s.body}
                                        </span>
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>

                        {current && (
                            <div className="grid gap-4 rounded-2xl border bg-card p-5">
                                <p className="text-sm whitespace-pre-wrap">{current.body}</p>
                                <div className="flex flex-wrap gap-2 text-sm">
                                    <Badge variant="outline">
                                        {__(':count sent', { count: current.total })}
                                    </Badge>
                                    <Badge variant="outline">
                                        {__(':count reached the network', {
                                            count: current.reached,
                                        })}
                                    </Badge>
                                    <Badge variant={missing.length > 0 ? 'destructive' : 'outline'}>
                                        {__(':count never got it', { count: missing.length })}
                                    </Badge>
                                </div>
                                {missing.length > 0 && (
                                    <div className="flex flex-wrap gap-2">
                                        {can('messages.send_bulk') && (
                                            <Button size="sm" onClick={openEditor}>
                                                <RotateCcw className="size-4" />
                                                {__('Edit and send again to :count people', {
                                                    count: missing.length,
                                                })}
                                            </Button>
                                        )}
                                        <Button size="sm" variant="outline" asChild>
                                            <a
                                                href={exportRoute.url(undefined, {
                                                    query: { batch: current.batch },
                                                })}
                                            >
                                                <Download className="size-4" />
                                                {__('Download list')}
                                            </a>
                                        </Button>
                                    </div>
                                )}
                            </div>
                        )}

                        {current && missing.length === 0 ? (
                            <EmptyState
                                icon={<UserCheck className="size-6" />}
                                title={__('Everyone got this message')}
                                description={__('Every recipient of this send was reached.')}
                            />
                        ) : (
                            <ul className="divide-y rounded-2xl border bg-card">
                                {missing.map((m) => (
                                    <li
                                        key={m.id}
                                        className="flex flex-wrap items-center gap-x-3 gap-y-1 p-3 text-sm"
                                    >
                                        <span className="min-w-0 flex-1">
                                            {m.person_id ? (
                                                <Link
                                                    href={personShow.url({ person: m.person_id })}
                                                    className="font-medium hover:underline"
                                                >
                                                    {m.name ?? m.to}
                                                </Link>
                                            ) : (
                                                <span className="font-medium">
                                                    {m.name ?? m.to}
                                                </span>
                                            )}
                                            <span className="block text-xs text-muted-foreground tabular-nums">
                                                {m.to}
                                            </span>
                                        </span>
                                        <Badge variant="outline">{__(`message.${m.status}`)}</Badge>
                                        {m.error && (
                                            <span className="w-full truncate text-xs text-muted-foreground">
                                                {m.error}
                                            </span>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </>
                )}
            </div>
            <ResponsiveDialog
                open={editing}
                onOpenChange={setEditing}
                title={__('Send again to people who never got it')}
                description={__(
                    'Edit the message if you like. It goes out now as a new send to :count people; each one uses SMS credit.',
                    { count: missing.length },
                )}
            >
                <SmsComposer
                    id="resend-body"
                    value={body}
                    onChange={setBody}
                    variables={variables}
                    maxSegments={maxSegments}
                />
                <div className="mt-4 flex justify-end gap-2">
                    <Button variant="outline" onClick={() => setEditing(false)}>
                        {__('Cancel')}
                    </Button>
                    <Button onClick={sendAgain} disabled={sending || body.trim() === ''}>
                        <RotateCcw className="size-4" />
                        {__('Send to :count people', { count: missing.length })}
                    </Button>
                </div>
            </ResponsiveDialog>
        </>
    );
}
