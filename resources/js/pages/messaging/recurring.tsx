import { Head, router, useForm } from '@inertiajs/react';
import { Plus, Repeat, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmptyState } from '@/components/foundation/states';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/layout/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Sheet, SheetContent, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Switch } from '@/components/ui/switch';
import { useDebounce } from '@/hooks/use-debounce';
import { useTrans } from '@/lib/i18n';
import { useTerm } from '@/lib/terms';
import { destroy, preview, store, update } from '@/routes/recurring';

type Schedule = {
    id: string;
    name: string;
    rrule: string;
    send_time: string;
    audience: string;
    template_key: string;
    category: string;
    is_active: boolean;
    next_run_at: string | null;
    last_run_at: string | null;
};
type Freq = 'DAILY' | 'WEEKLY' | 'MONTHLY' | 'CUSTOM';
const DAYS = ['MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU'];

/** Builds an RRULE from the simple frequency controls. */
export function buildRrule(freq: Freq, days: string[], monthDay: number, custom: string): string {
    if (freq === 'CUSTOM') return custom;
    if (freq === 'WEEKLY') return `FREQ=WEEKLY;BYDAY=${(days.length ? days : ['MO']).join(',')}`;
    if (freq === 'MONTHLY') return `FREQ=MONTHLY;BYMONTHDAY=${monthDay}`;
    return 'FREQ=DAILY';
}

function parseRrule(rrule: string): { freq: Freq; days: string[]; monthDay: number } {
    const parts = Object.fromEntries(rrule.split(';').map((p) => p.split('=')));
    if (parts.FREQ === 'WEEKLY' && parts.BYDAY && Object.keys(parts).length === 2)
        return { freq: 'WEEKLY', days: parts.BYDAY.split(','), monthDay: 1 };
    if (parts.FREQ === 'MONTHLY' && parts.BYMONTHDAY && Object.keys(parts).length === 2)
        return { freq: 'MONTHLY', days: [], monthDay: Number(parts.BYMONTHDAY) };
    if (rrule === 'FREQ=DAILY') return { freq: 'DAILY', days: [], monthDay: 1 };
    return { freq: 'CUSTOM', days: [], monthDay: 1 };
}

