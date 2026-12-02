import { beforeEach, describe, expect, it } from 'vitest';
import { eventCombo } from '@/hooks/use-hotkeys';
import { moveFavourite, readFavourites, toggleFavourite, writeFavourites } from './navigation';

describe('favourites', () => {
    beforeEach(() => window.localStorage.clear());

    it('toggles, reorders and persists', () => {
        expect(toggleFavourite(['a'], 'b')).toEqual(['a', 'b']);
        expect(toggleFavourite(['a', 'b'], 'a')).toEqual(['b']);
        expect(moveFavourite(['a', 'b', 'c'], 'c', 0)).toEqual(['c', 'a', 'b']);
        writeFavourites(['users']);
        expect(readFavourites()).toEqual(['users']);
    });

    it('survives corrupt storage', () => {
        window.localStorage.setItem('rw.sidebar.favourites', '{oops');
        expect(readFavourites()).toEqual([]);
    });
});

describe('eventCombo', () => {
    it('normalises modifiers', () => {
        expect(
            eventCombo({ key: 'k', metaKey: true, ctrlKey: false, shiftKey: false, altKey: false }),
        ).toBe('mod+k');
        expect(
            eventCombo({ key: 'K', metaKey: false, ctrlKey: true, shiftKey: true, altKey: false }),
        ).toBe('mod+k');
        expect(
            eventCombo({
                key: 'g',
                metaKey: false,
                ctrlKey: false,
                shiftKey: false,
                altKey: false,
            }),
        ).toBe('g');
    });
});
