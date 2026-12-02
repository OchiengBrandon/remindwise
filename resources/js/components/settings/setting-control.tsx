import { KeyRound } from 'lucide-react';
import { useState } from 'react';
import { TagInput } from '@/components/foundation/multi-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/lib/i18n';

export type SettingRow = {
    key: string;
    group: string;
    section: string | null;
    label: string;
    description: string | null;
    type: string;
    options: {
        choices?: (string | { value: string; label: string })[];
        min?: number;
        max?: number;
        step?: number;
        nullable?: boolean;
    };
    ui_hint: { component?: string; unit?: string; placeholder?: string };
    secret: boolean;
    has_value: boolean;
    value: unknown;
    effective: unknown;
    source: string;
    source_id: string | null;
};

const WEEKDAYS = [1, 2, 3, 4, 5, 6, 7];

export function choicesOf(row: SettingRow): { value: string; label: string }[] {
    return (row.options.choices ?? []).map((c) =>
        typeof c === 'string' ? { value: c, label: c } : c,
    );
}

/** Normalises the stored/effective value into what a control edits. */
export function editableValue(row: SettingRow): unknown {
    return row.has_value ? row.value : row.effective;
}

/** One input per setting type (spec 02 §2 types). `id` labels the control for screen readers. */
export function SettingControl({
    id,
    row,
    value,
    onChange,
    roles,
}: {
    id: string;
    row: SettingRow;
    value: unknown;
    onChange: (v: unknown) => void;
    roles: string[];
}) {
    const __ = useTrans();
    const [replacing, setReplacing] = useState(false);
    const str = value === null || value === undefined ? '' : String(value);

    if (row.secret) {
        return replacing ? (
            <Input
                id={id}
                type="password"
                autoComplete="new-password"
                autoFocus
                onChange={(e) => onChange(e.target.value)}
                placeholder={__('New value')}
            />
        ) : (
            <div className="flex items-center gap-2">
                <span className="font-mono text-sm text-muted-foreground">
                    {row.has_value ? String(row.value) : __('Not set')}
                </span>
                <Button
                    id={id}
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() => setReplacing(true)}
                >
                    <KeyRound className="size-4" />
                    {row.has_value ? __('Replace') : __('Set')}
                </Button>
            </div>
        );
    }

    if (row.ui_hint.component === 'role_multi') {
        const selected = Array.isArray(value) ? (value as string[]) : [];
        return (
            <div id={id} className="grid gap-1.5 sm:grid-cols-2">
                {roles.map((role) => (
                    <label key={role} className="flex items-center gap-2 text-sm">
                        <Checkbox
                            checked={selected.includes(role)}
                            onCheckedChange={(on) =>
                                onChange(
                                    on ? [...selected, role] : selected.filter((r) => r !== role),
                                )
                            }
                        />
                        {role}
                    </label>
                ))}
            </div>
        );
    }

    switch (row.type) {
        case 'bool':
            return <Switch id={id} checked={value === true} onCheckedChange={(v) => onChange(v)} />;
        case 'int':
        case 'decimal':
            return (
                <div className="flex items-center gap-2">
                    <Input
                        id={id}
                        type="number"
                        className="max-w-40"
                        min={row.options.min}
                        max={row.options.max}
                        step={row.options.step ?? (row.type === 'int' ? 1 : 'any')}
                        value={str}
                        onChange={(e) =>
                            onChange(e.target.value === '' ? null : Number(e.target.value))
                        }
                    />
                    {row.ui_hint.unit && (
                        <span className="text-sm text-muted-foreground">{row.ui_hint.unit}</span>
                    )}
                </div>
            );
        case 'enum':
            return (
                <Select value={str} onValueChange={onChange}>
                    <SelectTrigger id={id} className="max-w-xs">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {choicesOf(row).map((c) => (
                            <SelectItem key={c.value} value={c.value}>
                                {c.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            );
        case 'multi_enum': {
            const selected = Array.isArray(value) ? (value as string[]) : [];
            return (
                <div id={id} className="grid gap-1.5 sm:grid-cols-2">
                    {choicesOf(row).map((c) => (
                        <label key={c.value} className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={selected.includes(c.value)}
                                onCheckedChange={(on) =>
                                    onChange(
                                        on
                                            ? [...selected, c.value]
                                            : selected.filter((v) => v !== c.value),
                                    )
                                }
                            />
                            {c.label}
                        </label>
                    ))}
                </div>
            );
        }
        case 'keyword_list':
            return (
                <TagInput
                    value={Array.isArray(value) ? (value as string[]) : []}
                    onChange={(v) => onChange(v.map((k) => k.toUpperCase()))}
                    label={row.label}
                />
            );
        case 'weekdays': {
            const days = Array.isArray(value) ? (value as number[]) : [];
            return (
                <div id={id} className="flex flex-wrap gap-1" role="group">
                    {WEEKDAYS.map((d) => (
                        <Button
                            key={d}
                            type="button"
                            size="sm"
                            variant={days.includes(d) ? 'default' : 'outline'}
                            aria-pressed={days.includes(d)}
                            onClick={() =>
                                onChange(
                                    days.includes(d)
                                        ? days.filter((x) => x !== d)
                                        : [...days, d].sort(),
                                )
                            }
                        >
                            {__(`weekday.${d}`)}
                        </Button>
                    ))}
                </div>
            );
        }
        case 'time':
            return (
                <Input
                    id={id}
                    type="time"
                    className="max-w-40"
                    value={str}
                    onChange={(e) => onChange(e.target.value)}
                />
            );
        case 'time_range': {
            const range = (value ?? { start: '', end: '' }) as { start: string; end: string };
            return (
                <div className="flex items-center gap-2">
                    <Input
                        id={id}
                        type="time"
                        className="max-w-36"
                        value={range.start}
                        onChange={(e) => onChange({ ...range, start: e.target.value })}
                        aria-label={__('From')}
                    />
                    <span className="text-muted-foreground">–</span>
                    <Input
                        type="time"
                        className="max-w-36"
                        value={range.end}
                        onChange={(e) => onChange({ ...range, end: e.target.value })}
                        aria-label={__('To')}
                    />
                </div>
            );
        }
        case 'date':
            return (
                <Input
                    id={id}
                    type="date"
                    className="max-w-48"
                    value={str}
                    onChange={(e) => onChange(e.target.value || null)}
                />
            );
        case 'color':
            return (
                <div className="flex items-center gap-2">
                    <input
                        type="color"
                        aria-label={row.label}
                        className="h-9 w-12 cursor-pointer rounded border"
                        value={str || '#000000'}
                        onChange={(e) => onChange(e.target.value.toUpperCase())}
                    />
                    <Input
                        id={id}
                        className="max-w-32 font-mono"
                        value={str}
                        onChange={(e) => onChange(e.target.value)}
                    />
                </div>
            );
        case 'text':
            return (
                <Textarea
                    id={id}
                    rows={4}
                    value={str}
                    onChange={(e) =>
                        onChange(
                            e.target.value === '' && row.options.nullable ? null : e.target.value,
                        )
                    }
                />
            );
        case 'json':
            return <JsonControl id={id} value={value} onChange={onChange} />;
        default:
            return (
                <Input
                    id={id}
                    type={
                        row.type === 'email'
                            ? 'email'
                            : row.type === 'url'
                              ? 'url'
                              : row.type === 'phone'
                                ? 'tel'
                                : 'text'
                    }
                    className={
                        row.type === 'duration' || row.type === 'cron' || row.type === 'rrule'
                            ? 'max-w-sm font-mono'
                            : 'max-w-lg'
                    }
                    placeholder={
                        row.ui_hint.placeholder ?? (row.type === 'duration' ? 'PT30M' : undefined)
                    }
                    value={str}
                    onChange={(e) =>
                        onChange(
                            e.target.value === '' && row.options.nullable ? null : e.target.value,
                        )
                    }
                />
            );
    }
}

function JsonControl({
    id,
    value,
    onChange,
}: {
    id: string;
    value: unknown;
    onChange: (v: unknown) => void;
}) {
    const __ = useTrans();
    const [text, setText] = useState(() => JSON.stringify(value ?? null, null, 2));
    const [invalid, setInvalid] = useState(false);

    return (
        <div className="grid gap-1">
            <Textarea
                id={id}
                rows={4}
                className="font-mono text-xs"
                value={text}
                aria-invalid={invalid}
                onChange={(e) => {
                    setText(e.target.value);
                    try {
                        onChange(JSON.parse(e.target.value));
                        setInvalid(false);
                    } catch {
                        setInvalid(true);
                    }
                }}
            />
            {invalid && <p className="text-xs text-destructive">{__('Not valid JSON yet.')}</p>}
        </div>
    );
}
