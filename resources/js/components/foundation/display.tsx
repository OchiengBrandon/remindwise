import { usePage } from '@inertiajs/react';
import { Check, Copy, Eye, EyeOff } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Avatar as AvatarRoot, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { formatLastActive } from '@/components/browser-sessions';
import { formatMinor } from '@/lib/money';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/** Deterministic hue from a string, so a person keeps the same avatar colour everywhere. */
export function hueFor(seed: string): number {
    let hash = 0;
    for (const ch of seed) hash = (hash * 31 + ch.charCodeAt(0)) >>> 0;
    return hash % 360;
}

export function initials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) return '?';
    return (
        (parts[0][0] ?? '') + (parts.length > 1 ? (parts[parts.length - 1][0] ?? '') : '')
    ).toUpperCase();
}

export function Avatar({
    name,
    src,
    size = 'md',
    className,
}: {
    name: string;
    src?: string | null;
    size?: 'sm' | 'md' | 'lg';
    className?: string;
}) {
    const hue = hueFor(name);
    const dims = { sm: 'size-6 text-[10px]', md: 'size-8 text-xs', lg: 'size-12 text-base' }[size];
    return (
        <AvatarRoot className={cn(dims, className)}>
            {src && <AvatarImage src={src} alt={name} loading="lazy" />}
            <AvatarFallback
                className="font-semibold"
                style={{
                    backgroundColor: `oklch(0.9 0.06 ${hue})`,
                    color: `oklch(0.35 0.1 ${hue})`,
                }}
            >
                {initials(name)}
            </AvatarFallback>
        </AvatarRoot>
    );
}

export function AvatarGroup({
    people,
    max = 4,
    size = 'sm',
}: {
    people: { name: string; src?: string | null }[];
    max?: number;
    size?: 'sm' | 'md';
}) {
    const shown = people.slice(0, max);
    const rest = people.length - shown.length;
    return (
        <div className="flex -space-x-2">
            {shown.map((p) => (
                <Avatar
                    key={p.name}
                    name={p.name}
                    src={p.src}
                    size={size}
                    className="ring-2 ring-background"
                />
            ))}
            {rest > 0 && (
                <span
                    className={cn(
                        'inline-flex items-center justify-center rounded-full bg-muted font-medium ring-2 ring-background',
                        size === 'sm' ? 'size-6 text-[10px]' : 'size-8 text-xs',
                    )}
                >
                    +{rest}
                </span>
            )}
        </div>
    );
}

/** Status/stage pill: colour from data, always with text (+ optional icon) — never colour alone. */
export function StatusPill({
    label,
    color,
    icon,
    className,
}: {
    label: string;
    color?: string | null;
    icon?: React.ReactNode;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-xs font-medium whitespace-nowrap',
                className,
            )}
            style={color ? { borderColor: color, color } : undefined}
        >
            {icon ?? (
                <span
                    className="size-1.5 rounded-full"
                    style={{ backgroundColor: color ?? 'currentColor' }}
                    aria-hidden
                />
            )}
            {label}
        </span>
    );
}

export function Kbd({ children }: { children: React.ReactNode }) {
    return (
        <kbd className="inline-flex h-5 min-w-5 items-center justify-center rounded border bg-muted px-1 font-mono text-[10px] text-muted-foreground">
            {children}
        </kbd>
    );
}

export function CopyButton({ value, label }: { value: string; label?: string }) {
    const __ = useTrans();
    const [copied, setCopied] = useState(false);
    useEffect(() => {
        if (!copied) return;
        const t = window.setTimeout(() => setCopied(false), 1500);
        return () => window.clearTimeout(t);
    }, [copied]);

    return (
        <button
            type="button"
            className="inline-flex size-7 items-center justify-center rounded text-muted-foreground hover:bg-accent hover:text-foreground"
            aria-label={copied ? __('Copied') : (label ?? __('Copy'))}
            onClick={() => navigator.clipboard?.writeText(value).then(() => setCopied(true))}
        >
            {copied ? <Check className="size-4 text-success" /> : <Copy className="size-4" />}
        </button>
    );
}

/** "in 2 days" with the exact time in a tooltip; refreshes every minute. */
export function RelativeTime({ value }: { value: string }) {
    const { locale, tenant } = usePage().props;
    const [, tick] = useState(0);
    useEffect(() => {
        const t = window.setInterval(() => tick((n) => n + 1), 60_000);
        return () => window.clearInterval(t);
    }, []);
    const exact = new Intl.DateTimeFormat(locale, {
        dateStyle: 'full',
        timeStyle: 'short',
        timeZone: tenant?.timezone,
    }).format(new Date(value));

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <time dateTime={value} className="cursor-default">
                    {formatLastActive(value, locale)}
                </time>
            </TooltipTrigger>
            <TooltipContent>{exact}</TooltipContent>
        </Tooltip>
    );
}

export function Money({
    minor,
    currency,
    className,
}: {
    minor: number;
    currency: string;
    className?: string;
}) {
    const { locale } = usePage().props;
    return (
        <span className={cn('tabular-nums', className)}>
            {formatMinor(minor, currency, locale)}
        </span>
    );
}

export function PhoneText({ e164 }: { e164: string }) {
    return (
        <a href={`tel:${e164}`} className="tabular-nums hover:underline">
            {e164}
        </a>
    );
}

/**
 * Masked secret/PII with reveal. Reveal is only offered when `canReveal`; `onReveal` must fetch the
 * value from the server (which authorises and audits the access) and resolve with it.
 */
export function MaskedText({
    masked,
    canReveal,
    onReveal,
}: {
    masked: string;
    canReveal: boolean;
    onReveal?: () => Promise<string>;
}) {
    const __ = useTrans();
    const [revealed, setRevealed] = useState<string | null>(null);
    const [loading, setLoading] = useState(false);

    return (
        <span className="inline-flex items-center gap-1 font-mono">
            {revealed ?? masked}
            {canReveal && onReveal && (
                <button
                    type="button"
                    disabled={loading}
                    className="rounded p-0.5 text-muted-foreground hover:text-foreground"
                    aria-label={revealed ? __('Hide') : __('Reveal')}
                    onClick={() => {
                        if (revealed) return setRevealed(null);
                        setLoading(true);
                        onReveal()
                            .then(setRevealed)
                            .finally(() => setLoading(false));
                    }}
                >
                    {revealed ? <EyeOff className="size-3.5" /> : <Eye className="size-3.5" />}
                </button>
            )}
        </span>
    );
}
