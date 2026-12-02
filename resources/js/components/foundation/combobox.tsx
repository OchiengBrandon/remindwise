import { Check, ChevronsUpDown, Loader2, Plus, X } from 'lucide-react';
import { useEffect, useId, useState } from 'react';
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
import { cn } from '@/lib/utils';
import { describedBy, FieldShell } from './field-shell';

export type Option = {
    value: string;
    label: string;
    description?: string;
    color?: string;
    icon?: React.ReactNode;
    disabled?: boolean;
};

type BaseProps = {
    value: string | null;
    onChange: (value: string | null, option: Option | null) => void;
    label?: string;
    help?: string;
    error?: string;
    required?: boolean;
    disabled?: boolean;
    placeholder?: string;
    clearable?: boolean;
    onCreate?: (query: string) => void;
    recent?: Option[];
    id?: string;
};

function OptionRow({ option, selected }: { option: Option; selected: boolean }) {
    return (
        <>
            {option.color && (
                <span
                    className="size-2 shrink-0 rounded-full"
                    style={{ backgroundColor: option.color }}
                    aria-hidden
                />
            )}
            {option.icon}
            <span className="min-w-0 flex-1">
                <span className="block truncate">{option.label}</span>
                {option.description && (
                    <span className="block truncate text-xs text-muted-foreground">
                        {option.description}
                    </span>
                )}
            </span>
            <Check className={cn('size-4', selected ? 'opacity-100' : 'opacity-0')} aria-hidden />
        </>
    );
}

/** Static-options combobox with search, colour dots, icons, recent items and "Create new …". */
export function Combobox({ options, ...props }: BaseProps & { options: Option[] }) {
    return <ComboboxCore {...props} loadOptions={null} staticOptions={options} />;
}

/** Server-searched combobox (debounced 250 ms, spec 23 speed rules). */
export function AsyncCombobox({
    loadOptions,
    selectedOption,
    ...props
}: BaseProps & {
    loadOptions: (query: string) => Promise<Option[]>;
    selectedOption?: Option | null;
}) {
    return (
        <ComboboxCore
            {...props}
            loadOptions={loadOptions}
            staticOptions={selectedOption ? [selectedOption] : []}
        />
    );
}

