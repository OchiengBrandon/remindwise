import { useForm } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/lib/i18n';
import { useTerm } from '@/lib/terms';
import { store, update } from '@/routes/people';

export type Option = { value: string; label: string };
export type PersonFormOptions = {
    genders: Option[];
    sources: Option[];
    insurance_schemes: Option[];
    languages: (string | null)[];
};
export type PersonData = {
    id?: string;
    title?: string | null;
    first_name?: string;
    middle_name?: string | null;
    last_name?: string | null;
    gender?: string | null;
    date_of_birth?: string | null;
    phone_primary?: string | null;
    email?: string | null;
    national_id?: string | null;
    preferred_language?: string | null;
    town?: string | null;
    address_line?: string | null;
    source?: string | null;
    notes?: string | null;
    attributes?: Record<string, string | null>;
};

const NONE = '__none';

function Field({
    id,
    label,
    error,
    children,
}: {
    id: string;
    label: string;
    error?: string;
    children: React.ReactNode;
}) {
    return (
        <div className="grid gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            {children}
            <InputError message={error} />
        </div>
    );
}

/** Create / edit a person. Lists (genders, sources, insurance) come from settings. */
export function PersonForm({
    person,
    options,
    onDone,
    defaultPhone,
}: {
    person?: PersonData;
    /** Prefill for a new person, e.g. an unknown number from the inbox. */
    defaultPhone?: string;
    options: PersonFormOptions;
    onDone?: () => void;
}) {
    const __ = useTrans();
    const term = useTerm();
    const form = useForm({
        first_name: person?.first_name ?? '',
        middle_name: person?.middle_name ?? '',
        last_name: person?.last_name ?? '',
        gender: person?.gender ?? '',
        date_of_birth: person?.date_of_birth ?? '',
        phone_primary: person?.phone_primary ?? defaultPhone ?? '',
        email: person?.email ?? '',
        national_id: person?.national_id ?? '',
        preferred_language: person?.preferred_language ?? options.languages[0] ?? '',
        town: person?.town ?? '',
        source: person?.source ?? '',
        notes: person?.notes ?? '',
        attributes: {
            insurance_scheme: person?.attributes?.insurance_scheme ?? '',
            insurance_member_no: person?.attributes?.insurance_member_no ?? '',
            occupation: person?.attributes?.occupation ?? '',
        },
    });
    const e = form.errors as Record<string, string | undefined>;
    const select = (key: 'gender' | 'source' | 'preferred_language', items: Option[]) => (
        <Select
            value={form.data[key] || NONE}
            onValueChange={(v) => form.setData(key, v === NONE ? '' : v)}
        >
            <SelectTrigger id={`p-${key}`}>
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value={NONE}>{__('Not set')}</SelectItem>
                {items.map((o) => (
                    <SelectItem key={o.value} value={o.value}>
                        {__(o.label)}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );

    return (
        <form
            className="grid gap-4"
            onSubmit={(ev) => {
                ev.preventDefault();
                form.transform(
                    (d) =>
                        Object.fromEntries(
                            Object.entries(d).map(([k, v]) => [k, v === '' ? null : v]),
                        ) as typeof d,
                );
                if (person?.id)
                    form.put(update.url({ person: person.id }), {
                        preserveScroll: true,
                        onSuccess: onDone,
                    });
                else form.post(store.url(), { onSuccess: onDone });
            }}
        >
            <div className="grid gap-3 sm:grid-cols-3">
                <Field id="p-first" label={__('First name')} error={e.first_name}>
                    <Input
                        id="p-first"
                        required
                        value={form.data.first_name}
                        onChange={(x) => form.setData('first_name', x.target.value)}
                    />
                </Field>
                <Field id="p-middle" label={__('Middle name')} error={e.middle_name}>
                    <Input
                        id="p-middle"
                        value={form.data.middle_name}
                        onChange={(x) => form.setData('middle_name', x.target.value)}
                    />
                </Field>
                <Field id="p-last" label={__('Last name')} error={e.last_name}>
                    <Input
                        id="p-last"
                        value={form.data.last_name}
                        onChange={(x) => form.setData('last_name', x.target.value)}
                    />
                </Field>
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field id="p-phone" label={__('Phone')} error={e.phone_primary}>
                    <Input
                        id="p-phone"
                        type="tel"
                        inputMode="tel"
                        placeholder="0712 345 678"
                        value={form.data.phone_primary}
                        onChange={(x) => form.setData('phone_primary', x.target.value)}
                    />
                </Field>
                <Field id="p-email" label={__('Email')} error={e.email}>
                    <Input
                        id="p-email"
                        type="email"
                        value={form.data.email}
                        onChange={(x) => form.setData('email', x.target.value)}
                    />
                </Field>
                <Field id="p-gender" label={__('Gender')} error={e.gender}>
                    {select('gender', options.genders)}
                </Field>
                <Field id="p-dob" label={__('Date of birth')} error={e.date_of_birth}>
                    <Input
                        id="p-dob"
                        type="date"
                        value={form.data.date_of_birth}
                        onChange={(x) => form.setData('date_of_birth', x.target.value)}
                    />
                </Field>
                <Field
                    id="p-preferred_language"
                    label={__('Message language')}
                    error={e.preferred_language}
                >
                    {select(
                        'preferred_language',
                        options.languages
                            .filter((l): l is string => !!l)
                            .map((l) => ({ value: l, label: __(`language.${l}`) })),
                    )}
                </Field>
                <Field id="p-national" label={__('ID number')} error={e.national_id}>
                    <Input
                        id="p-national"
                        value={form.data.national_id}
                        onChange={(x) => form.setData('national_id', x.target.value)}
                    />
                </Field>
                <Field id="p-town" label={__('Town')} error={e.town}>
                    <Input
                        id="p-town"
                        value={form.data.town}
                        onChange={(x) => form.setData('town', x.target.value)}
                    />
                </Field>
                <Field id="p-source" label={__('Source')} error={e.source}>
                    {select('source', options.sources)}
                </Field>
                {options.insurance_schemes.length > 0 && (
                    <Field
                        id="p-ins"
                        label={__('Insurance scheme')}
                        error={e['attributes.insurance_scheme']}
                    >
                        <Select
                            value={form.data.attributes.insurance_scheme || NONE}
                            onValueChange={(v) =>
                                form.setData('attributes', {
                                    ...form.data.attributes,
                                    insurance_scheme: v === NONE ? '' : v,
                                })
                            }
                        >
                            <SelectTrigger id="p-ins">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={NONE}>{__('Not set')}</SelectItem>
                                {options.insurance_schemes.map((o) => (
                                    <SelectItem key={o.value} value={o.value}>
                                        {__(o.label)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </Field>
                )}
                {options.insurance_schemes.length > 0 && (
                    <Field
                        id="p-member"
                        label={__('Member number')}
                        error={e['attributes.insurance_member_no']}
                    >
                        <Input
                            id="p-member"
                            value={form.data.attributes.insurance_member_no}
                            onChange={(x) =>
                                form.setData('attributes', {
                                    ...form.data.attributes,
                                    insurance_member_no: x.target.value,
                                })
                            }
                        />
                    </Field>
                )}
            </div>
            <Field id="p-notes" label={__('Notes')} error={e.notes}>
                <Textarea
                    id="p-notes"
                    rows={3}
                    value={form.data.notes}
                    onChange={(x) => form.setData('notes', x.target.value)}
                />
            </Field>
            <div className="flex justify-end gap-2">
                {onDone && (
                    <Button type="button" variant="ghost" onClick={onDone}>
                        {__('Cancel')}
                    </Button>
                )}
                <Button type="submit" disabled={form.processing}>
                    {person?.id ? __('Save') : __('Add :term', { term: term('person') })}
                </Button>
            </div>
        </form>
    );
}
