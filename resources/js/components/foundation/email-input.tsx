import { useId } from 'react';
import { Input } from '@/components/ui/input';
import { isValidEmail, suggestEmail } from '@/lib/format/email-typo';
import { useTrans } from '@/lib/i18n';
import { describedBy, FieldShell } from './field-shell';

/** Email input with validation and domain typo suggestion ("gmial.com → gmail.com"). */
export function EmailInput({
    value,
    onChange,
    label,
    help,
    error,
    required,
    disabled,
    id: idProp,
}: {
    value: string;
    onChange: (value: string) => void;
    label?: string;
    help?: string;
    error?: string;
    required?: boolean;
    disabled?: boolean;
    id?: string;
}) {
    const __ = useTrans();
    const generated = useId();
    const id = idProp ?? generated;
    const suggestion = suggestEmail(value);
    const invalid = value.trim() !== '' && !isValidEmail(value);

    return (
        <FieldShell
            id={id}
            label={label}
            help={help}
            error={error ?? (invalid ? __('Enter a valid email address.') : undefined)}
            required={required}
        >
            <Input
                id={id}
                type="email"
                autoComplete="email"
                value={value}
                disabled={disabled}
                required={required}
                aria-invalid={error !== undefined || invalid || undefined}
                aria-describedby={describedBy(id, error)}
                onChange={(e) => onChange(e.target.value)}
            />
            {suggestion && (
                <button
                    type="button"
                    className="justify-self-start text-xs text-primary hover:underline"
                    onClick={() => onChange(suggestion)}
                >
                    {__('Did you mean :email?', { email: suggestion })}
                </button>
            )}
        </FieldShell>
    );
}
