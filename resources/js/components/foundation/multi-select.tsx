import { X } from 'lucide-react';
import { useId, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import {
    Command,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
} from '@/components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { useTrans } from '@/lib/i18n';
import type { Option } from './combobox';
import { describedBy, FieldShell } from './field-shell';

/** Splits pasted "a, b; c\nd" into trimmed unique values. */
export function splitPasted(text: string): string[] {
    return [
        ...new Set(
            text
                .split(/[,;\n\t]+/)
                .map((v) => v.trim())
                .filter(Boolean),
        ),
    ];
}

/** Multi-select with coloured chips and an optional max count (spec 23 §1). */
export function MultiSelect({
    value,
    onChange,
    options,
    max,
    label,
    help,
    error,
    disabled,
    placeholder,
    id: idProp,
}: {
    value: string[];
    onChange: (value: string[]) => void;
    options: Option[];
    max?: number;
    label?: string;
    help?: string;
    error?: string;
    disabled?: boolean;
    placeholder?: string;
    id?: string;
}) {
    const __ = useTrans();
    const generated = useId();
    const id = idProp ?? generated;
    const [open, setOpen] = useState(false);
    const full = max !== undefined && value.length >= max;
    const toggle = (v: string) =>
        onChange(value.includes(v) ? value.filter((x) => x !== v) : full ? value : [...value, v]);

    return (
        <FieldShell
            id={id}
            label={label}
            help={help}
            error={error}
            description={
                max !== undefined
                    ? __(':count of :max selected', { count: value.length, max })
                    : undefined
            }
        >
            <Popover open={open} onOpenChange={setOpen}>
                <PopoverTrigger asChild>
                    <button
                        id={id}
                        type="button"
                        disabled={disabled}
                        aria-describedby={describedBy(id, error)}
                        className="flex min-h-9 w-full flex-wrap items-center gap-1 rounded-md border bg-background px-2 py-1 text-start text-sm shadow-xs disabled:opacity-50"
                    >
                        {value.length === 0 && (
                            <span className="px-1 text-muted-foreground">
                                {placeholder ?? __('Select…')}
                            </span>
                        )}
                        {value.map((v) => {
                            const option = options.find((o) => o.value === v);
                            return (
                                <Badge
                                    key={v}
                                    variant="secondary"
                                    className="gap-1"
                                    style={
                                        option?.color
                                            ? { backgroundColor: option.color, color: '#fff' }
                                            : undefined
                                    }
                                >
                                    {option?.label ?? v}
                                    <span
                                        role="button"
                                        tabIndex={0}
                                        aria-label={__('Remove :item', {
                                            item: option?.label ?? v,
                                        })}
                                        onClick={(e) => {
                                            e.stopPropagation();
                                            toggle(v);
                                        }}
                                        onKeyDown={(e) => {
                                            if (e.key === 'Enter' || e.key === ' ') {
                                                e.preventDefault();
                                                e.stopPropagation();
                                                toggle(v);
                                            }
                                        }}
                                    >
                                        <X className="size-3" />
                                    </span>
                                </Badge>
                            );
                        })}
                    </button>
                </PopoverTrigger>
                <PopoverContent
                    className="w-(--radix-popover-trigger-width) min-w-56 p-0"
                    align="start"
                >
                    <Command>
                        <CommandInput placeholder={__('Search…')} />
                        <CommandList>
                            <CommandEmpty>{__('No results.')}</CommandEmpty>
                            <CommandGroup>
                                {options.map((o) => (
                                    <CommandItem
                                        key={o.value}
                                        value={`${o.label} ${o.value}`}
                                        disabled={o.disabled || (full && !value.includes(o.value))}
                                        onSelect={() => toggle(o.value)}
                                    >
                                        <input
                                            type="checkbox"
                                            readOnly
                                            checked={value.includes(o.value)}
                                            className="pointer-events-none"
                                            aria-hidden
                                            tabIndex={-1}
                                        />
                                        {o.color && (
                                            <span
                                                className="size-2 rounded-full"
                                                style={{ backgroundColor: o.color }}
                                                aria-hidden
                                            />
                                        )}
                                        {o.label}
                                    </CommandItem>
                                ))}
                            </CommandGroup>
                        </CommandList>
                    </Command>
                </PopoverContent>
            </Popover>
        </FieldShell>
    );
}

/** Free-form tags: Enter or comma creates, paste splits on separators, Backspace removes the last. */
export function TagInput({
    value,
    onChange,
    max,
    label,
    help,
    error,
    disabled,
    placeholder,
    normalise = (v: string) => v,
    id: idProp,
}: {
    value: string[];
    onChange: (value: string[]) => void;
    max?: number;
    label?: string;
    help?: string;
    error?: string;
    disabled?: boolean;
    placeholder?: string;
    normalise?: (value: string) => string;
    id?: string;
}) {
    const __ = useTrans();
    const generated = useId();
    const id = idProp ?? generated;
    const [draft, setDraft] = useState('');

    const add = (items: string[]) => {
        const next = [...value];
        for (const item of items.map(normalise).filter(Boolean)) {
            if (!next.includes(item) && (max === undefined || next.length < max)) next.push(item);
        }
        onChange(next);
        setDraft('');
    };

    return (
        <FieldShell id={id} label={label} help={help} error={error}>
            <div className="flex min-h-9 flex-wrap items-center gap-1 rounded-md border bg-background px-2 py-1 shadow-xs focus-within:ring-2 focus-within:ring-ring/50">
                {value.map((tag) => (
                    <Badge key={tag} variant="secondary" className="gap-1">
                        {tag}
                        <button
                            type="button"
                            disabled={disabled}
                            aria-label={__('Remove :item', { item: tag })}
                            onClick={() => onChange(value.filter((t) => t !== tag))}
                        >
                            <X className="size-3" />
                        </button>
                    </Badge>
                ))}
                <input
                    id={id}
                    value={draft}
                    disabled={disabled || (max !== undefined && value.length >= max)}
                    placeholder={value.length === 0 ? placeholder : undefined}
                    aria-invalid={error !== undefined || undefined}
                    aria-describedby={describedBy(id, error)}
                    className="min-w-24 flex-1 bg-transparent px-1 text-sm outline-none"
                    onChange={(e) => setDraft(e.target.value)}
                    onKeyDown={(e) => {
                        if ((e.key === 'Enter' || e.key === ',') && draft.trim() !== '') {
                            e.preventDefault();
                            add([draft.trim()]);
                        } else if (e.key === 'Backspace' && draft === '' && value.length > 0) {
                            onChange(value.slice(0, -1));
                        }
                    }}
                    onPaste={(e) => {
                        const parts = splitPasted(e.clipboardData.getData('text'));
                        if (parts.length > 1) {
                            e.preventDefault();
                            add(parts);
                        }
                    }}
                    onBlur={() => draft.trim() !== '' && add([draft.trim()])}
                />
            </div>
        </FieldShell>
    );
}
