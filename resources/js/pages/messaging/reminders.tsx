import { Head, router, useForm } from '@inertiajs/react';
import { Bell, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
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
import { useTrans } from '@/lib/i18n';
import { useTerm } from '@/lib/terms';
import { destroy, store, update } from '@/routes/reminders';

type RuleRow = {
    id: string;
    name: string;
    trigger: string;
    offset_minutes: number;
    send_time: string | null;
    template_key: string;
    category: string;
    is_active: boolean;
    sort_order: number;
    pending: number;
    sent_30d: number;
};
type Unit = 'minutes' | 'hours' | 'days';
const FACTOR: Record<Unit, number> = { minutes: 1, hours: 60, days: 1440 };

/** Splits a signed minute offset into amount, unit and direction for the form. */
export function splitOffset(minutes: number): { amount: number; unit: Unit; before: boolean } {
    const abs = Math.abs(minutes);
    const unit: Unit =
        abs !== 0 && abs % 1440 === 0 ? 'days' : abs !== 0 && abs % 60 === 0 ? 'hours' : 'minutes';
    return { amount: abs / FACTOR[unit], unit, before: minutes < 0 };
}

export default function Reminders({
    rules,
    triggers,
    templates,
    categories,
    can_edit,
}: {
    rules: RuleRow[];
    triggers: string[];
    templates: { key: string; name: string; category: string }[];
    categories: string[];
    can_edit: boolean;
}) {
    const __ = useTrans();
    const term = useTerm();
    const [editing, setEditing] = useState<RuleRow | 'new' | null>(null);
    const tr = (t: string) =>
        __(`trigger.${t}`, {
            appointment: term('appointment').toLowerCase(),
            order: term('order').toLowerCase(),
        });
    const when = (r: RuleRow) => {
        const o = splitOffset(r.offset_minutes);
        const parts = [
            o.amount === 0
                ? __('At the moment')
                : __(o.before ? ':amount :unit before' : ':amount :unit after', {
                      amount: o.amount,
                      unit: __(`unit.${o.unit}`),
                  }),
        ];
        if (r.send_time) parts.push(__('at :time', { time: r.send_time }));
        return parts.join(' ');
    };

    return (
        <>
            <Head title={__('Reminders')} />
            <div className="flex flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title={__('Reminders')}
                    description={__(
                        'Automatic messages. Rescheduling or cancelling updates the reminders still waiting.',
                    )}
                    actions={
                        can_edit && (
                            <Button size="sm" onClick={() => setEditing('new')}>
                                <Plus className="size-4" />
                                {__('New reminder')}
                            </Button>
                        )
                    }
                />
                {rules.length === 0 ? (
                    <EmptyState icon={<Bell className="size-6" />} title={__('No reminders yet')} />
                ) : (
                    <ul className="divide-y rounded-2xl border">
                        {rules.map((r) => (
                            <li
                                key={r.id}
                                className="flex flex-wrap items-center gap-3 p-3 text-sm"
                            >
                                <Switch
                                    checked={r.is_active}
                                    disabled={!can_edit}
                                    aria-label={__('Active')}
                                    onCheckedChange={(v) =>
                                        router.put(
                                            update.url({ rule: r.id }),
                                            { ...r, is_active: v },
                                            { preserveScroll: true },
                                        )
                                    }
                                />
                                <div className="min-w-0 flex-1">
                                    <div className="font-medium">{r.name}</div>
                                    <div className="text-xs text-muted-foreground">
                                        {tr(r.trigger)} · {when(r)} ·{' '}
                                        {templates.find((t) => t.key === r.template_key)?.name ??
                                            r.template_key}
                                    </div>
                                </div>
                                {r.pending > 0 && (
                                    <Badge variant="outline">
                                        {__(':count waiting', { count: r.pending })}
                                    </Badge>
                                )}
                                <span className="text-xs text-muted-foreground">
                                    {__(':count sent (30 days)', { count: r.sent_30d })}
                                </span>
                                {can_edit && (
                                    <Button size="sm" variant="ghost" onClick={() => setEditing(r)}>
                                        {__('Edit')}
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
            <Sheet open={editing !== null} onOpenChange={(o) => !o && setEditing(null)}>
                <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
                    <SheetHeader>
                        <SheetTitle>
                            {editing === 'new' ? __('New reminder') : __('Edit reminder')}
                        </SheetTitle>
                    </SheetHeader>
                    {editing !== null && (
                        <RuleForm
                            key={editing === 'new' ? 'new' : editing.id}
                            rule={editing === 'new' ? null : editing}
                            triggers={triggers}
                            templates={templates}
                            categories={categories}
                            tr={tr}
                            onDone={() => setEditing(null)}
                        />
                    )}
                </SheetContent>
            </Sheet>
        </>
    );
}

function RuleForm({
    rule,
    triggers,
    templates,
    categories,
    tr,
    onDone,
}: {
    rule: RuleRow | null;
    triggers: string[];
    templates: { key: string; name: string; category: string }[];
    categories: string[];
    tr: (t: string) => string;
    onDone: () => void;
}) {
    const __ = useTrans();
    const o = splitOffset(rule?.offset_minutes ?? 0);
    const form = useForm({
        name: rule?.name ?? '',
        trigger: rule?.trigger ?? triggers[0],
        amount: o.amount,
        unit: o.unit,
        before: o.before,
        send_time: rule?.send_time ?? '',
        template_key: rule?.template_key ?? templates[0]?.key ?? '',
        category: rule?.category ?? categories[0],
        is_active: rule?.is_active ?? true,
        sort_order: rule?.sort_order ?? 100,
    });
    const e = form.errors as Record<string, string | undefined>;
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
                        {__(i.label)}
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
                form.transform((d) => ({
                    name: d.name,
                    trigger: d.trigger,
                    offset_minutes: (d.before ? -1 : 1) * Number(d.amount) * FACTOR[d.unit],
                    send_time: d.send_time || null,
                    template_key: d.template_key,
                    category: d.category,
                    is_active: d.is_active,
                    sort_order: d.sort_order,
                }));
                if (rule)
                    form.put(update.url({ rule: rule.id }), {
                        preserveScroll: true,
                        onSuccess: onDone,
                    });
                else form.post(store.url(), { preserveScroll: true, onSuccess: onDone });
            }}
        >
            <div className="grid gap-1.5">
                <Label htmlFor="r-name">{__('Name')}</Label>
                <Input
                    id="r-name"
                    required
                    value={form.data.name}
                    onChange={(x) => form.setData('name', x.target.value)}
                />
                <InputError message={e.name} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="r-trigger">{__('When')}</Label>
                {select(
                    'r-trigger',
                    form.data.trigger,
                    (v) => form.setData('trigger', v),
                    triggers.map((t) => ({ value: t, label: tr(t) })),
                )}
            </div>
            <div className="grid grid-cols-3 gap-2">
                <div className="grid gap-1.5">
                    <Label htmlFor="r-amount">{__('Offset')}</Label>
                    <Input
                        id="r-amount"
                        type="number"
                        min={0}
                        value={form.data.amount}
                        onChange={(x) => form.setData('amount', Number(x.target.value))}
                    />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="r-unit">{__('Unit')}</Label>
                    {select(
                        'r-unit',
                        form.data.unit,
                        (v) => form.setData('unit', v as Unit),
                        (['minutes', 'hours', 'days'] as const).map((u) => ({
                            value: u,
                            label: __(`unit.${u}`),
                        })),
                    )}
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="r-dir">{__('Direction')}</Label>
                    {select(
                        'r-dir',
                        form.data.before ? 'before' : 'after',
                        (v) => form.setData('before', v === 'before'),
                        [
                            { value: 'before', label: __('Before') },
                            { value: 'after', label: __('After') },
                        ],
                    )}
                </div>
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="r-time">{__('Send at a fixed time (optional)')}</Label>
                <Input
                    id="r-time"
                    type="time"
                    className="max-w-40"
                    value={form.data.send_time}
                    onChange={(x) => form.setData('send_time', x.target.value)}
                />
                <InputError message={e.send_time ?? e.offset_minutes} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="r-template">{__('Template')}</Label>
                {select(
                    'r-template',
                    form.data.template_key,
                    (v) =>
                        form.setData((d) => ({
                            ...d,
                            template_key: v,
                            category: templates.find((t) => t.key === v)?.category ?? d.category,
                        })),
                    templates.map((t) => ({ value: t.key, label: t.name })),
                )}
                <InputError message={e.template_key} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="r-cat">{__('Category')}</Label>
                {select(
                    'r-cat',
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
                {rule && (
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
                        title={__('Delete this reminder?')}
                        description={__('Messages already scheduled by it stay scheduled.')}
                        confirmLabel={__('Delete')}
                        onConfirm={(close) =>
                            router.delete(destroy.url({ rule: rule.id }), {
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
