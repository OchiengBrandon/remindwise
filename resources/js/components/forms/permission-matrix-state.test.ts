import { describe, expect, it } from 'vitest';
import type { PermissionGroup } from './permission-matrix-state';
import {
    changedCells,
    filterGroups,
    groupState,
    toggleGroup,
    togglePermission,
} from './permission-matrix-state';

const group: PermissionGroup = {
    key: 'records',
    label: 'Records',
    permissions: [
        { name: 'records.view', label: 'View records', description: null },
        { name: 'records.edit', label: 'Edit records', description: null },
    ],
};

describe('permission matrix state', () => {
    it('computes tri-state group selection', () => {
        expect(groupState(group, [])).toBe('none');
        expect(groupState(group, ['records.view'])).toBe('some');
        expect(groupState(group, ['records.view', 'records.edit', 'other.x'])).toBe('all');
    });

    it('toggles single permissions and whole groups without touching others', () => {
        expect(togglePermission(['a.b'], 'records.view', true)).toEqual(['a.b', 'records.view']);
        expect(toggleGroup(['a.b', 'records.view'], group, true)).toEqual([
            'a.b',
            'records.edit',
            'records.view',
        ]);
        expect(toggleGroup(['a.b', 'records.view'], group, false)).toEqual(['a.b']);
    });

    it('reports changed cells per column', () => {
        const changes = changedCells(
            { r1: ['records.view'], r2: [] },
            { r1: ['records.edit'], r2: [] },
        );
        expect([...changes].sort()).toEqual(['r1:records.edit', 'r1:records.view']);
    });

    it('filters by group or permission label', () => {
        expect(filterGroups([group], 'edit')[0].permissions).toHaveLength(1);
        expect(filterGroups([group], 'records')[0].permissions).toHaveLength(2);
        expect(filterGroups([group], 'zzz')).toHaveLength(0);
    });
});
