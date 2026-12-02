/** Client-side twin of SegmentCalculator (spec 06 §3) for the live meter; the server stays authoritative. */
const GSM_BASIC =
    '@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà';
const GSM_EXTENDED = '^{}\\[~]|€\f';

export type SegmentInfo = {
    encoding: 'GSM' | 'UCS2';
    length: number;
    segments: number;
    perSegment: number;
    remaining: number;
    offending: string[];
};

export function analyseSms(text: string): SegmentInfo {
    const chars = Array.from(text);
    const offending = new Set<string>();
    let length = 0;
    for (const c of chars) {
        if (GSM_BASIC.includes(c)) length += 1;
        else if (GSM_EXTENDED.includes(c)) length += 2;
        else offending.add(c);
    }
    let single = 160;
    let multi = 153;
    let encoding: 'GSM' | 'UCS2' = 'GSM';
    if (offending.size > 0) {
        length = chars.length;
        single = 70;
        multi = 67;
        encoding = 'UCS2';
    }
    const segments = Math.max(1, length <= single ? 1 : Math.ceil(length / multi));
    const perSegment = segments === 1 ? single : multi;
    return {
        encoding,
        length,
        segments,
        perSegment,
        remaining: perSegment * segments - length,
        offending: [...offending],
    };
}
