/** Minor-unit money formatting (digits from Intl, never hardcoded). */
export function minorDigits(currency: string): number {
    return (
        new Intl.NumberFormat('en', { style: 'currency', currency }).resolvedOptions()
            .maximumFractionDigits ?? 2
    );
}

export function formatMinor(amountMinor: number, currency: string, locale = 'en'): string {
    const digits = minorDigits(currency);
    return new Intl.NumberFormat(locale, { style: 'currency', currency }).format(
        amountMinor / 10 ** digits,
    );
}
