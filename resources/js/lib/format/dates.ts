import {
    addDays,
    addMonths,
    addWeeks,
    endOfMonth,
    nextDay,
    startOfDay,
    startOfMonth,
} from 'date-fns';
import type { Day } from 'date-fns';

/** Parses relative inputs: "today", "tomorrow", "+2d", "-1w", "+3m", "next mon". Null when not relative. */
export function parseRelativeDate(input: string, now: Date = new Date()): Date | null {
    const text = input.trim().toLowerCase();
    const base = startOfDay(now);
    if (text === 'today') return base;
    if (text === 'tomorrow') return addDays(base, 1);
    if (text === 'yesterday') return addDays(base, -1);

    const rel = /^([+-])\s*(\d+)\s*([dwm])$/.exec(text);
    if (rel) {
        const n = Number(rel[2]) * (rel[1] === '-' ? -1 : 1);
        return rel[3] === 'd'
            ? addDays(base, n)
            : rel[3] === 'w'
              ? addWeeks(base, n)
              : addMonths(base, n);
    }

    const days = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'];
    const next = /^next\s+([a-z]{3})/.exec(text);
    if (next) {
        const index = days.indexOf(next[1]);
        if (index >= 0) return nextDay(base, index as Day);
    }

    return null;
}

export type DateRange = { from: Date; to: Date };
export type RangePreset = 'today' | 'next_7_days' | 'last_7_days' | 'this_month' | 'next_30_days';

export function presetRange(preset: RangePreset, now: Date = new Date()): DateRange {
    const today = startOfDay(now);
    switch (preset) {
        case 'today':
            return { from: today, to: today };
        case 'next_7_days':
            return { from: today, to: addDays(today, 6) };
        case 'last_7_days':
            return { from: addDays(today, -6), to: today };
        case 'this_month':
            return { from: startOfMonth(today), to: startOfDay(endOfMonth(today)) };
        case 'next_30_days':
            return { from: today, to: addDays(today, 29) };
    }
}

/** YYYY-MM-DD in local time (the format stored in forms). */
export function toIsoDate(date: Date): string {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

export function fromIsoDate(value: string | null | undefined): Date | null {
    if (!value || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return null;
    const [y, m, d] = value.split('-').map(Number);
    return new Date(y, m - 1, d);
}

/** "HH:mm" ⇄ minutes since midnight. */
export function timeToMinutes(value: string): number | null {
    const m = /^([01]?\d|2[0-3]):([0-5]\d)$/.exec(value.trim());
    return m ? Number(m[1]) * 60 + Number(m[2]) : null;
}

export function minutesToTime(minutes: number): string {
    const h = Math.floor(minutes / 60) % 24;
    return `${String(h).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;
}

export function timeOptions(stepMinutes: number): string[] {
    const out: string[] = [];
    for (let m = 0; m < 1440; m += Math.max(1, stepMinutes)) out.push(minutesToTime(m));
    return out;
}

export function formatTime(value: string, locale: string, hour12: boolean): string {
    const minutes = timeToMinutes(value);
    if (minutes === null) return value;
    const d = new Date(2000, 0, 1, Math.floor(minutes / 60), minutes % 60);
    return new Intl.DateTimeFormat(locale, { hour: 'numeric', minute: '2-digit', hour12 }).format(
        d,
    );
}
