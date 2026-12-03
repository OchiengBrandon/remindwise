import type { FormDataConvertible } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import { RotateCcw, Search } from 'lucide-react';
import { useMemo, useState } from 'react';
import { EmptyState } from '@/components/foundation/states';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { editableValue, SettingControl, type SettingRow } from './setting-control';

export type ScopeInfo = { can_manage: boolean; branches: { id: string; name: string }[] };

/** Rows matching a search over labels, descriptions and keys. */
export function filterRows(rows: SettingRow[], term: string): SettingRow[] {
    const q = term.trim().toLowerCase();
    if (q === '') return rows;
    return rows.filter((r) =>
        [r.label, r.description ?? '', r.key].some((t) => t.toLowerCase().includes(q)),
    );
}

/**
 * Generic settings editor (spec 02 §5): everything comes from definitions. Changes collect into a
 * dirty set and save atomically; "Reset to inherited" removes the value at this scope.
 */
export function SettingsEditor({
    rows,
    scope,
    scopes,
    roles,
    saveUrl,
    switchScope,
}: {
    rows: SettingRow[];
    scope: string;
    scopes: ScopeInfo;
    roles: string[];
    saveUrl: string;
    switchScope?: (scope: string) => void;
}) {
    const __ = useTrans();
    const groups = useMemo(() => [...new Set(rows.map((r) => r.group))], [rows]);
    const [group, setGroup] = useState(groups[0] ?? '');
    const [search, setSearch] = useState('');
    const [changes, setChanges] = useState<Record<string, unknown>>({});
    const [resets, setResets] = useState<string[]>([]);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const dirty = Object.keys(changes).length + resets.length;

    const visible = search ? filterRows(rows, search) : rows.filter((r) => r.group === group);
    const sections = [...new Set(visible.map((r) => r.section ?? ''))];

    const sourceLabel = (row: SettingRow) =>
        row.source === 'branch'
            ? __('Branch: :name', {
                  name: scopes.branches.find((b) => b.id === row.source_id)?.name ?? '',
              })
            : __(`source.${row.source}`);

    const save = () => {
        setSaving(true);
        router.put(
            saveUrl,
            { scope, values: changes as Record<string, FormDataConvertible>, reset: resets },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setChanges({});
                    setResets([]);
                    setErrors({});
                },
                onError: (e) => setErrors(e as Record<string, string>),
                onFinish: () => setSaving(false),
            },
        );
    };

    return (
        <div className="flex flex-col gap-4 pb-20">
            <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                <div className="relative flex-1">
                    <Search
                        className="absolute start-2.5 top-2.5 size-4 text-muted-foreground"
                        aria-hidden
                    />
                    <Input
                        type="search"
                        className="ps-8"
                        placeholder={__('Search settings…')}
                        aria-label={__('Search settings')}
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                    />
                </div>
                {switchScope && (
                    <Select
                        value={scope}
                        onValueChange={(v) =>
                            (dirty === 0 || window.confirm(__('Discard unsaved changes?'))) &&
                            switchScope(v)
                        }
                    >
                        <SelectTrigger className="sm:w-60" aria-label={__('Scope')}>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {scopes.can_manage && (
                                <SelectItem value="tenant">{__('Whole workspace')}</SelectItem>
                            )}
                            {scopes.branches.map((b) => (
                                <SelectItem key={b.id} value={`branch:${b.id}`}>
                                    {__('Branch: :name', { name: b.name })}
                                </SelectItem>
                            ))}
                            <SelectItem value="user">{__('Just me')}</SelectItem>
                        </SelectContent>
                    </Select>
                )}
            </div>

            {rows.length === 0 ? (
                <EmptyState
                    title={__('Nothing to configure here')}
                    description={__('No settings can be changed at this level.')}
                />
            ) : (
                <div className="grid gap-6 md:grid-cols-[13rem_1fr]">
                    <nav
                        aria-label={__('Setting groups')}
                        className={cn(
                            'flex gap-1 overflow-x-auto md:flex-col',
                            search && 'opacity-50',
                        )}
                    >
                        {groups.map((g) => (
                            <button
                                key={g}
                                type="button"
                                onClick={() => {
                                    setSearch('');
                                    setGroup(g);
                                }}
                                className={cn(
                                    'rounded-md px-3 py-2 text-start text-sm whitespace-nowrap hover:bg-accent',
                                    g === group && !search && 'bg-accent font-medium',
                                )}
                            >
                                {__(`settings.group.${g}`)}
                            </button>
                        ))}
                    </nav>

                    <div className="flex min-w-0 flex-col gap-6">
                        {visible.length === 0 && (
                            <EmptyState
                                title={__('No settings match')}
                                description={__('Try another search.')}
                            />
                        )}
                        {sections.map((section) => (
                            <section
                                key={section || 'main'}
                                className="flex flex-col divide-y rounded-2xl border"
                            >
                                {section && (
                                    <h3 className="bg-muted/40 px-4 py-2 text-sm font-medium">
                                        {__(`settings.section.${section}`)}
                                    </h3>
                                )}
                                {visible
                                    .filter((r) => (r.section ?? '') === section)
                                    .map((row) => {
                                        const id = `setting-${row.key}`;
                                        const isReset = resets.includes(row.key);
                                        const changed = row.key in changes;
                                        const overridden = (row.has_value && !isReset) || changed;
                                        const value = changed
                                            ? changes[row.key]
                                            : isReset
                                              ? row.effective
                                              : editableValue(row);
                                        return (
                                            <div
                                                key={row.key}
                                                className="grid gap-2 p-4 lg:grid-cols-[1fr_minmax(0,1.2fr)] lg:gap-6"
                                            >
                                                <div className="min-w-0">
                                                    <label
                                                        htmlFor={id}
                                                        className="text-sm font-medium"
                                                    >
                                                        {row.label}
                                                    </label>
                                                    {row.description && (
                                                        <p className="text-xs text-muted-foreground">
                                                            {row.description}
                                                        </p>
                                                    )}
                                                    <div className="mt-1 flex flex-wrap items-center gap-2">
                                                        <Badge
                                                            variant={
                                                                overridden ? 'default' : 'outline'
                                                            }
                                                            className="text-[11px]"
                                                        >
                                                            {overridden
                                                                ? __('Set here')
                                                                : sourceLabel(row)}
                                                        </Badge>
                                                        {changed && (
                                                            <Badge
                                                                variant="secondary"
                                                                className="text-[11px]"
                                                            >
                                                                {__('Unsaved')}
                                                            </Badge>
                                                        )}
                                                        {row.has_value && !isReset && (
                                                            <Button
                                                                type="button"
                                                                variant="link"
                                                                size="sm"
                                                                className="h-auto p-0 text-xs"
                                                                onClick={() => {
                                                                    setResets([...resets, row.key]);
                                                                    setChanges(
                                                                        Object.fromEntries(
                                                                            Object.entries(
                                                                                changes,
                                                                            ).filter(
                                                                                ([k]) =>
                                                                                    k !== row.key,
                                                                            ),
                                                                        ),
                                                                    );
                                                                }}
                                                            >
                                                                <RotateCcw className="size-3" />
                                                                {__('Reset to inherited')}
                                                            </Button>
                                                        )}
                                                    </div>
                                                </div>
                                                <div className="min-w-0">
                                                    <SettingControl
                                                        id={id}
                                                        row={row}
                                                        value={value}
                                                        roles={roles}
                                                        onChange={(v) => {
                                                            setChanges({
                                                                ...changes,
                                                                [row.key]: v,
                                                            });
                                                            setResets(
                                                                resets.filter((k) => k !== row.key),
                                                            );
                                                        }}
                                                    />
                                                    {errors[`values.${row.key}`] && (
                                                        <p className="mt-1 text-xs text-destructive">
                                                            {errors[`values.${row.key}`]}
                                                        </p>
                                                    )}
                                                </div>
                                            </div>
                                        );
                                    })}
                            </section>
                        ))}
                    </div>
                </div>
            )}

            {dirty > 0 && (
                <div
                    role="region"
                    aria-label={__('Unsaved changes')}
                    className="fixed inset-x-0 bottom-16 z-40 mx-auto flex w-[min(40rem,calc(100%-2rem))] items-center gap-3 rounded-2xl border border-border/70 bg-card p-3 shadow-lg md:bottom-4 dark:border-transparent"
                >
                    <span className="flex-1 text-sm">
                        {__(':count unsaved changes', { count: dirty })}
                    </span>
                    <Button
                        variant="ghost"
                        onClick={() => {
                            setChanges({});
                            setResets([]);
                            setErrors({});
                        }}
                        disabled={saving}
                    >
                        {__('Discard')}
                    </Button>
                    <Button onClick={save} disabled={saving}>
                        {saving ? __('Saving…') : __('Save')}
                    </Button>
                </div>
            )}
        </div>
    );
}
