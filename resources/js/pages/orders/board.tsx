import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowRight, Plus } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/layout/page-header';
import { PersonPicker, type PickedPerson } from '@/components/records/person-picker';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Sheet, SheetContent, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/lib/i18n';
import { formatMinor } from '@/lib/money';
import { useTerm } from '@/lib/terms';
import { cn } from '@/lib/utils';
import { index, stage as stageRoute, store, update } from '@/routes/orders';
import { show as personShow } from '@/routes/people';

type Stage = { key: string; label: string; color: string; stage: string };
type Field = { key: string; label: string; type: string };
type Order = {
    id: string;
    number: string;
    stage: string;
    person_id: string;
    person_name: string | null;
    attributes: Record<string, string>;
    promised_date: string | null;
    total_minor: number;
    paid_minor: number;
    balance_minor: number;
    currency: string;
    notes: string | null;
    stage_changed_at: string | null;
    ready_at: string | null;
};

/** Days since an ISO time, for "waiting" badges. */
export function daysSince(iso: string | null, now = Date.now()): number {
    return iso ? Math.floor((now - new Date(iso).getTime()) / 86_400_000) : 0;
}

export default function OrdersBoard({
    orders,
    stages,
    fields,
    currency,
    show_closed,
}: {
    orders: Order[];
    stages: Stage[];
    fields: Field[];
    currency: string;
    show_closed: boolean;
}) {
    const __ = useTrans();
    const term = useTerm();
    const [editing, setEditing] = useState<Order | 'new' | null>(null);
    const [dragging, setDragging] = useState<string | null>(null);
    const move = (id: string, stage: string) =>
        router.put(stageRoute.url({ order: id }), { stage }, { preserveScroll: true });
    const today = new Date().toISOString().slice(0, 10);

    return (
        <>
            <Head title={term('order', true)} />
            <div className="flex flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title={term('order', true)}
                    description={__('Drag a card or use the arrow to move it to the next stage.')}
                    actions={
                        <>
                            <label className="flex items-center gap-2 text-sm">
                                <Switch
                                    checked={show_closed}
                                    onCheckedChange={(v) =>
                                        router.get(
                                            index.url(undefined, { query: v ? { closed: 1 } : {} }),
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                />
                                {__('Show older closed')}
                            </label>
                            <Button size="sm" onClick={() => setEditing('new')}>
                                <Plus className="size-4" />
                                {__('New :term', { term: term('order').toLowerCase() })}
                            </Button>
                        </>
                    }
                />
                <div className="flex gap-3 overflow-x-auto pb-2">
                    {stages.map((s, i) => {
                        const items = orders.filter((o) => o.stage === s.key);
                        const next =
                            stages[i + 1] && stages[i + 1].stage !== 'cancelled'
                                ? stages[i + 1]
                                : null;
                        return (
                            <section
                                key={s.key}
                                className={cn(
                                    'flex w-72 shrink-0 flex-col rounded-2xl border bg-muted/20',
                                    dragging && 'ring-1 ring-primary/30',
                                )}
                                onDragOver={(e) => e.preventDefault()}
                                onDrop={() => {
                                    if (dragging) move(dragging, s.key);
                                    setDragging(null);
                                }}
                            >
                                <header className="flex items-center gap-2 border-b px-3 py-2 text-sm font-medium">
                                    <span
                                        className="size-2 rounded-full"
                                        style={{ backgroundColor: s.color }}
                                        aria-hidden
                                    />
                                    {__(s.label)}
                                    <span className="ms-auto text-muted-foreground tabular-nums">
                                        {items.length}
                                    </span>
                                </header>
                                <ul className="flex min-h-24 flex-col gap-2 p-2">
                                    {items.map((o) => {
                                        const waiting = daysSince(o.stage_changed_at);
                                        const overdue =
                                            o.promised_date !== null &&
                                            o.promised_date < today &&
                                            s.stage === 'open';
                                        return (
                                            <li
                                                key={o.id}
                                                draggable
                                                onDragStart={() => setDragging(o.id)}
                                                onDragEnd={() => setDragging(null)}
                                                className="cursor-grab rounded-md border bg-background p-2 text-sm shadow-xs"
                                            >
                                                <button
                                                    type="button"
                                                    className="w-full text-start"
                                                    onClick={() => setEditing(o)}
                                                >
                                                    <div className="flex items-center gap-2">
                                                        <span className="font-semibold">
                                                            {o.number}
                                                        </span>
                                                        {o.balance_minor > 0 && (
                                                            <Badge
                                                                variant="outline"
                                                                className="ms-auto text-destructive"
                                                            >
                                                                {formatMinor(
                                                                    o.balance_minor,
                                                                    o.currency,
                                                                )}
                                                            </Badge>
                                                        )}
                                                    </div>
                                                    <div className="truncate">{o.person_name}</div>
                                                    <div className="truncate text-xs text-muted-foreground">
                                                        {fields
                                                            .map((f) => o.attributes[f.key])
                                                            .filter(Boolean)
                                                            .join(' · ')}
                                                    </div>
                                                </button>
                                                <div className="mt-2 flex items-center gap-2 text-xs">
                                                    {o.promised_date && (
                                                        <span
                                                            className={
                                                                overdue
                                                                    ? 'font-medium text-destructive'
                                                                    : 'text-muted-foreground'
                                                            }
                                                        >
                                                            {new Date(
                                                                `${o.promised_date}T00:00:00`,
                                                            ).toLocaleDateString()}
                                                        </span>
                                                    )}
                                                    {waiting > 0 && (
                                                        <span className="text-muted-foreground">
                                                            {__(':n days here', { n: waiting })}
                                                        </span>
                                                    )}
                                                    <Link
                                                        href={personShow.url({
                                                            person: o.person_id,
                                                        })}
                                                        className="text-primary hover:underline"
                                                    >
                                                        {term('person')}
                                                    </Link>
                                                    {next && (
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            className="ms-auto h-7 gap-1 px-2 text-xs"
                                                            onClick={() => move(o.id, next.key)}
                                                        >
                                                            {__(next.label)}
                                                            <ArrowRight className="size-3" />
                                                        </Button>
                                                    )}
                                                </div>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </section>
                        );
                    })}
                </div>
            </div>
            <Sheet open={editing !== null} onOpenChange={(o) => !o && setEditing(null)}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
                    <SheetHeader>
                        <SheetTitle>
                            {editing === 'new'
                                ? __('New :term', { term: term('order').toLowerCase() })
                                : editing?.number}
                        </SheetTitle>
                    </SheetHeader>
                    {editing !== null && (
                        <OrderForm
                            key={editing === 'new' ? 'new' : editing.id}
                            order={editing === 'new' ? null : editing}
                            fields={fields}
                            currency={currency}
                            onDone={() => setEditing(null)}
                        />
                    )}
                </SheetContent>
            </Sheet>
        </>
    );
}

function OrderForm({
    order,
    fields,
    currency,
    onDone,
}: {
    order: Order | null;
    fields: Field[];
    currency: string;
    onDone: () => void;
}) {
    const __ = useTrans();
    const term = useTerm();
    const form = useForm({
        person: order
            ? ({
                  id: order.person_id,
                  name: order.person_name ?? '',
                  number: '',
                  phone: null,
              } as PickedPerson)
            : null,
        attributes: Object.fromEntries(fields.map((f) => [f.key, order?.attributes[f.key] ?? ''])),
        promised_date: order?.promised_date ?? '',
        total: order ? order.total_minor / 100 : 0,
        paid: order ? order.paid_minor / 100 : 0,
        notes: order?.notes ?? '',
    });
    const e = form.errors as Record<string, string | undefined>;

    return (
        <form
            className="grid gap-4 px-4 pb-6"
            onSubmit={(ev) => {
                ev.preventDefault();
                form.transform((d) => ({
                    person_id: d.person?.id ?? '',
                    attributes: d.attributes,
                    promised_date: d.promised_date || null,
                    total_minor: Math.round(Number(d.total) * 100),
                    paid_minor: Math.round(Number(d.paid) * 100),
                    notes: d.notes || null,
                }));
                if (order)
                    form.put(update.url({ order: order.id }), {
                        preserveScroll: true,
                        onSuccess: onDone,
                    });
                else form.post(store.url(), { preserveScroll: true, onSuccess: onDone });
            }}
        >
            <div className="grid gap-1.5">
                <Label htmlFor="o-person">{term('person')}</Label>
                <PersonPicker
                    id="o-person"
                    value={form.data.person}
                    onChange={(p) => form.setData('person', p)}
                />
                <InputError message={e.person_id} />
            </div>
            {fields.map((f) => (
                <div key={f.key} className="grid gap-1.5">
                    <Label htmlFor={`o-${f.key}`}>{f.label}</Label>
                    {f.type === 'text' ? (
                        <Textarea
                            id={`o-${f.key}`}
                            rows={2}
                            value={form.data.attributes[f.key]}
                            onChange={(x) =>
                                form.setData('attributes', {
                                    ...form.data.attributes,
                                    [f.key]: x.target.value,
                                })
                            }
                        />
                    ) : (
                        <Input
                            id={`o-${f.key}`}
                            value={form.data.attributes[f.key]}
                            onChange={(x) =>
                                form.setData('attributes', {
                                    ...form.data.attributes,
                                    [f.key]: x.target.value,
                                })
                            }
                        />
                    )}
                </div>
            ))}
            <div className="grid grid-cols-3 gap-3">
                <div className="grid gap-1.5">
                    <Label htmlFor="o-total">
                        {__('Total')} ({currency})
                    </Label>
                    <Input
                        id="o-total"
                        type="number"
                        min={0}
                        step="0.01"
                        value={form.data.total}
                        onChange={(x) => form.setData('total', Number(x.target.value))}
                    />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="o-paid">
                        {__('Paid')} ({currency})
                    </Label>
                    <Input
                        id="o-paid"
                        type="number"
                        min={0}
                        step="0.01"
                        value={form.data.paid}
                        onChange={(x) => form.setData('paid', Number(x.target.value))}
                    />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="o-date">{__('Promised')}</Label>
                    <Input
                        id="o-date"
                        type="date"
                        value={form.data.promised_date}
                        onChange={(x) => form.setData('promised_date', x.target.value)}
                    />
                </div>
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="o-notes">{__('Notes')}</Label>
                <Textarea
                    id="o-notes"
                    rows={2}
                    value={form.data.notes}
                    onChange={(x) => form.setData('notes', x.target.value)}
                />
            </div>
            <Button type="submit" disabled={form.processing || !form.data.person}>
                {__('Save')}
            </Button>
        </form>
    );
}
