import { X } from 'lucide-react';
import { useId } from 'react';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { describedBy, FieldShell } from './field-shell';

type Common = {
    label?: React.ReactNode;
    help?: string;
    description?: React.ReactNode;
    error?: string;
    required?: boolean;
    showCount?: boolean;
};

/** Input with prefix/suffix slots, clear button, character counter, help and error text (spec 23 §1). */
export function InputField({
    label,
    help,
    description,
    error,
    required,
    prefix,
    suffix,
    clearable,
    onClear,
    showCount,
    id: idProp,
    className,
    value,
    maxLength,
    ...props
}: Common &
    Omit<React.ComponentProps<typeof Input>, 'prefix'> & {
        prefix?: React.ReactNode;
        suffix?: React.ReactNode;
        clearable?: boolean;
        onClear?: () => void;
    }) {
    const __ = useTrans();
    const generated = useId();
    const id = idProp ?? generated;
    const length = typeof value === 'string' ? value.length : 0;

    return (
        <FieldShell
            id={id}
            label={label}
            help={help}
            description={description}
            error={error}
            required={required}
        >
            <div className="relative flex items-center">
                {prefix && (
                    <span className="pointer-events-none absolute start-3 flex items-center text-sm text-muted-foreground">
                        {prefix}
                    </span>
                )}
                <Input
                    id={id}
                    value={value}
                    maxLength={maxLength}
                    required={required}
                    aria-invalid={error !== undefined || undefined}
                    aria-describedby={describedBy(id, error, description)}
                    className={cn(
                        prefix !== undefined && 'ps-9',
                        (suffix !== undefined || clearable) && 'pe-9',
                        className,
                    )}
                    {...props}
                />
                {clearable && length > 0 ? (
                    <button
                        type="button"
                        onClick={onClear}
                        className="absolute end-2 rounded p-1 text-muted-foreground hover:text-foreground"
                        aria-label={__('Clear')}
                    >
                        <X className="size-3.5" />
                    </button>
                ) : (
                    suffix && (
                        <span className="pointer-events-none absolute end-3 flex items-center text-sm text-muted-foreground">
                            {suffix}
                        </span>
                    )
                )}
            </div>
            {showCount && maxLength !== undefined && (
                <span
                    className="justify-self-end text-xs text-muted-foreground tabular-nums"
                    aria-live="polite"
                >
                    {length}/{maxLength}
                </span>
            )}
        </FieldShell>
    );
}

/** Auto-growing textarea with counter (CSS field-sizing). */
export function TextareaField({
    label,
    help,
    description,
    error,
    required,
    showCount,
    id: idProp,
    value,
    maxLength,
    ...props
}: Common & React.ComponentProps<typeof Textarea>) {
    const generated = useId();
    const id = idProp ?? generated;
    const length = typeof value === 'string' ? value.length : 0;

    return (
        <FieldShell
            id={id}
            label={label}
            help={help}
            description={description}
            error={error}
            required={required}
        >
            <Textarea
                id={id}
                value={value}
                maxLength={maxLength}
                required={required}
                aria-invalid={error !== undefined || undefined}
                aria-describedby={describedBy(id, error, description)}
                {...props}
            />
            {showCount && maxLength !== undefined && (
                <span
                    className="justify-self-end text-xs text-muted-foreground tabular-nums"
                    aria-live="polite"
                >
                    {length}/{maxLength}
                </span>
            )}
        </FieldShell>
    );
}
