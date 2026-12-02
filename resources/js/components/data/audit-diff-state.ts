export type DiffRow = {
    key: string;
    before: unknown;
    after: unknown;
    kind: 'added' | 'removed' | 'changed';
};

const same = (a: unknown, b: unknown): boolean => JSON.stringify(a) === JSON.stringify(b);

/** Field-level differences between two attribute maps. */
export function diffRows(
    oldValues: Record<string, unknown>,
    newValues: Record<string, unknown>,
): DiffRow[] {
    const keys = [...new Set([...Object.keys(oldValues), ...Object.keys(newValues)])].sort();

    return keys.flatMap((key): DiffRow[] => {
        const hasOld = key in oldValues;
        const hasNew = key in newValues;
        if (hasOld && hasNew && same(oldValues[key], newValues[key])) return [];
        const kind = !hasOld ? 'added' : !hasNew ? 'removed' : 'changed';

        return [{ key, before: oldValues[key], after: newValues[key], kind }];
    });
}

export function formatValue(value: unknown): string {
    if (value === undefined) return '';
    if (value === null) return '∅';
    if (typeof value === 'string') return value;

    return JSON.stringify(value, null, 2);
}
