export type PermissionItem = { name: string; label: string; description: string | null };
export type PermissionGroup = { key: string; label: string; permissions: PermissionItem[] };
export type MatrixValue = Record<string, string[]>;
export type GroupState = 'all' | 'none' | 'some';

export function groupState(group: PermissionGroup, granted: string[]): GroupState {
    const set = new Set(granted);
    const count = group.permissions.filter((p) => set.has(p.name)).length;

    if (count === 0) return 'none';
    return count === group.permissions.length ? 'all' : 'some';
}

export function togglePermission(granted: string[], name: string, on: boolean): string[] {
    const set = new Set(granted);
    if (on) set.add(name);
    else set.delete(name);

    return [...set].sort();
}

export function toggleGroup(granted: string[], group: PermissionGroup, on: boolean): string[] {
    const set = new Set(granted);
    for (const permission of group.permissions) {
        if (on) set.add(permission.name);
        else set.delete(permission.name);
    }

    return [...set].sort();
}

/** Cells that differ from the saved state, as `column:permission` keys. */
export function changedCells(initial: MatrixValue, current: MatrixValue): Set<string> {
    const changed = new Set<string>();

    for (const column of new Set([...Object.keys(initial), ...Object.keys(current)])) {
        const before = new Set(initial[column] ?? []);
        const after = new Set(current[column] ?? []);
        for (const name of new Set([...before, ...after])) {
            if (before.has(name) !== after.has(name)) changed.add(`${column}:${name}`);
        }
    }

    return changed;
}

export function filterGroups(groups: PermissionGroup[], query: string): PermissionGroup[] {
    const q = query.trim().toLowerCase();
    if (q === '') return groups;

    return groups
        .map((group) => ({
            ...group,
            permissions: group.permissions.filter(
                (p) =>
                    group.label.toLowerCase().includes(q) ||
                    p.label.toLowerCase().includes(q) ||
                    p.name.toLowerCase().includes(q),
            ),
        }))
        .filter((group) => group.permissions.length > 0);
}
