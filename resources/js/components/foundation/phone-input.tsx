import { usePage } from '@inertiajs/react';
import { CircleCheck } from 'lucide-react';
import type { CountryCode } from 'libphonenumber-js';
import { getCountries, getCountryCallingCode } from 'libphonenumber-js';
import { useId, useMemo, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import type { NetworkPrefix } from '@/lib/format/phone';
import { flagEmoji, formatAsYouType, networkFor, toE164 } from '@/lib/format/phone';
import { useTrans } from '@/lib/i18n';
import { describedBy, FieldShell } from './field-shell';

/**
 * Phone input: country select (default from settings), as-you-type formatting, validity tick,
 * network badge from the `network_prefixes` shared data, and paste-normalise to E.164 (spec 23 §1).
 * `onChange` receives the E.164 value (or null while incomplete) and the raw text.
 */
export function PhoneInput({
    value,
    onChange,
    defaultCountry,
    label,
    help,
    error,
    required,
    disabled,
    id: idProp,
}: {
    value: string | null;
    onChange: (e164: string | null, raw: string) => void;
    defaultCountry?: CountryCode;
    label?: string;
    help?: string;
    error?: string;
    required?: boolean;
    disabled?: boolean;
    id?: string;
}) {
    const __ = useTrans();
    const props = usePage().props as {
        network_prefixes?: NetworkPrefix[];
        phone_default_country?: string;
    };
    const generated = useId();
    const id = idProp ?? generated;
    const [country, setCountry] = useState<CountryCode>(
        defaultCountry ?? (props.phone_default_country as CountryCode | undefined) ?? 'KE',
    );
    const [raw, setRaw] = useState(value ?? '');
    const e164 = toE164(raw, country);
    const network = useMemo(
        () => networkFor(e164, props.network_prefixes ?? []),
        [e164, props.network_prefixes],
    );

    const update = (text: string) => {
        const formatted = text.startsWith('+') ? text : formatAsYouType(text, country);
        setRaw(formatted);
        onChange(toE164(formatted, country), formatted);
    };

    return (
        <FieldShell id={id} label={label} help={help} error={error} required={required}>
            <div className="flex">
                <select
                    aria-label={__('Country code')}
                    value={country}
                    disabled={disabled}
                    onChange={(e) => {
                        setCountry(e.target.value as CountryCode);
                        onChange(toE164(raw, e.target.value as CountryCode), raw);
                    }}
                    className="h-9 rounded-s-md border border-e-0 bg-background px-2 text-sm"
                >
                    {getCountries().map((code) => (
                        <option key={code} value={code}>
                            {flagEmoji(code)} +{getCountryCallingCode(code)}
                        </option>
                    ))}
                </select>
                <div className="relative flex-1">
                    <Input
                        id={id}
                        type="tel"
                        autoComplete="tel"
                        value={raw}
                        disabled={disabled}
                        required={required}
                        aria-invalid={error !== undefined || undefined}
                        aria-describedby={describedBy(id, error)}
                        className="rounded-s-none pe-24"
                        onChange={(e) => update(e.target.value)}
                        onPaste={(e) => {
                            e.preventDefault();
                            const pasted = e.clipboardData.getData('text');
                            const normalised = toE164(pasted, country);
                            update(normalised ?? pasted);
                        }}
                    />
                    <span className="absolute end-2 top-1/2 flex -translate-y-1/2 items-center gap-1">
                        {network && (
                            <Badge variant="secondary" className="text-[10px]">
                                {network.network_name}
                            </Badge>
                        )}
                        {e164 && (
                            <CircleCheck
                                className="size-4 text-success"
                                aria-label={__('Valid number')}
                            />
                        )}
                    </span>
                </div>
            </div>
        </FieldShell>
    );
}
