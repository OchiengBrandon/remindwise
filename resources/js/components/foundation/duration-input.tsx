import { usePage } from '@inertiajs/react';
import { useId, useMemo } from 'react';
import { Input } from '@/components/ui/input';
import type { DurationParts } from '@/lib/format/duration';
import {
    DURATION_UNITS,
    humanizeDuration,
    parseIsoDuration,
    toIsoDuration,
} from '@/lib/format/duration';
import { useTrans } from '@/lib/i18n';
import { FieldShell } from './field-shell';

/** "2 days 3 hours" ⇄ ISO 8601 (P2DT3H) with a humanised preview (spec 23 §1). */
export function DurationInput({
    value,
    onChange,
    units = DURATION_UNITS,
    label,
    help,
    error,
    required,
    disabled,
}: {
    value: string | null;
    onChange: (iso: string | null) => void;
    units?: readonly (typeof DURATION_UNITS)[number][];
    label?: string;
    help?: string;
    error?: string;
    required?: boolean;
    disabled?: boolean;
}) {
    const __ = useTrans();
    const { locale } = usePage().props;
    const id = useId();
    const parts: DurationParts = useMemo(
        () => parseIsoDuration(value) ?? { days: 0, hours: 0, minutes: 0 },
        [value],
    );

    const set = (unit: keyof DurationParts, raw: string) => {
        const n = raw === '' ? 0 : Math.max(0, Math.floor(Number(raw)));
        if (Number.isNaN(n)) return;
        onChange(toIsoDuration({ ...parts, [unit]: n }));
    };

    return (
        <FieldShell
            id={`${id}-${units[0]}`}
            label={label}
            help={help}
            error={error}
            required={required}
            description={value ? humanizeDuration(parts, locale) : undefined}
        >
            <div className="flex flex-wrap gap-2">
                {units.map((unit) => (
                    <label key={unit} className="flex items-center gap-1.5 text-sm">
                        <Input
                            id={`${id}-${unit}`}
                            type="number"
                            min={0}
                            inputMode="numeric"
                            value={parts[unit] || ''}
                            placeholder="0"
                            disabled={disabled}
                            className="w-20 text-end tabular-nums"
                            onChange={(e) => set(unit, e.target.value)}
                            aria-label={__(`unit.${unit}`)}
                        />
                        <span className="text-muted-foreground">{__(`unit.${unit}`)}</span>
                    </label>
                ))}
            </div>
        </FieldShell>
    );
}
