import { describe, expect, it } from 'vitest';
import { analyseSms } from './segments';

describe('analyseSms', () => {
    it('matches the server calculator at the boundaries', () => {
        expect(analyseSms('a'.repeat(160)).segments).toBe(1);
        expect(analyseSms('a'.repeat(161)).segments).toBe(2);
        expect(analyseSms('€'.repeat(81)).segments).toBe(2);
        expect(analyseSms('Habari 😊').encoding).toBe('UCS2');
        expect(analyseSms('x'.repeat(71) + '😊').segments).toBe(2);
    });
});