export default function Recurring({
    schedules,
    audiences,
    templates,
    categories,
    default_send_time,
}: {
    schedules: Schedule[];
    audiences: string[];
    templates: { key: string; name: string; category: string }[];
    categories: string[];
    default_send_time: string;
}) {
    const __ = useTrans();
    const term = useTerm();
    const [editing, setEditing] = useState<Schedule | 'new' | null>(null);
    const audienceLabel = (a: string) =>
        __(`audience.${a}`, {
            term: term('person', true).toLowerCase(),
            appointment: term('appointment').toLowerCase(),
        });

    return (
        <>
            <Head title={__('Recurring messages')} />
            <div className="flex flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title={__('Recurring messages')}
                    description={__(
                        'Messages that go out on a schedule to a group, e.g. a monthly recall nudge.',
                    )}
                    actions={
                        <Button size="sm" onClick={() => setEditing('new')}>
                            <Plus className="size-4" />
                            {__('New schedule')}
                        </Button>
                    }
                />
                {schedules.length === 0 ? (
                    <EmptyState
                        icon={<Repeat className="size-6" />}
                        title={__('No recurring messages')}
                        action={
                            <Button onClick={() => setEditing('new')}>{__('New schedule')}</Button>
                        }
                    />
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {schedules.map((s) => (
                            <li
                                key={s.id}
                                className="flex flex-wrap items-center gap-3 p-3 text-sm"
                            >
                                <Switch
                                    checked={s.is_active}
                                    aria-label={__('Active')}
                                    onCheckedChange={(v) =>
                                        router.put(
                                            update.url({ schedule: s.id }),
                                            { ...s, is_active: v },
                                            { preserveScroll: true },
                                        )
                                    }
                                />
                                <div className="min-w-0 flex-1">
                                    <div className="font-medium">{s.name}</div>
                                    <div className="text-xs text-muted-foreground">
                                        {audienceLabel(s.audience)} ·{' '}
                                        {templates.find((t) => t.key === s.template_key)?.name ??
                                            s.template_key}{' '}
                                        · <code>{s.rrule}</code>{' '}
                                        {__('at :time', { time: s.send_time })}
                                    </div>
                                </div>
                                {s.next_run_at && (
                                    <Badge variant="outline">
                                        {__('Next: :when', {
                                            when: new Date(s.next_run_at).toLocaleString([], {
                                                dateStyle: 'medium',
                                                timeStyle: 'short',
                                            }),
                                        })}
                                    </Badge>
                                )}
                                <Button size="sm" variant="ghost" onClick={() => setEditing(s)}>
                                    {__('Edit')}
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
            <Sheet open={editing !== null} onOpenChange={(o) => !o && setEditing(null)}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
                    <SheetHeader>
                        <SheetTitle>
                            {editing === 'new' ? __('New schedule') : __('Edit schedule')}
                        </SheetTitle>
                    </SheetHeader>
                    {editing !== null && (
                        <ScheduleForm
                            key={editing === 'new' ? 'new' : editing.id}
                            schedule={editing === 'new' ? null : editing}
                            audiences={audiences}
                            audienceLabel={audienceLabel}
                            templates={templates}
                            categories={categories}
                            defaultSendTime={default_send_time}
                            onDone={() => setEditing(null)}
                        />
                    )}
                </SheetContent>
            </Sheet>
        </>
    );
}

function ScheduleForm({
    schedule,
    audiences,
    audienceLabel,
    templates,
    categories,
    defaultSendTime,
    onDone,
}: {
    schedule: Schedule | null;
    audiences: string[];
    audienceLabel: (a: string) => string;
    templates: { key: string; name: string; category: string }[];
    categories: string[];
    defaultSendTime: string;
    onDone: () => void;
}) {
    const __ = useTrans();
    const parsed = parseRrule(schedule?.rrule ?? 'FREQ=MONTHLY;BYMONTHDAY=1');
    const [freq, setFreq] = useState<Freq>(parsed.freq);
    const [days, setDays] = useState<string[]>(parsed.days);
    const [monthDay, setMonthDay] = useState(parsed.monthDay);
    const [custom, setCustom] = useState(schedule?.rrule ?? '');
    const [next, setNext] = useState<string[]>([]);
    const form = useForm({
        name: schedule?.name ?? '',
        send_time: schedule?.send_time ?? defaultSendTime,
        audience: schedule?.audience ?? audiences[0],
        template_key: schedule?.template_key ?? templates[0]?.key ?? '',
        category: schedule?.category ?? categories[0],
        is_active: schedule?.is_active ?? true,
    });
    const rrule = buildRrule(freq, days, monthDay, custom);
    const debounced = useDebounce(`${rrule}|${form.data.send_time}`, 400);
    const e = form.errors as Record<string, string | undefined>;

    useEffect(() => {
        const [r, t] = debounced.split('|');
        if (!r || !t) return;
        const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
        fetch(preview.url(), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': token,
            },
            body: JSON.stringify({ rrule: r, send_time: t }),
        })
            .then((res) => (res.ok ? res.json() : []))
            .then(setNext)
            .catch(() => setNext([]));
    }, [debounced]);

    const select = (
        id: string,
        value: string,
        onChange: (v: string) => void,
        items: { value: string; label: string }[],
    ) => (
        <Select value={value} onValueChange={onChange}>
            <SelectTrigger id={id}>
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                {items.map((i) => (
                    <SelectItem key={i.value} value={i.value}>
                        {i.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );

    return (
        <form
            className="grid gap-4 px-4 pb-6"
            onSubmit={(ev) => {
                ev.preventDefault();
                form.transform((d) => ({ ...d, rrule }));
                if (schedule)
                    form.put(update.url({ schedule: schedule.id }), {
                        preserveScroll: true,
                        onSuccess: onDone,
                    });
                else form.post(store.url(), { preserveScroll: true, onSuccess: onDone });
            }}
        >
            <div className="grid gap-1.5">
                <Label htmlFor="rc-name">{__('Name')}</Label>
                <Input
                    id="rc-name"
                    required
                    value={form.data.name}
                    onChange={(x) => form.setData('name', x.target.value)}
                />
                <InputError message={e.name} />
            </div>
            <div className="grid grid-cols-2 gap-3">
                <div className="grid gap-1.5">
                    <Label htmlFor="rc-freq">{__('Repeats')}</Label>
                    {select('rc-freq', freq, (v) => setFreq(v as Freq), [
                        { value: 'DAILY', label: __('Every day') },
                        { value: 'WEEKLY', label: __('Weekly') },
                        { value: 'MONTHLY', label: __('Monthly') },
                        { value: 'CUSTOM', label: __('Custom (RRULE)') },
                    ])}
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="rc-time">{__('Time')}</Label>
                    <Input
                        id="rc-time"
                        type="time"
                        value={form.data.send_time}
                        onChange={(x) => form.setData('send_time', x.target.value)}
                    />
                </div>
            </div>
            {freq === 'WEEKLY' && (
                <div className="flex flex-wrap gap-1" role="group" aria-label={__('Days')}>
                    {DAYS.map((d, i) => (
                        <Button
                            key={d}
                            type="button"
                            size="sm"
                            variant={days.includes(d) ? 'default' : 'outline'}
                            aria-pressed={days.includes(d)}
                            onClick={() =>
                                setDays(
                                    days.includes(d) ? days.filter((x) => x !== d) : [...days, d],
                                )
                            }
                        >
                            {__(`weekday.${i + 1}`)}
                        </Button>
                    ))}
                </div>
            )}
            {freq === 'MONTHLY' && (
                <div className="grid gap-1.5 sm:max-w-40">
                    <Label htmlFor="rc-day">{__('Day of month')}</Label>
                    <Input
                        id="rc-day"
                        type="number"
                        min={1}
                        max={28}
                        value={monthDay}
                        onChange={(x) => setMonthDay(Number(x.target.value))}
                    />
                </div>
            )}
            {freq === 'CUSTOM' && (
                <div className="grid gap-1.5">
                    <Label htmlFor="rc-rrule">RRULE</Label>
                    <Input
                        id="rc-rrule"
                        className="font-mono"
                        value={custom}
                        onChange={(x) => setCustom(x.target.value)}
                        placeholder="FREQ=WEEKLY;INTERVAL=2;BYDAY=MO"
                    />
                </div>
            )}
            <InputError message={e.rrule} />
            {next.length > 0 && (
                <div className="rounded-md bg-muted/40 p-3 text-xs">
                    <div className="mb-1 font-medium">{__('Next runs')}</div>
                    <ul>
                        {next.map((n) => (
                            <li key={n}>
                                {new Date(n).toLocaleString([], {
                                    dateStyle: 'full',
                                    timeStyle: 'short',
                                })}
                            </li>
                        ))}
                    </ul>
                </div>
            )}
            <div className="grid gap-1.5">
                <Label htmlFor="rc-aud">{__('Group')}</Label>
                {select(
                    'rc-aud',
                    form.data.audience,
                    (v) => form.setData('audience', v),
                    audiences.map((a) => ({ value: a, label: audienceLabel(a) })),
                )}
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="rc-tpl">{__('Template')}</Label>
                {select(
                    'rc-tpl',
                    form.data.template_key,
                    (v) =>
                        form.setData((d) => ({
                            ...d,
                            template_key: v,
                            category: templates.find((t) => t.key === v)?.category ?? d.category,
                        })),
                    templates.map((t) => ({ value: t.key, label: t.name })),
                )}
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="rc-cat">{__('Category')}</Label>
                {select(
                    'rc-cat',
                    form.data.category,
                    (v) => form.setData('category', v),
                    categories.map((c) => ({ value: c, label: __(`category.${c}`) })),
                )}
            </div>
            <label className="flex items-center gap-2 text-sm">
                <Switch
                    checked={form.data.is_active}
                    onCheckedChange={(v) => form.setData('is_active', v)}
                />
                {__('Active')}
            </label>
            <div className="flex gap-2">
                <Button type="submit" disabled={form.processing}>
                    {__('Save')}
                </Button>
                {schedule && (
                    <ConfirmDialog
                        trigger={
                            <Button
                                type="button"
                                variant="ghost"
                                className="ms-auto text-destructive"
                            >
                                <Trash2 className="size-4" />
                                {__('Delete')}
                            </Button>
                        }
                        title={__('Delete this schedule?')}
                        confirmLabel={__('Delete')}
                        onConfirm={(close) =>
                            router.delete(destroy.url({ schedule: schedule.id }), {
                                onFinish: () => {
                                    close();
                                    onDone();
                                },
                            })
                        }
                    />
                )}
            </div>
        </form>
    );
}