function ComboboxCore({
    value,
    onChange,
    label,
    help,
    error,
    required,
    disabled,
    placeholder,
    clearable,
    onCreate,
    recent = [],
    id: idProp,
    loadOptions,
    staticOptions,
}: BaseProps & {
    loadOptions: ((query: string) => Promise<Option[]>) | null;
    staticOptions: Option[];
}) {
    const __ = useTrans();
    const generated = useId();
    const id = idProp ?? generated;
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [remote, setRemote] = useState<Option[]>([]);
    const [loading, setLoading] = useState(false);
    const [failed, setFailed] = useState(false);
    const [known, setKnown] = useState<Option[]>(staticOptions);

    useEffect(
        () =>
            setKnown((prev) => [
                ...staticOptions,
                ...prev.filter((o) => !staticOptions.some((s) => s.value === o.value)),
            ]),
        [staticOptions],
    );

    useEffect(() => {
        if (!loadOptions || !open) return;
        let cancelled = false;
        setLoading(true);
        setFailed(false);
        const timer = window.setTimeout(() => {
            loadOptions(query)
                .then((results) => {
                    if (cancelled) return;
                    setRemote(results);
                    setKnown((prev) => [
                        ...prev,
                        ...results.filter((r) => !prev.some((p) => p.value === r.value)),
                    ]);
                })
                .catch(() => !cancelled && setFailed(true))
                .finally(() => !cancelled && setLoading(false));
        }, 250);
        return () => {
            cancelled = true;
            window.clearTimeout(timer);
        };
    }, [query, open, loadOptions]);

    const options = loadOptions ? remote : staticOptions;
    const selected = known.find((o) => o.value === value) ?? null;
    const choose = (option: Option) => {
        onChange(
            option.value === value ? null : option.value,
            option.value === value ? null : option,
        );
        setOpen(false);
    };

    return (
        <FieldShell id={id} label={label} help={help} error={error} required={required}>
            <Popover open={open} onOpenChange={setOpen}>
                <div className="relative">
                    <PopoverTrigger asChild>
                        <button
                            id={id}
                            type="button"
                            role="combobox"
                            aria-expanded={open}
                            aria-invalid={error !== undefined || undefined}
                            aria-describedby={describedBy(id, error)}
                            disabled={disabled}
                            className="flex h-9 w-full items-center gap-2 rounded-md border bg-background px-3 text-start text-sm shadow-xs disabled:opacity-50 aria-invalid:border-destructive"
                        >
                            {selected ? (
                                <OptionRow option={selected} selected={false} />
                            ) : (
                                <span className="flex-1 text-muted-foreground">
                                    {placeholder ?? __('Select…')}
                                </span>
                            )}
                            <ChevronsUpDown className="size-4 shrink-0 opacity-50" aria-hidden />
                        </button>
                    </PopoverTrigger>
                    {clearable && selected && !disabled && (
                        <button
                            type="button"
                            className="absolute end-8 top-1/2 -translate-y-1/2 rounded p-0.5 text-muted-foreground hover:text-foreground"
                            aria-label={__('Clear')}
                            onClick={() => onChange(null, null)}
                        >
                            <X className="size-3.5" />
                        </button>
                    )}
                </div>
                <PopoverContent
                    className="w-(--radix-popover-trigger-width) min-w-56 p-0"
                    align="start"
                >
                    <Command shouldFilter={!loadOptions}>
                        <CommandInput
                            placeholder={__('Search…')}
                            value={query}
                            onValueChange={setQuery}
                        />
                        <CommandList>
                            {loading && (
                                <div
                                    className="flex items-center gap-2 p-3 text-sm text-muted-foreground"
                                    role="status"
                                >
                                    <Loader2 className="size-4 animate-spin" aria-hidden />
                                    {__('Searching…')}
                                </div>
                            )}
                            {failed && (
                                <p className="p-3 text-sm text-destructive" role="alert">
                                    {__('Could not load results.')}
                                </p>
                            )}
                            {!loading && !failed && (
                                <CommandEmpty>{__('No results.')}</CommandEmpty>
                            )}
                            {recent.length > 0 && query === '' && (
                                <CommandGroup heading={__('Recent')}>
                                    {recent.map((option) => (
                                        <CommandItem
                                            key={`recent-${option.value}`}
                                            value={`recent ${option.label}`}
                                            onSelect={() => choose(option)}
                                        >
                                            <OptionRow
                                                option={option}
                                                selected={option.value === value}
                                            />
                                        </CommandItem>
                                    ))}
                                </CommandGroup>
                            )}
                            <CommandGroup>
                                {options.map((option) => (
                                    <CommandItem
                                        key={option.value}
                                        value={`${option.label} ${option.value}`}
                                        disabled={option.disabled}
                                        onSelect={() => choose(option)}
                                    >
                                        <OptionRow
                                            option={option}
                                            selected={option.value === value}
                                        />
                                    </CommandItem>
                                ))}
                            </CommandGroup>
                            {onCreate && query.trim() !== '' && (
                                <CommandGroup>
                                    <CommandItem
                                        value={`create ${query}`}
                                        onSelect={() => {
                                            onCreate(query.trim());
                                            setOpen(false);
                                        }}
                                    >
                                        <Plus className="size-4" aria-hidden />
                                        {__('Create “:name”', { name: query.trim() })}
                                    </CommandItem>
                                </CommandGroup>
                            )}
                        </CommandList>
                    </Command>
                </PopoverContent>
            </Popover>
        </FieldShell>
    );
}

/** Select: native-feeling for short lists, searchable combobox when there are more than 8 options. */
export function SelectField(props: BaseProps & { options: Option[] }) {
    const generated = useId();
    const id = props.id ?? generated;
    const __ = useTrans();

    if (props.options.length > 8) {
        return <Combobox {...props} id={id} />;
    }

    return (
        <FieldShell
            id={id}
            label={props.label}
            help={props.help}
            error={props.error}
            required={props.required}
        >
            <select
                id={id}
                value={props.value ?? ''}
                disabled={props.disabled}
                required={props.required}
                aria-invalid={props.error !== undefined || undefined}
                aria-describedby={describedBy(id, props.error)}
                onChange={(e) => {
                    const option = props.options.find((o) => o.value === e.target.value) ?? null;
                    props.onChange(option?.value ?? null, option);
                }}
                className="h-9 w-full rounded-md border bg-background px-3 text-sm shadow-xs disabled:opacity-50 aria-invalid:border-destructive"
            >
                {(props.clearable || props.value === null) && (
                    <option value="">{props.placeholder ?? __('Select…')}</option>
                )}
                {props.options.map((o) => (
                    <option key={o.value} value={o.value} disabled={o.disabled}>
                        {o.label}
                    </option>
                ))}
            </select>
        </FieldShell>
    );
}
