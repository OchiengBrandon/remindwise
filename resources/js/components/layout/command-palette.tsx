import { router, usePage } from '@inertiajs/react';
import { Clock, LayoutGrid, Moon, Search, Sun } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { CommandDialog } from '@/components/layout/command-dialog';
import {
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
    CommandShortcut,
} from '@/components/ui/command';
import { useAppearance } from '@/hooks/use-appearance';
import { useHotkeys } from '@/hooks/use-hotkeys';
import { useTrans } from '@/lib/i18n';
import { useNavigation } from '@/lib/navigation';
import { toUrl } from '@/lib/utils';
import { search as searchRoute } from '@/routes';

type ResultItem = { id: string; title: string; subtitle?: string | null; url: string };
type Section = { key: string; label: string; items: ResultItem[] };

const RECENT_KEY = 'rw.palette.recent';

export function readRecent(): ResultItem[] {
    try {
        const parsed: unknown = JSON.parse(window.localStorage.getItem(RECENT_KEY) ?? '[]');
        return Array.isArray(parsed) ? (parsed as ResultItem[]).slice(0, 5) : [];
    } catch {
        return [];
    }
}

function remember(item: ResultItem): void {
    try {
        const next = [item, ...readRecent().filter((r) => r.url !== item.url)].slice(0, 5);
        window.localStorage.setItem(RECENT_KEY, JSON.stringify(next));
    } catch {
        // storage unavailable
    }
}

/** Parses typed prefixes: ">" actions only, "@" people, "#" records. */
export function parsePrefix(query: string): {
    scope: 'all' | 'actions' | 'people' | 'records';
    term: string;
} {
    const first = query.trimStart()[0];
    const term = query.trimStart().slice(1).trim();
    if (first === '>') return { scope: 'actions', term };
    if (first === '@') return { scope: 'people', term };
    if (first === '#') return { scope: 'records', term };
    return { scope: 'all', term: query.trim() };
}

/** ⌘K global search: navigation, actions, workspace records, recent items (spec 23 §2). */
export function CommandPalette() {
    const __ = useTrans();
    const { tenant } = usePage().props;
    const nav = useNavigation();
    const { updateAppearance } = useAppearance();
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [sections, setSections] = useState<Section[]>([]);
    const [loading, setLoading] = useState(false);
    const { scope, term } = parsePrefix(query);

    const hotkeys = useMemo(
        () => [
            { keys: 'mod+k', handler: () => setOpen((o) => !o), allowInInputs: true },
            ...nav
                .filter((n) => n.shortcut)
                .map((n) => ({
                    keys: `g ${n.shortcut}`,
                    handler: () => router.visit(toUrl(n.href)),
                })),
        ],
        [nav],
    );
    useHotkeys(hotkeys);

    useEffect(() => {
        if (!open || !tenant?.in_context || scope === 'actions' || term.length < 2) {
            setSections([]);
            return;
        }
        let cancelled = false;
        setLoading(true);
        const timer = window.setTimeout(() => {
            fetch(searchRoute.url(undefined, { query: { q: term } }), {
                headers: { Accept: 'application/json' },
            })
                .then((r) => (r.ok ? r.json() : { sections: [] }))
                .then((json: { sections: Section[] }) => !cancelled && setSections(json.sections))
                .catch(() => !cancelled && setSections([]))
                .finally(() => !cancelled && setLoading(false));
        }, 250);
        return () => {
            cancelled = true;
            window.clearTimeout(timer);
        };
    }, [open, term, scope, tenant?.in_context]);

    const go = (item: ResultItem) => {
        remember(item);
        setOpen(false);
        router.visit(item.url);
    };

    const recent = query === '' ? readRecent() : [];
    const showNav = scope === 'all' || scope === 'actions';

    return (
        <>
            <button
                type="button"
                onClick={() => setOpen(true)}
                className="hidden h-10 w-44 items-center gap-2 rounded-full bg-card px-4 text-sm text-muted-foreground transition-colors hover:bg-accent md:flex xl:w-64"
                aria-label={__('Search')}
            >
                <Search className="size-4" aria-hidden />
                <span className="flex-1 text-start">{__('Search…')}</span>
                <kbd className="hidden rounded-full border px-1.5 font-mono text-[10px] xl:inline">
                    ⌘K
                </kbd>
            </button>
            <button
                type="button"
                onClick={() => setOpen(true)}
                className="flex size-10 items-center justify-center rounded-full bg-card hover:bg-accent md:hidden"
                aria-label={__('Search')}
            >
                <Search className="size-5" />
            </button>
            <CommandDialog open={open} onOpenChange={setOpen} title={__('Search')}>
                <CommandInput
                    placeholder={__('Search or type > for actions, @ for people, # for records')}
                    value={query}
                    onValueChange={setQuery}
                />
                <CommandList>
                    <CommandEmpty>{loading ? __('Searching…') : __('No results.')}</CommandEmpty>
                    {recent.length > 0 && (
                        <CommandGroup heading={__('Recent')}>
                            {recent.map((r) => (
                                <CommandItem
                                    key={`recent-${r.url}`}
                                    value={`recent ${r.title}`}
                                    onSelect={() => go(r)}
                                >
                                    <Clock aria-hidden />
                                    {r.title}
                                </CommandItem>
                            ))}
                        </CommandGroup>
                    )}
                    {showNav && (
                        <CommandGroup heading={__('Go to')}>
                            {nav.map((n) => (
                                <CommandItem
                                    key={n.key}
                                    value={`go ${n.title}`}
                                    onSelect={() =>
                                        go({ id: n.key, title: n.title, url: toUrl(n.href) })
                                    }
                                >
                                    <n.icon aria-hidden />
                                    {n.title}
                                    {n.shortcut && (
                                        <CommandShortcut>
                                            G {n.shortcut.toUpperCase()}
                                        </CommandShortcut>
                                    )}
                                </CommandItem>
                            ))}
                        </CommandGroup>
                    )}
                    {showNav && (
                        <CommandGroup heading={__('Actions')}>
                            <CommandItem
                                value="action switch workspace"
                                onSelect={() =>
                                    go({
                                        id: 'workspaces',
                                        title: __('Switch workspace'),
                                        url: '/workspaces?choose=1',
                                    })
                                }
                            >
                                <LayoutGrid aria-hidden />
                                {__('Switch workspace')}
                            </CommandItem>
                            <CommandItem
                                value="action light theme"
                                onSelect={() => {
                                    updateAppearance('light');
                                    setOpen(false);
                                }}
                            >
                                <Sun aria-hidden />
                                {__('Use light theme')}
                            </CommandItem>
                            <CommandItem
                                value="action dark theme"
                                onSelect={() => {
                                    updateAppearance('dark');
                                    setOpen(false);
                                }}
                            >
                                <Moon aria-hidden />
                                {__('Use dark theme')}
                            </CommandItem>
                        </CommandGroup>
                    )}
                    {sections.map((section) => (
                        <CommandGroup key={section.key} heading={section.label}>
                            {section.items.map((item) => (
                                <CommandItem
                                    key={`${section.key}-${item.id}`}
                                    value={`${section.key} ${item.title} ${item.subtitle ?? ''}`}
                                    onSelect={() => go(item)}
                                >
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate">{item.title}</span>
                                        {item.subtitle && (
                                            <span className="block truncate text-xs text-muted-foreground">
                                                {item.subtitle}
                                            </span>
                                        )}
                                    </span>
                                </CommandItem>
                            ))}
                        </CommandGroup>
                    ))}
                </CommandList>
            </CommandDialog>
        </>
    );
}
