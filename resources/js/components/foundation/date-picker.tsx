import { usePage } from '@inertiajs/react';
import { CalendarIcon, X } from 'lucide-react';
import { useId, useState } from 'react';
import { DayPicker } from 'react-day-picker';
import type { DateRange as DayRange } from 'react-day-picker';
import 'react-day-picker/style.css';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import type { RangePreset } from '@/lib/format/dates';
import { fromIsoDate, parseRelativeDate, presetRange, toIsoDate } from '@/lib/format/dates';
import { useTrans } from '@/lib/i18n';
import { describedBy, FieldShell } from './field-shell';

type SharedProps = {
    label?: string;
    help?: string;
    error?: string;
    required?: boolean;
    disabled?: boolean;
    min?: string;
    max?: string;
    /** ISO dates to disable (e.g. public holidays from shared props). */
    disabledDates?: string[];
    id?: string;
};

function useFormatter() {
    const { locale, tenant } = usePage().props;
    return new Intl.DateTimeFormat(locale, {
        dateStyle: 'medium',
        timeZone: tenant?.timezone ?? undefined,
    });
}

function disabledMatcher(min?: string, max?: string, dates: string[] = []) {
    const set = new Set(dates);
    const minDate = fromIsoDate(min ?? null);
    const maxDate = fromIsoDate(max ?? null);
    return (day: Date) =>
        set.has(toIsoDate(day)) ||
        (minDate !== null && day < minDate) ||
        (maxDate !== null && day > maxDate);
}

/**
 * Date picker (value `YYYY-MM-DD`): calendar, typed relative input ("+2d", "next mon", "tomorrow"),
 * min/max and disabled holidays (spec 23 §1).
 */
export function DatePicker({
    value,
    onChange,
    label,
    help,
    error,
    required,
    disabled,
    min,
    max,
    disabledDates,
    id: idProp,
}: SharedProps & { value: string | null; onChange: (value: string | null) => void }) {
    const __ = useTrans();
    const generated = useId();
    const id = idProp ?? generated;
    const [open, setOpen] = useState(false);
    const [typed, setTyped] = useState('');
    const format = useFormatter();
    const selected = fromIsoDate(value);
    const isDisabled = disabledMatcher(min, max, disabledDates);

    const commitTyped = () => {
        const parsed = parseRelativeDate(typed) ?? fromIsoDate(typed);
        if (parsed && !isDisabled(parsed)) {
            onChange(toIsoDate(parsed));
            setTyped('');
            setOpen(false);
        }
    };

    return (
        <FieldShell id={id} label={label} help={help} error={error} required={required}>
            <Popover open={open} onOpenChange={setOpen}>
                <div className="relative">
                    <PopoverTrigger asChild>
                        <button
                            id={id}
                            type="button"
                            disabled={disabled}
                            aria-invalid={error !== undefined || undefined}
                            aria-describedby={describedBy(id, error)}
                            className="flex h-9 w-full items-center gap-2 rounded-md border bg-background px-3 text-start text-sm shadow-xs disabled:opacity-50 aria-invalid:border-destructive"
                        >
                            <CalendarIcon className="size-4 text-muted-foreground" aria-hidden />
                            {selected ? (
                                format.format(selected)
                            ) : (
                                <span className="text-muted-foreground">{__('Pick a date')}</span>
                            )}
                        </button>
                    </PopoverTrigger>
                    {selected && !required && !disabled && (
                        <button
                            type="button"
                            className="absolute end-2 top-1/2 -translate-y-1/2 rounded p-0.5 text-muted-foreground hover:text-foreground"
                            aria-label={__('Clear')}
                            onClick={() => onChange(null)}
                        >
                            <X className="size-3.5" />
                        </button>
                    )}
                </div>
                <PopoverContent className="w-auto p-3" align="start">
                    <Input
                        value={typed}
                        onChange={(e) => setTyped(e.target.value)}
                        onKeyDown={(e) => e.key === 'Enter' && (e.preventDefault(), commitTyped())}
                        placeholder={__('Type a date, +2d or next mon')}
                        aria-label={__('Type a date')}
                        className="mb-2 h-8"
                    />
                    <DayPicker
                        mode="single"
                        selected={selected ?? undefined}
                        defaultMonth={selected ?? undefined}
                        disabled={isDisabled}
                        onSelect={(day) => {
                            onChange(day ? toIsoDate(day) : null);
                            setOpen(false);
                        }}
                    />
                </PopoverContent>
            </Popover>
        </FieldShell>
    );
}

const PRESETS: RangePreset[] = [
    'today',
    'next_7_days',
    'last_7_days',
    'this_month',
    'next_30_days',
];

/** Range picker with presets (Today, Next 7 days, This month…). Value: { from, to } ISO dates. */
export function DateRangePicker({
    value,
    onChange,
    label,
    help,
    error,
    required,
    disabled,
    min,
    max,
    disabledDates,
    id: idProp,
}: SharedProps & {
    value: { from: string | null; to: string | null };
    onChange: (value: { from: string | null; to: string | null }) => void;
}) {
    const __ = useTrans();
    const generated = useId();
    const id = idProp ?? generated;
    const [open, setOpen] = useState(false);
    const format = useFormatter();
    const from = fromIsoDate(value.from);
    const to = fromIsoDate(value.to);
    const range: DayRange | undefined = from ? { from, to: to ?? undefined } : undefined;

    return (
        <FieldShell id={id} label={label} help={help} error={error} required={required}>
            <Popover open={open} onOpenChange={setOpen}>
                <PopoverTrigger asChild>
                    <button
                        id={id}
                        type="button"
                        disabled={disabled}
                        aria-describedby={describedBy(id, error)}
                        className="flex h-9 w-full items-center gap-2 rounded-md border bg-background px-3 text-start text-sm shadow-xs disabled:opacity-50"
                    >
                        <CalendarIcon className="size-4 text-muted-foreground" aria-hidden />
                        {from ? (
                            `${format.format(from)} – ${to ? format.format(to) : '…'}`
                        ) : (
                            <span className="text-muted-foreground">{__('Pick a date range')}</span>
                        )}
                    </button>
                </PopoverTrigger>
                <PopoverContent
                    className="flex w-auto flex-col gap-3 p-3 sm:flex-row"
                    align="start"
                >
                    <div className="flex flex-row flex-wrap gap-1 sm:flex-col">
                        {PRESETS.map((preset) => (
                            <Button
                                key={preset}
                                type="button"
                                variant="ghost"
                                size="sm"
                                className="justify-start"
                                onClick={() => {
                                    const r = presetRange(preset);
                                    onChange({ from: toIsoDate(r.from), to: toIsoDate(r.to) });
                                    setOpen(false);
                                }}
                            >
                                {__(`preset.${preset}`)}
                            </Button>
                        ))}
                    </div>
                    <DayPicker
                        mode="range"
                        numberOfMonths={2}
                        selected={range}
                        defaultMonth={from ?? undefined}
                        disabled={disabledMatcher(min, max, disabledDates)}
                        onSelect={(next) =>
                            onChange({
                                from: next?.from ? toIsoDate(next.from) : null,
                                to: next?.to ? toIsoDate(next.to) : null,
                            })
                        }
                    />
                </PopoverContent>
            </Popover>
        </FieldShell>
    );
}
