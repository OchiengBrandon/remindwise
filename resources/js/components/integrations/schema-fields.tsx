import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/lib/i18n';

export type SchemaField = {
    key: string;
    label: string;
    type: 'text' | 'secret' | 'url' | 'number' | 'select' | 'bool' | 'textarea';
    required?: boolean;
    options?: { value: string; label: string }[];
    help?: string;
    default?: FieldValue;
};

export type FieldValue = string | number | boolean | null;
export type FieldValues = Record<string, FieldValue>;

/** Renders a connector's field list (config, credentials or action input) as form controls. */
export function SchemaFields({
    fields,
    values,
    onChange,
    errors,
    prefix,
    storedSecrets = [],
}: {
    fields: SchemaField[];
    values: FieldValues;
    onChange: (key: string, value: FieldValue) => void;
    errors: Record<string, string | undefined>;
    prefix: string;
    storedSecrets?: string[];
}) {
    const __ = useTrans();

    return (
        <div className="grid gap-4">
            {fields.map((field) => {
                const id = `${prefix}-${field.key}`;
                const value = values[field.key];
                const error = errors[`${prefix}.${field.key}`];
                const stored = storedSecrets.includes(field.key);
                const label = (
                    <Label htmlFor={id}>
                        {__(field.label)}
                        {field.required && !stored && <span className="text-destructive"> *</span>}
                    </Label>
                );
                const help = field.help && (
                    <p className="text-xs text-muted-foreground">{__(field.help)}</p>
                );

                if (field.type === 'bool') {
                    return (
                        <div key={field.key} className="flex items-start justify-between gap-4">
                            <div className="grid gap-1">
                                {label}
                                {help}
                            </div>
                            <Switch
                                id={id}
                                checked={Boolean(value)}
                                onCheckedChange={(checked) => onChange(field.key, checked)}
                            />
                        </div>
                    );
                }

                return (
                    <div key={field.key} className="grid gap-2">
                        {label}
                        {field.type === 'select' ? (
                            <Select
                                value={typeof value === 'string' ? value : undefined}
                                onValueChange={(v) => onChange(field.key, v)}
                            >
                                <SelectTrigger id={id}>
                                    <SelectValue placeholder={__('Choose…')} />
                                </SelectTrigger>
                                <SelectContent>
                                    {(field.options ?? []).map((o) => (
                                        <SelectItem key={o.value} value={o.value}>
                                            {__(o.label)}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        ) : field.type === 'textarea' ? (
                            <Textarea
                                id={id}
                                rows={4}
                                value={typeof value === 'string' ? value : ''}
                                onChange={(e) => onChange(field.key, e.target.value)}
                                className="font-mono text-xs"
                            />
                        ) : (
                            <Input
                                id={id}
                                type={
                                    field.type === 'secret'
                                        ? 'password'
                                        : field.type === 'number'
                                          ? 'number'
                                          : field.type === 'url'
                                            ? 'url'
                                            : 'text'
                                }
                                autoComplete={field.type === 'secret' ? 'new-password' : 'off'}
                                placeholder={
                                    stored ? __('Saved. Leave blank to keep it.') : undefined
                                }
                                value={
                                    typeof value === 'string' || typeof value === 'number'
                                        ? String(value)
                                        : ''
                                }
                                onChange={(e) => onChange(field.key, e.target.value)}
                            />
                        )}
                        {help}
                        <InputError message={error} />
                    </div>
                );
            })}
        </div>
    );
}
