import { describe, expect, it } from 'vitest';
import { diffRows, formatValue } from './audit-diff-state';

describe('audit diff', () => {
    it('lists added, removed and changed keys, skipping unchanged ones', () => {
        const rows = diffRows(
            { name: 'A', code: 'X', gone: 1 },
            { name: 'B', code: 'X', added: [1, 2] },
        );

        expect(rows).toEqual([
            { key: 'added', before: undefined, after: [1, 2], kind: 'added' },
            { key: 'gone', before: 1, after: undefined, kind: 'removed' },
            { key: 'name', before: 'A', after: 'B', kind: 'changed' },
        ]);
    });

    it('formats nulls, strings and structures', () => {
        expect(formatValue(null)).toBe('∅');
        expect(formatValue('x')).toBe('x');
        expect(formatValue({ a: 1 })).toContain('"a": 1');
    });
});
