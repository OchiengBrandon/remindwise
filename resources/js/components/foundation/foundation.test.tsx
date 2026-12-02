import { describe, expect, it } from 'vitest';
import { hueFor, initials } from './display';
import { sparklinePath } from './stat-card';
import { activeTabFrom } from './url-tabs';

describe('display helpers', () => {
    it('builds initials and stable hues', () => {
        expect(initials('Wanjiru Kamau')).toBe('WK');
        expect(initials('Otieno')).toBe('O');
        expect(initials('  ')).toBe('?');
        expect(hueFor('Jane')).toBe(hueFor('Jane'));
        expect(hueFor('Jane')).toBeLessThan(360);
    });

    it('draws sparklines across the box', () => {
        expect(sparklinePath([1])).toBe('');
        expect(sparklinePath([0, 10])).toBe('M0.00,26.00 L100.00,2.00');
    });

    it('reads the active tab from the query string', () => {
        const tabs = [{ value: 'overview' }, { value: 'messages' }];
        expect(activeTabFrom('?tab=messages', tabs)).toBe('messages');
        expect(activeTabFrom('?tab=nope', tabs)).toBe('overview');
        expect(activeTabFrom('', tabs)).toBe('overview');
    });
});
