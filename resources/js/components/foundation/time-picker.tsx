import { usePage } from '@inertiajs/react';
import { useId, useMemo } from 'react';
import { DatePicker } from './date-picker';
import { describedBy, FieldShell } from './field-shell';
import { formatTime, timeOptions, timeToMinutes } from '@/lib/format/dates';
import { useTrans } from '@/lib/i18n';

type TimeProps = {
    value: string | null;
    onChange: (value: string | null) => void;
    /** Step in minutes (from the scheduling.slot_minutes setting at the call site). */
    step?: number;
    hour12?: boolean;
    label?: string;
    help?: string;
    error?: string;
    required?: boolean;
    disabled?: boolean;
    min?: string;
    id?: string;
};

/** Time of day `HH:mm`: typing supported (datalist), 12/24h display, step. */
export function TimePicker({
    value,
    onChange,
    step = 15,
    hour12 = false,
    label,
    help,
    error,
    required,
    disabled,
    min,
    id: idProp,
}: TimeProps) {
    const { locale } = usePage().props;
    const generated = useId();
    const id = idProp ?? generated;
    const options = useMemo(
        () =>
            timeOptions(step).filter(
                (t) => min === undefined || (timeToMinutes(t) ?? 0) > (timeToMinutes(min) ?? -1),
            ),
        [step, min],
    );

    return (
        <FieldShell
            id={id}
            label={label}
            help={help}
            error={error}
            required={required}
            description={value ? formatTime(value, locale, hour12) : undefined}
        >
            <input
                id={id}
                type="time"
                step={step * 60}
                list={`${id}-options`}
                min={min}
                value={value ?? ''}
                disabled={disabled}
                required={required}
                aria-invalid={error !== undefined || undefined}
                aria-describedby={describedBy(id, error, value ? 'formatted' : undefined)}
                onChange={(e) =>
                    onChange(e.target.value === '' ? null : e.target.value.slice(0, 5))
                }
                className="h-9 w-full rounded-md border bg-background px-3 text-sm tabular-nums shadow-xs disabled:opacity-50 aria-invalid:border-destructive"
            />
            <datalist id={`${id}-options`}>
                {options.map((t) => (
                    <option key={t} value={t} />
                ))}
            </datalist>
        </FieldShell>
    );
}

/** Start/end times; end must be after start. */
export function TimeRangePicker({
    value,
    onChange,
    step,
    hour12,
    label,
    disabled,
}: {
    value: { start: string | null; end: string | null };
    onChange: (value: { start: string | null; end: string | null }) => void;
    step?: number;
    hour12?: boolean;
    label?: string;
    disabled?: boolean;
}) {
    const __ = useTrans();
    const invalid =
        value.start !== null &&
        value.end !== null &&
        (timeToMinutes(value.end) ?? 0) <= (timeToMinutes(value.start) ?? 0);

    return (
        <fieldset className="grid gap-1.5">
            {label && <legend className="mb-1 text-sm font-medium">{label}</legend>}
            <div className="grid grid-cols-2 gap-2">
                <TimePicker
                    label={__('From')}
                    value={value.start}
                    step={step}
                    hour12={hour12}
                    disabled={disabled}
                    onChange={(start) => onChange({ ...value, start })}
                />
                <TimePicker
                    label={__('To')}
                    value={value.end}
                    step={step}
                    hour12={hour12}
                    disabled={disabled}
                    min={value.start ?? undefined}
                    error={invalid ? __('The end time must be after the start time.') : undefined}
                    onChange={(end) => onChange({ ...value, end })}
                />
            </div>
        </fieldset>
    );
}

/** Date + time with the workspace timezone shown. Value: local "YYYY-MM-DDTHH:mm" in that timezone. */
export function DateTimePicker({
    value,
    onChange,
    step,
    hour12,
    label,
    error,
    required,
    disabled,
}: {
    value: string | null;
    onChange: (value: string | null) => void;
    step?: number;
    hour12?: boolean;
    label?: string;
    error?: string;
    required?: boolean;
    disabled?: boolean;
}) {
    const __ = useTrans();
    const { tenant } = usePage().props;
    const [date, time] = value ? value.split('T') : [null, null];
    const zone = tenant?.timezone ?? Intl.DateTimeFormat().resolvedOptions().timeZone;
    const update = (d: string | null, t: string | null) =>
        onChange(d && t ? `${d}T${t}` : d ? `${d}T00:00` : null);

    return (
        <fieldset className="grid gap-1.5">
            {label && (
                <legend className="mb-1 text-sm font-medium">
                    {label}{' '}
                    <span className="text-xs font-normal text-muted-foreground">({zone})</span>
                </legend>
            )}
            <div className="grid grid-cols-[1fr_auto] gap-2">
                <DatePicker
                    value={date}
                    required={required}
                    disabled={disabled}
                    error={error}
                    onChange={(d) => update(d, time)}
                />
                <TimePicker
                    value={time}
                    step={step}
                    hour12={hour12}
                    disabled={disabled || !date}
                    onChange={(t) => update(date, t)}
                    label={undefined}
                />
            </div>
            {!label && (
                <span className="text-xs text-muted-foreground">
                    {__('Time zone: :zone', { zone })}
                </span>
            )}
        </fieldset>
    );
}
