/** Hex colour helpers for ColorPicker (WCAG contrast warnings). */
export function normaliseHex(value: string): string | null {
    const v = value.trim().replace(/^#/, '');
    if (/^[0-9a-f]{3}$/i.test(v))
        return `#${v
            .split('')
            .map((c) => c + c)
            .join('')}`.toLowerCase();
    if (/^[0-9a-f]{6}$/i.test(v)) return `#${v}`.toLowerCase();
    return null;
}

function channel(c: number): number {
    const s = c / 255;
    return s <= 0.04045 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
}

export function luminance(hex: string): number {
    const n = normaliseHex(hex);
    if (!n) return 0;
    const [r, g, b] = [1, 3, 5].map((i) => parseInt(n.slice(i, i + 2), 16));
    return 0.2126 * channel(r) + 0.7152 * channel(g) + 0.0722 * channel(b);
}

export function contrastRatio(a: string, b: string): number {
    const [l1, l2] = [luminance(a), luminance(b)].sort((x, y) => y - x);
    return (l1 + 0.05) / (l2 + 0.05);
}

/** Best of white/black text on the colour, and whether it meets WCAG AA (4.5). */
export function readableOn(hex: string): {
    text: '#ffffff' | '#000000';
    ratio: number;
    passes: boolean;
} {
    const white = contrastRatio(hex, '#ffffff');
    const black = contrastRatio(hex, '#000000');
    const text = white >= black ? '#ffffff' : '#000000';
    const ratio = Math.max(white, black);
    return { text, ratio, passes: ratio >= 4.5 };
}
