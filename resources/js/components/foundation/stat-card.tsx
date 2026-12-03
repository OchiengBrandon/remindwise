import { ArrowDownRight, ArrowUpRight, Minus } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Skeleton } from '@/components/ui/skeleton';
import { useTrans } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/** SVG path for a sparkline in a 100×28 box. */
export function sparklinePath(values: number[]): string {
    if (values.length < 2) return '';
    const min = Math.min(...values);
    const max = Math.max(...values);
    const span = max - min || 1;
    return values
        .map(
            (v, i) =>
                `${i === 0 ? 'M' : 'L'}${((i / (values.length - 1)) * 100).toFixed(2)},${(26 - ((v - min) / span) * 24).toFixed(2)}`,
        )
        .join(' ');
}

/** Closed area under the sparkline (same box), for the soft fill. */
export function sparklineArea(values: number[]): string {
    const line = sparklinePath(values);
    return line === '' ? '' : `${line} L100,28 L0,28 Z`;
}

export function Sparkline({ values, className }: { values: number[]; className?: string }) {
    const path = sparklinePath(values);
    if (path === '') return null;
    return (
        <svg
            viewBox="0 0 100 28"
            preserveAspectRatio="none"
            className={cn('h-10 w-28 text-primary', className)}
            aria-hidden
        >
            <path d={sparklineArea(values)} fill="currentColor" opacity="0.15" />
            <path
                d={path}
                fill="none"
                stroke="currentColor"
                strokeWidth="2"
                vectorEffect="non-scaling-stroke"
                strokeLinejoin="round"
                strokeLinecap="round"
            />
        </svg>
    );
}

const tones = {
    primary: 'bg-primary/10 text-primary',
    success: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
    warning: 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
    info: 'bg-violet-500/10 text-violet-600 dark:text-violet-400',
} as const;

/**
 * KPI tile: value, label, delta vs previous period (semantic: `higherIsBetter` decides green/red),
 * sparkline and loading skeleton (spec 23 §1).
 */
export function StatCard({
    label,
    value,
    delta,
    higherIsBetter = true,
    sparkline,
    loading = false,
    hint,
    icon: Icon_,
    tone = 'primary',
    highlight = false,
}: {
    label: string;
    value: React.ReactNode;
    delta?: number | null;
    higherIsBetter?: boolean;
    sparkline?: number[];
    loading?: boolean;
    hint?: string;
    /** Optional icon chip in the tile corner. */
    icon?: LucideIcon;
    tone?: keyof typeof tones;
    /** Brand-filled tile for the headline figure. */
    highlight?: boolean;
}) {
    const __ = useTrans();

    if (loading) {
        return (
            <div className="grid gap-2 rounded-3xl bg-card p-5" aria-busy>
                <Skeleton className="h-3 w-24" />
                <Skeleton className="h-7 w-20" />
                <Skeleton className="h-3 w-16" />
            </div>
        );
    }

    const direction = delta === undefined || delta === null || delta === 0 ? 0 : delta > 0 ? 1 : -1;
    const good = direction === 0 ? null : direction > 0 === higherIsBetter;
    const Icon = direction > 0 ? ArrowUpRight : direction < 0 ? ArrowDownRight : Minus;

    return (
        <div
            className={cn(
                'group flex h-full flex-col gap-3 rounded-3xl p-5 transition hover:-translate-y-0.5',
                highlight
                    ? 'bg-primary text-primary-foreground'
                    : 'border border-border/70 bg-card dark:border-transparent',
            )}
            title={hint}
        >
            <div className="flex items-start justify-between gap-2">
                <p
                    className={cn(
                        'text-xs font-semibold tracking-wider uppercase',
                        highlight ? 'text-primary-foreground/70' : 'text-muted-foreground',
                    )}
                >
                    {label}
                </p>
                {Icon_ && (
                    <span
                        className={cn(
                            'flex size-10 shrink-0 items-center justify-center rounded-full',
                            highlight ? 'bg-primary-foreground text-primary' : tones[tone],
                        )}
                    >
                        <Icon_ className="size-[18px]" aria-hidden />
                    </span>
                )}
            </div>
            <div className="mt-auto flex items-end justify-between gap-2">
                <p className="font-display text-4xl leading-none tabular-nums md:text-5xl">
                    {value}
                </p>
                {sparkline && (
                    <Sparkline
                        values={sparkline}
                        className={highlight ? 'text-primary-foreground' : undefined}
                    />
                )}
            </div>
            {delta !== undefined && delta !== null && (
                <p className="flex flex-wrap items-center gap-1.5 text-xs">
                    <span
                        className={cn(
                            'inline-flex items-center gap-0.5 rounded-full px-2 py-0.5 font-semibold',
                            highlight
                                ? 'bg-primary-foreground text-primary'
                                : good === true
                                  ? 'bg-success/15 text-success'
                                  : good === false
                                    ? 'bg-destructive/15 text-destructive-foreground'
                                    : 'bg-muted text-muted-foreground',
                        )}
                    >
                        <Icon className="size-3.5" aria-hidden />
                        {`${delta > 0 ? '+' : ''}${delta.toFixed(1)}%`}
                        <span className="sr-only">
                            {good === null
                                ? __('No change')
                                : good
                                  ? __('Improving')
                                  : __('Worsening')}
                        </span>
                    </span>
                    <span
                        className={
                            highlight ? 'text-primary-foreground/70' : 'text-muted-foreground'
                        }
                    >
                        {__('vs previous period')}
                    </span>
                </p>
            )}
            {hint && (
                <p
                    className={cn(
                        'truncate text-xs',
                        highlight ? 'text-primary-foreground/70' : 'text-muted-foreground',
                    )}
                >
                    {hint}
                </p>
            )}
        </div>
    );
}
