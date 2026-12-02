/** Suggests a fix for common email domain typos ("gmial.com" → "gmail.com"). */
const KNOWN_DOMAINS = [
    'gmail.com',
    'yahoo.com',
    'outlook.com',
    'hotmail.com',
    'icloud.com',
    'live.com',
    'ymail.com',
    'aol.com',
    'protonmail.com',
];

function distance(a: string, b: string): number {
    const dp = Array.from({ length: a.length + 1 }, (_, i) => [
        i,
        ...Array<number>(b.length).fill(0),
    ]);
    for (let j = 1; j <= b.length; j++) dp[0][j] = j;
    for (let i = 1; i <= a.length; i++) {
        for (let j = 1; j <= b.length; j++) {
            const cost = a[i - 1] === b[j - 1] ? 0 : 1;
            dp[i][j] = Math.min(dp[i - 1][j] + 1, dp[i][j - 1] + 1, dp[i - 1][j - 1] + cost);
            if (i > 1 && j > 1 && a[i - 1] === b[j - 2] && a[i - 2] === b[j - 1])
                dp[i][j] = Math.min(dp[i][j], dp[i - 2][j - 2] + 1);
        }
    }
    return dp[a.length][b.length];
}

export function isValidEmail(value: string): boolean {
    return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(value.trim());
}

export function suggestEmail(value: string, domains: string[] = KNOWN_DOMAINS): string | null {
    const at = value.lastIndexOf('@');
    if (at < 1) return null;
    const local = value.slice(0, at);
    const domain = value
        .slice(at + 1)
        .trim()
        .toLowerCase();
    if (domain === '' || domains.includes(domain)) return null;
    let best: { domain: string; score: number } | null = null;
    for (const candidate of domains) {
        const score = distance(domain, candidate);
        if (score > 0 && score <= 2 && (best === null || score < best.score))
            best = { domain: candidate, score };
    }
    return best ? `${local}@${best.domain}` : null;
}
