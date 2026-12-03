import { Lock, Search } from 'lucide-react';
import { useMemo, useState } from 'react';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { MatrixValue, PermissionGroup } from './permission-matrix-state';
import {
    changedCells,
    filterGroups,
    groupState,
    toggleGroup,
    togglePermission,
} from './permission-matrix-state';

export type MatrixColumn = { id: string; label: string; locked?: boolean };

type Props = {
    groups: PermissionGroup[];
    columns: MatrixColumn[];
    value: MatrixValue;
    initial: MatrixValue;
    onChange: (value: MatrixValue) => void;
    disabled?: boolean;
};

/**
 * Grouped capabilities × roles grid (spec 23 §4): select-all per group, search,
 * changed cells highlighted before save. Fully keyboard operable (native checkboxes).
 */
export function PermissionMatrix({
    groups,
    columns,
    value,
    initial,
    onChange,
    disabled = false,
}: Props) {
    const __ = useTrans();
    const [query, setQuery] = useState('');
    const visible = useMemo(() => filterGroups(groups, query), [groups, query]);
    const changed = useMemo(() => changedCells(initial, value), [initial, value]);

    const update = (column: string, next: string[]) => onChange({ ...value, [column]: next });

    return (
        <div className="space-y-3">
            <div className="relative max-w-sm">
                <Search
                    className="pointer-events-none absolute start-2.5 top-2.5 size-4 text-muted-foreground"
                    aria-hidden
                />
                <Input
                    type="search"
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    placeholder={__('Search permissions')}
                    aria-label={__('Search permissions')}
                    className="ps-8"
                />
            </div>

            <div className="overflow-x-auto rounded-3xl border border-border/70 bg-card dark:border-transparent">
                <table className="w-full min-w-max border-collapse text-sm">
                    <thead className="sticky top-0 z-10 bg-muted/60 backdrop-blur">
                        <tr>
                            <th
                                scope="col"
                                className="sticky start-0 bg-muted/60 p-3 text-start font-medium"
                            >
                                {__('Permission')}
                            </th>
                            {columns.map((column) => (
                                <th
                                    key={column.id}
                                    scope="col"
                                    className="p-3 text-center font-medium"
                                >
                                    <span className="inline-flex items-center gap-1">
                                        {column.locked && (
                                            <Lock className="size-3.5" aria-label={__('Locked')} />
                                        )}
                                        <span className="max-w-32 truncate" title={column.label}>
                                            {column.label}
                                        </span>
                                    </span>
                                </th>
                            ))}
                        </tr>
                    </thead>
                    {visible.map((group) => (
                        <tbody key={group.key} className="border-t">
                            <tr className="bg-muted/30">
                                <th
                                    scope="rowgroup"
                                    className="sticky start-0 bg-muted/30 p-3 text-start font-semibold"
                                >
                                    {group.label}
                                </th>
                                {columns.map((column) => {
                                    const state = groupState(group, value[column.id] ?? []);

                                    return (
                                        <td key={column.id} className="p-3 text-center">
                                            <Checkbox
                                                aria-label={__('Select all :group for :role', {
                                                    group: group.label,
                                                    role: column.label,
                                                })}
                                                checked={
                                                    state === 'all'
                                                        ? true
                                                        : state === 'some'
                                                          ? 'indeterminate'
                                                          : false
                                                }
                                                disabled={disabled || column.locked}
                                                onCheckedChange={(checked) =>
                                                    update(
                                                        column.id,
                                                        toggleGroup(
                                                            value[column.id] ?? [],
                                                            group,
                                                            checked === true,
                                                        ),
                                                    )
                                                }
                                            />
                                        </td>
                                    );
                                })}
                            </tr>
                            {group.permissions.map((permission) => (
                                <tr key={permission.name} className="border-t hover:bg-accent/40">
                                    <th
                                        scope="row"
                                        className="sticky start-0 bg-background p-3 text-start font-normal"
                                    >
                                        <span className="block">{permission.label}</span>
                                        {permission.description && (
                                            <span className="block text-xs text-muted-foreground">
                                                {permission.description}
                                            </span>
                                        )}
                                    </th>
                                    {columns.map((column) => {
                                        const granted = (value[column.id] ?? []).includes(
                                            permission.name,
                                        );
                                        const isChanged = changed.has(
                                            `${column.id}:${permission.name}`,
                                        );

                                        return (
                                            <td
                                                key={column.id}
                                                className={cn(
                                                    'p-3 text-center',
                                                    isChanged &&
                                                        'bg-amber-100 dark:bg-amber-500/20',
                                                )}
                                                data-changed={isChanged || undefined}
                                            >
                                                <Checkbox
                                                    aria-label={`${permission.label} — ${column.label}`}
                                                    checked={granted}
                                                    disabled={disabled || column.locked}
                                                    onCheckedChange={(checked) =>
                                                        update(
                                                            column.id,
                                                            togglePermission(
                                                                value[column.id] ?? [],
                                                                permission.name,
                                                                checked === true,
                                                            ),
                                                        )
                                                    }
                                                />
                                            </td>
                                        );
                                    })}
                                </tr>
                            ))}
                        </tbody>
                    ))}
                </table>
                {visible.length === 0 && (
                    <p className="p-6 text-center text-sm text-muted-foreground" role="status">
                        {__('No permissions match your search.')}
                    </p>
                )}
            </div>
            {changed.size > 0 && (
                <p className="text-sm text-amber-700 dark:text-amber-400" role="status">
                    {__(':count unsaved change(s)', { count: changed.size })}
                </p>
            )}
        </div>
    );
}
