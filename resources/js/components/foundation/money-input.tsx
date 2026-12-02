import { usePage } from '@inertiajs/react';
import { useEffect, useId, useState } from 'react';
import { Input } from '@/components/ui/input';
import { minorDigits } from '@/lib/money';
import { formatLocaleNumber, parseLocaleNumber } from '@/lib/format/number';
import { describedBy, FieldShell } from './field-shell';

/** Money in integer minor units; shows major units with thousand separators (spec 23 §1). */
export function MoneyInput({
    value,
    onChange,
    currency,
    label,
    help,
    error,
    required,
    disabled,
    min = 0,
    id: idProp,
}: {
    value: number | null;
    onChange: (minor: number | null) => void;
    currency: string;
    label?: string;
    help?: string;
    error?: string;
    required?: boolean;
    disabled?: boolean;
    min?: number;
    id?: string;
}) {
    const { locale } = usePage().props;
    const generated = useId();
    const id = idProp ?? generated;
    const digits = minorDigits(currency);
    const toText = (minor: number | null) =>
        minor === null ? '' : formatLocaleNumber(minor / 10 ** digits, locale, digits);
    const [text, setText] = useState(toText(value));

    useEffect(() => setText(toText(value)), [value]); // eslint-disable-line react-hooks/exhaustive-deps -- toText depends only on stable locale/currency

    const commit = () => {
        const major = parseLocaleNumber(text, locale);
        const minor = major === null ? null : Math.max(min, Math.round(major * 10 ** digits));
        onChange(minor);
        setText(toText(minor));
    };

    return (
        <FieldShell id={id} label={label} help={help} error={error} required={required}>
            <div className="relative">
                <span className="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 text-xs font-medium text-muted-foreground">
                    {currency}
                </span>
                <Input
                    id={id}
                    inputMode="decimal"
                    value={text}
                    disabled={disabled}
                    required={required}
                    aria-invalid={error !== undefined || undefined}
                    aria-describedby={describedBy(id, error)}
                    className="ps-12 text-end tabular-nums"
                    onChange={(e) => setText(e.target.value)}
                    onBlur={commit}
                    onKeyDown={(e) => e.key === 'Enter' && commit()}
                />
            </div>
        </FieldShell>
    );
}
