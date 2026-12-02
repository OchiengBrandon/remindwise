import { usePage } from '@inertiajs/react';

export type Translations = Record<string, string>;

/**
 * Translate a UI chrome string (lang/*.json). `:name` placeholders are replaced.
 * Domain words (Patient, Booking…) never go through here — use terminology instead.
 */
export function translate(
    dictionary: Translations,
    key: string,
    replacements: Record<string, string | number> = {},
): string {
    let text = dictionary[key] ?? key;

    for (const [name, value] of Object.entries(replacements)) {
        text = text.replaceAll(`:${name}`, String(value));
    }

    return text;
}

export function useTrans(): (
    key: string,
    replacements?: Record<string, string | number>,
) => string {
    const { translations } = usePage().props;

    return (key, replacements) => translate(translations ?? {}, key, replacements);
}
