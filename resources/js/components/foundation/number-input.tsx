import { Minus, Plus } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Input } from '@/components/ui/input';
import {
    clamp,
    formatLocaleNumber,
    parseLocaleNumber,
    roundTo,
    stepValue,
} from '@/lib/format/number';
import { useTrans } from '@/lib/i18n';
import { describedBy, FieldShell } from './field-shell';

type Props = {
    value: number | null;
    onChange: (value: number | null) => void;
    min?: number;
    max?: number;
    step?: number;
    decimals?: number;
    unit?: string;
    label?: string;
    help?: string;
    error?: string;
    required?: boolean;
    disabled?: boolean;
    id?: string;
    placeholder?: string;
};

/**
 * Numeric input with step buttons, bounds, decimals, unit suffix, locale formatting on blur and
 * scrub-to-change by dragging the label horizontally (spec 23 §1).
 */
export function NumberInput({
    value,
    onChange,
    min,
    max,
    step = 1,
    decimals,
    unit,
    label,
    help,
    error,
    required,
    disabled,
    id: idProp,
    placeholder,
}: Props) {
    const __ = useTrans();
    const { locale } = usePage().props;
    const generated = useId();
    const id = idProp ?? generated;
    const [text, setText] = useState(
        value === null ? '' : formatLocaleNumber(value, locale, decimals),
    );
    const scrub = useRef<{ x: number; start: number } | null>(null);

    useEffect(() => {
        setText(value === null ? '' : formatLocaleNumber(value, locale, decimals));
    }, [value, locale, decimals]);

    const commit = (next: number | null) => {
        onChange(
            next === null
                ? null
                : clamp(decimals === undefined ? next : roundTo(next, decimals), min, max),
        );
    };

    const onPointerDown = (event: React.PointerEvent) => {
        if (disabled) return;
        scrub.current = { x: event.clientX, start: value ?? min ?? 0 };
        (event.target as HTMLElement).setPointerCapture(event.pointerId);
    };
    const onPointerMove = (event: React.PointerEvent) => {
        if (!scrub.current) return;
        const steps = Math.round((event.clientX - scrub.current.x) / 6);
        commit(scrub.current.start + steps * step);
    };

    return (
        <FieldShell
            id={id}
            label={
                label && (
                    <span
                        className="cursor-ew-resize select-none"
                        onPointerDown={onPointerDown}
                        onPointerMove={onPointerMove}
                        onPointerUp={() => (scrub.current = null)}
                    >
                        {label}
                    </span>
                )
            }
            help={help}
            error={error}
            required={required}
        >
            <div className="flex items-stretch">
                <button
                    type="button"
                    disabled={disabled || (min !== undefined && (value ?? min) <= min)}
                    onClick={() => onChange(stepValue(value, step, -1, { min, max, decimals }))}
                    className="rounded-s-md border border-e-0 px-2 hover:bg-accent disabled:opacity-50"
                    aria-label={__('Decrease')}
                >
                    <Minus className="size-3.5" />
                </button>
                <div className="relative flex-1">
                    <Input
                        id={id}
                        inputMode="decimal"
                        value={text}
                        disabled={disabled}
                        placeholder={placeholder}
                        required={required}
                        aria-invalid={error !== undefined || undefined}
                        aria-describedby={describedBy(id, error)}
                        role="spinbutton"
                        aria-valuemin={min}
                        aria-valuemax={max}
                        aria-valuenow={value ?? undefined}
                        className="rounded-none text-end tabular-nums"
                        onChange={(e) => setText(e.target.value)}
                        onBlur={() => commit(parseLocaleNumber(text, locale))}
                        onKeyDown={(e) => {
                            if (e.key === 'ArrowUp' || e.key === 'ArrowDown') {
                                e.preventDefault();
                                onChange(
                                    stepValue(
                                        parseLocaleNumber(text, locale) ?? value,
                                        step,
                                        e.key === 'ArrowUp' ? 1 : -1,
                                        { min, max, decimals },
                                    ),
                                );
                            }
                            if (e.key === 'Enter') commit(parseLocaleNumber(text, locale));
                        }}
                    />
                    {unit && (
                        <span className="pointer-events-none absolute end-2 top-1/2 -translate-y-1/2 text-xs text-muted-foreground">
                            {unit}
                        </span>
                    )}
                </div>
                <button
                    type="button"
                    disabled={disabled || (max !== undefined && (value ?? 0) >= max)}
                    onClick={() => onChange(stepValue(value, step, 1, { min, max, decimals }))}
                    className="rounded-e-md border border-s-0 px-2 hover:bg-accent disabled:opacity-50"
                    aria-label={__('Increase')}
                >
                    <Plus className="size-3.5" />
                </button>
            </div>
        </FieldShell>
    );
}
