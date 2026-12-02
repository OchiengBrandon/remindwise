import { describe, expect, it } from 'vitest';
import { contrastRatio, normaliseHex, readableOn } from './color';
import {
    fromIsoDate,
    parseRelativeDate,
    presetRange,
    timeOptions,
    timeToMinutes,
    toIsoDate,
    formatTime,
} from './dates';
import { humanizeDuration, parseIsoDuration, toIsoDuration } from './duration';
import { isValidEmail, suggestEmail } from './email-typo';
import { formatBytes, matchesAccept } from './files';
import { parseLocaleNumber, stepValue } from './number';
import { flagEmoji, formatAsYouType, networkFor, toE164 } from './phone';

describe('number', () => {
    it('parses locale numbers', () => {
        expect(parseLocaleNumber('1,250.5', 'en')).toBe(1250.5);
        expect(parseLocaleNumber('1.250,5', 'de')).toBe(1250.5);
        expect(parseLocaleNumber('abc', 'en')).toBeNull();
        expect(parseLocaleNumber('', 'en')).toBeNull();
    });
    it('steps without float drift and within bounds', () => {
        expect(stepValue(0.2, 0.1, 1)).toBe(0.3);
        expect(stepValue(9, 5, 1, { max: 10 })).toBe(10);
        expect(stepValue(null, 1, -1, { min: 0 })).toBe(0);
    });
});

describe('duration', () => {
    it('round-trips ISO 8601', () => {
        expect(parseIsoDuration('P2DT3H')).toEqual({ days: 2, hours: 3, minutes: 0 });
        expect(parseIsoDuration('PT90M')).toEqual({ days: 0, hours: 1, minutes: 30 });
        expect(parseIsoDuration('P1W')).toEqual({ days: 7, hours: 0, minutes: 0 });
        expect(parseIsoDuration('nope')).toBeNull();
        expect(toIsoDuration({ days: 2, hours: 3, minutes: 0 })).toBe('P2DT3H');
        expect(toIsoDuration({ days: 0, hours: 0, minutes: 0 })).toBe('PT0M');
        expect(toIsoDuration({ days: 0, hours: 0, minutes: 75 })).toBe('PT1H15M');
    });
    it('humanizes', () => {
        expect(humanizeDuration({ days: 2, hours: 3, minutes: 0 }, 'en')).toBe('2 days 3 hours');
    });
});

describe('email', () => {
    it('suggests typo fixes', () => {
        expect(suggestEmail('jane@gmial.com')).toBe('jane@gmail.com');
        expect(suggestEmail('jane@gmail.com')).toBeNull();
        expect(suggestEmail('jane@clinic.co.ke')).toBeNull();
        expect(isValidEmail('a@b.co')).toBe(true);
        expect(isValidEmail('a@b')).toBe(false);
    });
});

describe('phone', () => {
    const prefixes = [
        { country: 'KE', network_key: 'safaricom', network_name: 'Safaricom', prefix: '2547' },
        { country: 'KE', network_key: 'airtel', network_name: 'Airtel', prefix: '25473' },
    ];
    it('normalises to E.164 and finds the network by longest prefix', () => {
        expect(toE164('0712 345 678', 'KE')).toBe('+254712345678');
        expect(toE164('12', 'KE')).toBeNull();
        expect(networkFor('+254733000000', prefixes)?.network_key).toBe('airtel');
        expect(networkFor('+254712345678', prefixes)?.network_key).toBe('safaricom');
        expect(formatAsYouType('0712345678', 'KE')).toBe('0712 345678');
        expect(flagEmoji('KE')).toBe('🇰🇪');
    });
});

describe('dates', () => {
    const now = new Date(2026, 11, 2, 10, 0);
    it('parses relative dates', () => {
        expect(toIsoDate(parseRelativeDate('+2d', now)!)).toBe('2026-12-04');
        expect(toIsoDate(parseRelativeDate('tomorrow', now)!)).toBe('2026-12-03');
        expect(toIsoDate(parseRelativeDate('next mon', now)!)).toBe('2026-12-07');
        expect(parseRelativeDate('soon', now)).toBeNull();
    });
    it('builds presets and time lists', () => {
        const r = presetRange('this_month', now);
        expect(toIsoDate(r.from)).toBe('2026-12-01');
        expect(toIsoDate(r.to)).toBe('2026-12-31');
        expect(timeOptions(30)).toHaveLength(48);
        expect(timeToMinutes('08:30')).toBe(510);
        expect(timeToMinutes('25:00')).toBeNull();
        expect(fromIsoDate('2026-02-29')).not.toBeNull();
        expect(formatTime('14:05', 'en', true)).toBe('2:05 PM');
    });
});

describe('colour + files', () => {
    it('checks contrast', () => {
        expect(normaliseHex('#abc')).toBe('#aabbcc');
        expect(contrastRatio('#000000', '#ffffff')).toBeCloseTo(21, 0);
        expect(readableOn('#fde047')).toMatchObject({ text: '#000000', passes: true });
    });
    it('checks accept rules and formats sizes', () => {
        expect(matchesAccept({ name: 'a.CSV', type: 'text/csv' }, '.csv,.xlsx')).toBe(true);
        expect(matchesAccept({ name: 'a.png', type: 'image/png' }, 'image/*')).toBe(true);
        expect(matchesAccept({ name: 'a.exe', type: 'application/x-msdownload' }, 'image/*')).toBe(
            false,
        );
        expect(formatBytes(1536, 'en')).toBe('1.5 kB');
    });
});
