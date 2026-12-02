import type { CountryCode } from 'libphonenumber-js';
import { AsYouType, isValidPhoneNumber, parsePhoneNumberFromString } from 'libphonenumber-js';

export type NetworkPrefix = {
    country: string;
    network_key: string;
    network_name: string;
    prefix: string;
};

/** Formats while typing in the default country's style. */
export function formatAsYouType(raw: string, country: CountryCode): string {
    return new AsYouType(country).input(raw);
}

/** Normalises pasted/typed numbers to E.164 (+2547…) or null when not a valid number. */
export function toE164(raw: string, country: CountryCode): string | null {
    const parsed = parsePhoneNumberFromString(raw.replace(/[^\d+]/g, ''), country);
    return parsed && parsed.isValid() ? parsed.number : null;
}

export function isValidPhone(raw: string, country: CountryCode): boolean {
    try {
        return isValidPhoneNumber(raw, country);
    } catch {
        return false;
    }
}

/** Longest matching prefix wins (prefix data comes from the network_prefixes table). */
export function networkFor(e164: string | null, prefixes: NetworkPrefix[]): NetworkPrefix | null {
    if (!e164) return null;
    const digits = e164.replace(/^\+/, '');
    let best: NetworkPrefix | null = null;
    for (const p of prefixes) {
        const prefix = p.prefix.replace(/^\+/, '');
        if (
            digits.startsWith(prefix) &&
            (best === null || prefix.length > best.prefix.replace(/^\+/, '').length)
        )
            best = p;
    }
    return best;
}

export function flagEmoji(country: string): string {
    return country
        .toUpperCase()
        .replace(/./g, (c) => String.fromCodePoint(127397 + c.charCodeAt(0)));
}
