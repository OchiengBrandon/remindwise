/** ISO 8601 durations (PnDTnHnM subset used by settings, waits and SLAs) ⇄ parts. */
export type DurationParts = { days: number; hours: number; minutes: number };

export const DURATION_UNITS = ['days', 'hours', 'minutes'] as const;

const ISO = /^P(?:(\d+)W)?(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?)?$/;

export function parseIsoDuration(iso: string | null | undefined): DurationParts | null {
    if (!iso) return null;
    const m = ISO.exec(iso.trim().toUpperCase());
    if (!m || iso.trim().toUpperCase() === 'P' || iso.trim().toUpperCase() === 'PT') return null;
    const [, w, d, h, min, s] = m;
    const totalMinutes =
        (Number(w ?? 0) * 7 + Number(d ?? 0)) * 1440 +
        Number(h ?? 0) * 60 +
        Number(min ?? 0) +
        Math.floor(Number(s ?? 0) / 60);
    return normalise(totalMinutes);
}

export function normalise(totalMinutes: number): DurationParts {
    const days = Math.floor(totalMinutes / 1440);
    const hours = Math.floor((totalMinutes % 1440) / 60);
    return { days, hours, minutes: totalMinutes % 60 };
}

export function toMinutes(parts: DurationParts): number {
    return parts.days * 1440 + parts.hours * 60 + parts.minutes;
}

export function toIsoDuration(parts: DurationParts): string {
    const { days, hours, minutes } = normalise(Math.max(0, toMinutes(parts)));
    const date = days > 0 ? `${days}D` : '';
    const time =
        hours > 0 || minutes > 0
            ? `T${hours > 0 ? `${hours}H` : ''}${minutes > 0 ? `${minutes}M` : ''}`
            : '';
    return date === '' && time === '' ? 'PT0M' : `P${date}${time}`;
}

/** "2 days 3 hours" in the user's locale. */
export function humanizeDuration(parts: DurationParts, locale: string): string {
    const pieces = DURATION_UNITS.filter((u) => parts[u] > 0).map((unit) =>
        new Intl.NumberFormat(locale, {
            style: 'unit',
            unit: unit.slice(0, -1),
            unitDisplay: 'long',
        }).format(parts[unit]),
    );
    if (pieces.length === 0) {
        return new Intl.NumberFormat(locale, {
            style: 'unit',
            unit: 'minute',
            unitDisplay: 'long',
        }).format(0);
    }
    return new Intl.ListFormat(locale, { style: 'narrow', type: 'unit' }).format(pieces);
}
