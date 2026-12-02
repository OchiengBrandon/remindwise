import { describe, expect, it } from 'vitest';
import { parsePrefix } from './command-palette';
import { clampPane } from './split-view';

describe('command palette prefixes', () => {
    it('detects scopes', () => {
        expect(parsePrefix('> new')).toEqual({ scope: 'actions', term: 'new' });
        expect(parsePrefix('@jane')).toEqual({ scope: 'people', term: 'jane' });
        expect(parsePrefix('#SO-2026')).toEqual({ scope: 'records', term: 'SO-2026' });
        expect(parsePrefix('  westlands ')).toEqual({ scope: 'all', term: 'westlands' });
    });
});

describe('split view', () => {
    it('clamps pane sizes', () => {
        expect(clampPane(5)).toBe(20);
        expect(clampPane(90)).toBe(70);
        expect(clampPane(40)).toBe(40);
    });
});
