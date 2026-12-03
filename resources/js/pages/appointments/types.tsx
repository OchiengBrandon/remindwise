import { Head, useForm } from '@inertiajs/react';
import { Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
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
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/lib/i18n';
import { useTerm } from '@/lib/terms';
import { store, update } from '@/routes/appointment-types';

type Type = {
    id: string;
    key: string;
    name: Record<string, string>;
    duration_minutes: number;
    color: string;
    recall_interval: string | null;
    is_active: boolean;
    sort_order: number;
    prep_instructions: Record<string, string>;
};
const NONE = '__none';

export default function AppointmentTypes({
    types,
    recall_intervals,
    locales,
}: {
    types: Type[];
    recall_intervals: { value: string; label: string }[];
    locales: string[];
}) {
    const __ = useTrans();
    const term = useTerm();
    const [editing, setEditing] = useState<Type | 'new' | null>(null);

    return (
        <>
            <Head title={__(':term types', { term: term('appointment') })} />
            <div className="flex flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title={__(':term types', { term: term('appointment') })}
                    description={__(
                        'Durations, colours, preparation notes used in messages, and the recall interval set when one is completed.',
                    )}
                    actions={
                        <Button size="sm" onClick={() => setEditing('new')}>
                            <Plus className="size-4" />
                            {__('New type')}
                        </Button>
                    }
                />
                {types.length === 0 ? (
                    <EmptyState
                        title={__('No types yet')}
                        action={<Button onClick={() => setEditing('new')}>{__('New type')}</Button>}
                    />
                ) : (
                    <ul className="divide-y rounded-2xl border">
                        {types.map((t) => (
                            <li
                                key={t.id}
                                className="flex flex-wrap items-center gap-3 p-3 text-sm"
                            >
                                <span
                                    className="size-3 rounded-full"
                                    style={{ backgroundColor: t.color }}
                                    aria-hidden
                                />
                                <span className="font-medium">{t.name.en}</span>
                                <span className="text-muted-foreground">
                                    {__(':n min', { n: t.duration_minutes })}
                                </span>
                                {t.recall_interval && (
                                    <Badge variant="outline">
                                        {recall_intervals.find((r) => r.value === t.recall_interval)
                                            ?.label ?? t.recall_interval}
                                    </Badge>
                                )}
                                {!t.is_active && (
                                    <Badge variant="secondary">{__('Inactive')}</Badge>
                                )}
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    className="ms-auto"
                                    onClick={() => setEditing(t)}
                                >
                                    <Pencil className="size-4" />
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
                            {editing === 'new' ? __('New type') : __('Edit type')}
                        </SheetTitle>
                    </SheetHeader>
                    {editing !== null && (
                        <TypeForm
                            key={editing === 'new' ? 'new' : editing.id}
                            type={editing === 'new' ? null : editing}
                            locales={locales}
                            recallIntervals={recall_intervals}
                            onDone={() => setEditing(null)}
                        />
                    )}
                </SheetContent>
            </Sheet>
        </>
    );
}

function TypeForm({
    type,
    locales,
    recallIntervals,
    onDone,
}: {
    type: Type | null;
    locales: string[];
    recallIntervals: { value: string; label: string }[];
    onDone: () => void;
}) {
    const __ = useTrans();
    const form = useForm({
        name: type?.name ?? Object.fromEntries(locales.map((l) => [l, ''])),
        duration_minutes: type?.duration_minutes ?? 30,
        color: type?.color ?? '#0EA5E9',
        prep_instructions:
            type?.prep_instructions ?? Object.fromEntries(locales.map((l) => [l, ''])),
        recall_interval: type?.recall_interval ?? '',
        is_active: type?.is_active ?? true,
        sort_order: type?.sort_order ?? 0,
    });
    const e = form.errors as Record<string, string | undefined>;

    return (
        <form
            className="grid gap-4 px-4 pb-6"
            onSubmit={(ev) => {
                ev.preventDefault();
                form.transform((d) => ({ ...d, recall_interval: d.recall_interval || null }));
                if (type) form.put(update.url({ type: type.id }), { onSuccess: onDone });
                else form.post(store.url(), { onSuccess: onDone });
            }}
        >
            {locales.map((l) => (
                <div key={l} className="grid gap-1.5">
                    <Label htmlFor={`t-name-${l}`}>
                        {__('Name')} ({__(`language.${l}`)})
                    </Label>
                    <Input
                        id={`t-name-${l}`}
                        required={l === 'en'}
                        value={form.data.name[l] ?? ''}
                        onChange={(x) =>
                            form.setData('name', { ...form.data.name, [l]: x.target.value })
                        }
                    />
                    <InputError message={e[`name.${l}`]} />
                </div>
            ))}
            <div className="grid grid-cols-2 gap-3">
                <div className="grid gap-1.5">
                    <Label htmlFor="t-duration">{__('Minutes')}</Label>
                    <Input
                        id="t-duration"
                        type="number"
                        min={5}
                        step={5}
                        value={form.data.duration_minutes}
                        onChange={(x) => form.setData('duration_minutes', Number(x.target.value))}
                    />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="t-color">{__('Colour')}</Label>
                    <input
                        id="t-color"
                        type="color"
                        className="h-9 w-full rounded border"
                        value={form.data.color}
                        onChange={(x) => form.setData('color', x.target.value.toUpperCase())}
                    />
                </div>
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="t-recall">{__('Recall after completion')}</Label>
                <Select
                    value={form.data.recall_interval || NONE}
                    onValueChange={(v) => form.setData('recall_interval', v === NONE ? '' : v)}
                >
                    <SelectTrigger id="t-recall">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value={NONE}>{__('No recall')}</SelectItem>
                        {recallIntervals.map((r) => (
                            <SelectItem key={r.value} value={r.value}>
                                {__(r.label)}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>
            {locales.map((l) => (
                <div key={`p-${l}`} className="grid gap-1.5">
                    <Label htmlFor={`t-prep-${l}`}>
                        {__('Preparation note')} ({__(`language.${l}`)})
                    </Label>
                    <Textarea
                        id={`t-prep-${l}`}
                        rows={2}
                        value={form.data.prep_instructions[l] ?? ''}
                        onChange={(x) =>
                            form.setData('prep_instructions', {
                                ...form.data.prep_instructions,
                                [l]: x.target.value,
                            })
                        }
                    />
                </div>
            ))}
            <label className="flex items-center gap-2 text-sm">
                <Switch
                    checked={form.data.is_active}
                    onCheckedChange={(v) => form.setData('is_active', v)}
                />
                {__('Active')}
            </label>
            <Button type="submit" disabled={form.processing}>
                {__('Save')}
            </Button>
        </form>
    );
}
