import { describe, expect, it } from 'vitest';
import { formatMinor, minorDigits } from './money';

describe('money', () => {
    it('uses the currency minor digits', () => {
        expect(minorDigits('KES')).toBe(2);
        expect(minorDigits('JPY')).toBe(0);
    });

    it('formats minor units', () => {
        expect(formatMinor(450000, 'KES', 'en-KE')).toContain('4,500.00');
        expect(formatMinor(1500, 'JPY', 'en')).toContain('1,500');
    });
});
