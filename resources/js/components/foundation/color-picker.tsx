import { TriangleAlert } from 'lucide-react';
import { useId, useState } from 'react';
import { Input } from '@/components/ui/input';
import { normaliseHex, readableOn } from '@/lib/format/color';
import { useTrans } from '@/lib/i18n';
import { FieldShell } from './field-shell';

/** Theme palette + hex input with a WCAG contrast warning for text on the colour. */
export function ColorPicker({
    value,
    onChange,
    palette = [],
    label,
    help,
    error,
    disabled,
}: {
    value: string | null;
    onChange: (hex: string | null) => void;
    palette?: string[];
    label?: string;
    help?: string;
    error?: string;
    disabled?: boolean;
}) {
    const __ = useTrans();
    const id = useId();
    const [draft, setDraft] = useState(value ?? '');
    const contrast = value ? readableOn(value) : null;

    return (
        <FieldShell id={id} label={label} help={help} error={error}>
            <div className="flex flex-wrap items-center gap-2">
                <input
                    type="color"
                    aria-label={__('Pick a colour')}
                    value={value ?? '#000000'}
                    disabled={disabled}
                    onChange={(e) => {
                        onChange(e.target.value);
                        setDraft(e.target.value);
                    }}
                    className="h-9 w-12 cursor-pointer rounded border bg-background"
                />
                <Input
                    id={id}
                    value={draft}
                    disabled={disabled}
                    className="w-28 font-mono"
                    placeholder="#0ea5e9"
                    onChange={(e) => setDraft(e.target.value)}
                    onBlur={() => {
                        const hex = normaliseHex(draft);
                        onChange(hex);
                        setDraft(hex ?? '');
                    }}
                />
                {palette.map((hex) => (
                    <button
                        key={hex}
                        type="button"
                        disabled={disabled}
                        aria-label={hex}
                        aria-pressed={value === hex}
                        onClick={() => {
                            onChange(hex);
                            setDraft(hex);
                        }}
                        className="size-7 rounded-full border-2 border-background shadow ring-offset-2 aria-pressed:ring-2 aria-pressed:ring-ring"
                        style={{ backgroundColor: hex }}
                    />
                ))}
            </div>
            {value && contrast && (
                <div className="flex items-center gap-2 text-xs">
                    <span
                        className="rounded px-2 py-1 font-medium"
                        style={{ backgroundColor: value, color: contrast.text }}
                    >
                        {__('Sample text')}
                    </span>
                    {!contrast.passes && (
                        <span
                            className="flex items-center gap-1 text-warning-foreground dark:text-warning"
                            role="alert"
                        >
                            <TriangleAlert className="size-3.5" aria-hidden />
                            {__('Low contrast (:ratio:1). Text may be hard to read.', {
                                ratio: contrast.ratio.toFixed(1),
                            })}
                        </span>
                    )}
                </div>
            )}
        </FieldShell>
    );
}
