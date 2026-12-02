import { Check, Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Input } from '@/components/ui/input';
import { useDebounce } from '@/hooks/use-debounce';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { lookup } from '@/routes/people';

export type PickedPerson = { id: string; name: string; number: string; phone: string | null };

/** Typeahead over people (name, number or phone) for booking and sending. */
export function PersonPicker({
    value,
    onChange,
    id,
}: {
    value: PickedPerson | null;
    onChange: (p: PickedPerson) => void;
    id?: string;
}) {
    const __ = useTrans();
    const [q, setQ] = useState('');
    const term = useDebounce(q, 250);
    const [results, setResults] = useState<PickedPerson[]>([]);
    const [loading, setLoading] = useState(false);

    useEffect(() => {
        if (term.trim().length < 2) {
            setResults([]);
            return;
        }
        const ctrl = new AbortController();
        setLoading(true);
        fetch(lookup.url(undefined, { query: { q: term } }), {
            headers: { Accept: 'application/json' },
            signal: ctrl.signal,
        })
            .then((r) => (r.ok ? r.json() : []))
            .then((rows: PickedPerson[]) => setResults(rows))
            .catch(() => undefined)
            .finally(() => setLoading(false));
        return () => ctrl.abort();
    }, [term]);

    return (
        <div className="grid gap-2">
            {value && (
                <div className="flex items-center gap-2 rounded-md border bg-muted/40 px-3 py-2 text-sm">
                    <Check className="size-4 text-success" aria-hidden />
                    <span className="font-medium">{value.name}</span>
                    <span className="text-muted-foreground">
                        {value.number} {value.phone && `· ${value.phone}`}
                    </span>
                </div>
            )}
            <div className="relative">
                <Search
                    className="absolute start-2.5 top-2.5 size-4 text-muted-foreground"
                    aria-hidden
                />
                <Input
                    id={id}
                    className="ps-8"
                    placeholder={__('Search name, number or phone…')}
                    value={q}
                    onChange={(e) => setQ(e.target.value)}
                />
            </div>
            {(results.length > 0 || loading) && (
                <ul className="max-h-56 overflow-y-auto rounded-md border" role="listbox">
                    {loading && (
                        <li className="px-3 py-2 text-sm text-muted-foreground">
                            {__('Searching…')}
                        </li>
                    )}
                    {results.map((p) => (
                        <li key={p.id}>
                            <button
                                type="button"
                                role="option"
                                aria-selected={value?.id === p.id}
                                className={cn(
                                    'flex w-full items-center gap-2 px-3 py-2 text-start text-sm hover:bg-accent',
                                    value?.id === p.id && 'bg-accent',
                                )}
                                onClick={() => {
                                    onChange(p);
                                    setQ('');
                                    setResults([]);
                                }}
                            >
                                <span className="font-medium">{p.name}</span>
                                <span className="text-xs text-muted-foreground">
                                    {p.number} {p.phone && `· ${p.phone}`}
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
