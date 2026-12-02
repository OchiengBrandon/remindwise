import { describe, expect, it } from 'vitest';
import { translate } from './i18n';

describe('translate', () => {
    it('returns the translation or the key itself', () => {
        expect(translate({ Open: 'Fungua' }, 'Open')).toBe('Fungua');
        expect(translate({}, 'Open')).toBe('Open');
    });

    it('replaces :placeholders', () => {
        expect(translate({ 'Hi :name': 'Habari :name' }, 'Hi :name', { name: 'Wanjiru' })).toBe(
            'Habari Wanjiru',
        );
    });
});
