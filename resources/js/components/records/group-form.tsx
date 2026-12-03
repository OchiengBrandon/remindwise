import { useForm } from '@inertiajs/react';
import { ColorPicker } from '@/components/foundation/color-picker';
import InputError from '@/components/input-error';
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
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useAudienceLabel } from '@/lib/audience';
import { useTrans } from '@/lib/i18n';
import { useTerm } from '@/lib/terms';
import { store, update } from '@/routes/groups';

export type GroupRow = {
    id: string;
    name: string;
    description: string | null;
    type: 'static' | 'dynamic';
    rule: string | null;
    color: string | null;
    is_archived: boolean;
    members: number;
};

/** Create / edit a group. The type is chosen once; dynamic groups pick a named rule. */
export function GroupForm({
    group,
    rules,
    palette,
    onDone,
}: {
    group: GroupRow | null;
    rules: string[];
    palette: string[];
    onDone: () => void;
}) {
    const __ = useTrans();
    const term = useTerm();
    const form = useForm({
        name: group?.name ?? '',
        description: group?.description ?? '',
        type: group?.type ?? 'static',
        rule: group?.rule ?? rules[0] ?? '',
        color: (group?.color ?? palette[0] ?? null) as string | null,
    });
    const people = term('person', true).toLowerCase();
    const audienceLabel = useAudienceLabel();

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({
            name: d.name,
            description: d.description || null,
            color: d.color,
            ...(group ? {} : { type: d.type }),
            ...(d.type === 'dynamic' ? { rule: d.rule } : {}),
        }));
        const options = { preserveScroll: true, onSuccess: onDone };
        if (group) {
            form.put(update.url({ group: group.id }), options);
        } else {
            form.post(store.url(), options);
        }
    };

    return (
        <form onSubmit={submit} className="grid gap-5 p-4">
            <div className="grid gap-2">
                <Label htmlFor="g-name">{__('Name')}</Label>
                <Input
                    id="g-name"
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    maxLength={120}
                    required
                    autoFocus
                />
                <InputError message={form.errors.name} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="g-description">{__('Description')}</Label>
                <Textarea
                    id="g-description"
                    value={form.data.description}
                    onChange={(e) => form.setData('description', e.target.value)}
                    maxLength={500}
                    rows={2}
                />
                <InputError message={form.errors.description} />
            </div>
            {!group && (
                <fieldset className="grid gap-2">
                    <legend className="mb-2 text-sm font-medium">{__('Type')}</legend>
                    <div className="grid gap-2 sm:grid-cols-2">
                        {(['static', 'dynamic'] as const).map((t) => (
                            <label
                                key={t}
                                className="flex cursor-pointer flex-col gap-1 rounded-2xl border p-3 text-sm has-checked:border-primary has-checked:bg-primary/5"
                            >
                                <span className="flex items-center gap-2 font-medium">
                                    <input
                                        type="radio"
                                        name="type"
                                        value={t}
                                        checked={form.data.type === t}
                                        onChange={() => form.setData('type', t)}
                                        className="accent-primary"
                                    />
                                    {t === 'static' ? __('Fixed list') : __('Smart group')}
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    {t === 'static'
                                        ? __('You add and remove :people yourself.', { people })
                                        : __('Follows a rule and updates by itself.')}
                                </span>
                            </label>
                        ))}
                    </div>
                    <InputError message={form.errors.type} />
                </fieldset>
            )}
            {form.data.type === 'dynamic' && (
                <div className="grid gap-2">
                    <Label htmlFor="g-rule">{__('Rule')}</Label>
                    <Select value={form.data.rule} onValueChange={(v) => form.setData('rule', v)}>
                        <SelectTrigger id="g-rule">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {rules.map((r) => (
                                <SelectItem key={r} value={r}>
                                    {audienceLabel(r)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={form.errors.rule} />
                </div>
            )}
            <ColorPicker
                label={__('Colour')}
                value={form.data.color}
                onChange={(c) => form.setData('color', c)}
                palette={palette}
                error={form.errors.color}
            />
            <div className="flex justify-end gap-2">
                <Button type="button" variant="ghost" onClick={onDone}>
                    {__('Cancel')}
                </Button>
                <Button type="submit" disabled={form.processing}>
                    {form.processing && <Spinner />}
                    {group ? __('Save') : __('Create group')}
                </Button>
            </div>
        </form>
    );
}
