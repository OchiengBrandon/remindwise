/** Client-side file checks for FileDropzone (the server validates again). */
export function matchesAccept(
    file: { name: string; type: string },
    accept: string | undefined,
): boolean {
    if (!accept) return true;
    const rules = accept
        .split(',')
        .map((r) => r.trim().toLowerCase())
        .filter(Boolean);
    const name = file.name.toLowerCase();
    const type = file.type.toLowerCase();
    return rules.some((rule) =>
        rule.startsWith('.')
            ? name.endsWith(rule)
            : rule.endsWith('/*')
              ? type.startsWith(rule.slice(0, -1))
              : type === rule,
    );
}

export function formatBytes(bytes: number, locale: string): string {
    const units = ['byte', 'kilobyte', 'megabyte', 'gigabyte'] as const;
    let value = bytes;
    let unit = 0;
    while (value >= 1024 && unit < units.length - 1) {
        value /= 1024;
        unit++;
    }
    return new Intl.NumberFormat(locale, {
        style: 'unit',
        unit: units[unit],
        unitDisplay: 'short',
        maximumFractionDigits: unit === 0 ? 0 : 1,
    }).format(value);
}
