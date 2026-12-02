import { describe, expect, it } from 'vitest';
import { formatLastActive } from './browser-sessions';

describe('formatLastActive', () => {
    const now = new Date('2026-12-02T12:00:00Z');

    it('uses the largest sensible unit', () => {
        expect(formatLastActive('2026-12-02T11:55:00Z', 'en', now)).toBe('5 minutes ago');
        expect(formatLastActive('2026-12-02T09:00:00Z', 'en', now)).toBe('3 hours ago');
        expect(formatLastActive('2026-11-30T12:00:00Z', 'en', now)).toBe('2 days ago');
    });

    it('says now for very recent activity', () => {
        expect(formatLastActive('2026-12-02T11:59:50Z', 'en', now)).toBe('now');
    });
});
