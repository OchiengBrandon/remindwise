import { useId } from 'react';
import { Checkbox } from '@/components/ui/checkbox';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Switch } from '@/components/ui/switch';
import { cn } from '@/lib/utils';
import type { Option } from './combobox';

/** Labelled checkbox with description; supports the indeterminate state. */
export function CheckboxField({
    checked,
    onChange,
    label,
    description,
    disabled,
}: {
    checked: boolean | 'indeterminate';
    onChange: (checked: boolean) => void;
    label: React.ReactNode;
    description?: React.ReactNode;
    disabled?: boolean;
}) {
    const id = useId();
    return (
        <div className="flex items-start gap-2">
            <Checkbox
                id={id}
                checked={checked}
                disabled={disabled}
                onCheckedChange={(v) => onChange(v === true)}
                className="mt-0.5"
            />
            <label htmlFor={id} className="grid gap-0.5 text-sm">
                <span>{label}</span>
                {description && (
                    <span className="text-xs text-muted-foreground">{description}</span>
                )}
            </label>
        </div>
    );
}

export function SwitchField({
    checked,
    onChange,
    label,
    description,
    disabled,
}: {
    checked: boolean;
    onChange: (checked: boolean) => void;
    label: React.ReactNode;
    description?: React.ReactNode;
    disabled?: boolean;
}) {
    const id = useId();
    return (
        <div className="flex items-start justify-between gap-4">
            <label htmlFor={id} className="grid gap-0.5 text-sm">
                <span>{label}</span>
                {description && (
                    <span className="text-xs text-muted-foreground">{description}</span>
                )}
            </label>
            <Switch id={id} checked={checked} disabled={disabled} onCheckedChange={onChange} />
        </div>
    );
}

export function RadioGroupField({
    value,
    onChange,
    options,
    label,
    disabled,
}: {
    value: string | null;
    onChange: (value: string) => void;
    options: Option[];
    label?: string;
    disabled?: boolean;
}) {
    const base = useId();
    return (
        <fieldset className="grid gap-2">
            {label && <legend className="mb-1 text-sm font-medium">{label}</legend>}
            <RadioGroup value={value ?? undefined} onValueChange={onChange} disabled={disabled}>
                {options.map((o) => (
                    <div key={o.value} className="flex items-start gap-2">
                        <RadioGroupItem
                            id={`${base}-${o.value}`}
                            value={o.value}
                            disabled={o.disabled}
                            className="mt-0.5"
                        />
                        <label htmlFor={`${base}-${o.value}`} className="grid gap-0.5 text-sm">
                            <span>{o.label}</span>
                            {o.description && (
                                <span className="text-xs text-muted-foreground">
                                    {o.description}
                                </span>
                            )}
                        </label>
                    </div>
                ))}
            </RadioGroup>
        </fieldset>
    );
}

/** Compact one-of-N toggle (radio semantics, arrow-key navigation). */
export function SegmentedControl({
    value,
    onChange,
    options,
    label,
    size = 'md',
}: {
    value: string;
    onChange: (value: string) => void;
    options: Option[];
    label: string;
    size?: 'sm' | 'md';
}) {
    const move = (index: number, delta: number) => {
        const enabled = options.filter((o) => !o.disabled);
        const current = enabled.findIndex((o) => o.value === options[index].value);
        const next = enabled[(current + delta + enabled.length) % enabled.length];
        if (next) onChange(next.value);
    };

    return (
        <div
            role="radiogroup"
            aria-label={label}
            className="inline-flex rounded-md border bg-muted/40 p-0.5"
        >
            {options.map((o, index) => (
                <button
                    key={o.value}
                    type="button"
                    role="radio"
                    aria-checked={value === o.value}
                    tabIndex={value === o.value ? 0 : -1}
                    disabled={o.disabled}
                    onClick={() => onChange(o.value)}
                    onKeyDown={(e) => {
                        if (e.key === 'ArrowRight' || e.key === 'ArrowDown') {
                            e.preventDefault();
                            move(index, 1);
                        }
                        if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
                            e.preventDefault();
                            move(index, -1);
                        }
                    }}
                    className={cn(
                        'inline-flex items-center gap-1.5 rounded px-3 font-medium transition-colors disabled:opacity-50',
                        size === 'sm' ? 'h-7 text-xs' : 'h-8 text-sm',
                        value === o.value
                            ? 'bg-background shadow-sm'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    {o.icon}
                    {o.label}
                </button>
            ))}
        </div>
    );
}
