/** Locale-aware number parsing/formatting for NumberInput and MoneyInput. */
export function separators(locale: string): { group: string; decimal: string } {
    const parts = new Intl.NumberFormat(locale).formatToParts(12345.6);
    return {
        group: parts.find((p) => p.type === 'group')?.value ?? ',',
        decimal: parts.find((p) => p.type === 'decimal')?.value ?? '.',
    };
}

/** Parses user input like "1,250.5" (or "1.250,5" in de) into a number; null when empty/invalid. */
export function parseLocaleNumber(raw: string, locale: string): number | null {
    const { group, decimal } = separators(locale);
    const cleaned = raw
        .trim()
        .replaceAll(group, '')
        .replaceAll(' ', '')
        .replaceAll(' ', '')
        .replace(decimal, '.');
    if (cleaned === '' || cleaned === '-' || !/^-?\d*\.?\d*$/.test(cleaned)) return null;
    const value = Number(cleaned);
    return Number.isFinite(value) ? value : null;
}

export function clamp(value: number, min?: number, max?: number): number {
    let v = value;
    if (min !== undefined) v = Math.max(min, v);
    if (max !== undefined) v = Math.min(max, v);
    return v;
}

export function roundTo(value: number, decimals: number): number {
    const f = 10 ** decimals;
    return Math.round(value * f) / f;
}

export function formatLocaleNumber(value: number, locale: string, decimals?: number): string {
    return new Intl.NumberFormat(
        locale,
        decimals === undefined
            ? {}
            : { minimumFractionDigits: decimals, maximumFractionDigits: decimals },
    ).format(value);
}

/** Next value after a step, respecting bounds and decimal places (avoids 0.1 + 0.2 drift). */
export function stepValue(
    current: number | null,
    step: number,
    direction: 1 | -1,
    opts: { min?: number; max?: number; decimals?: number } = {},
): number {
    const base = current ?? opts.min ?? 0;
    const decimals = opts.decimals ?? String(step).split('.')[1]?.length ?? 0;
    return clamp(roundTo(base + step * direction, decimals), opts.min, opts.max);
}
