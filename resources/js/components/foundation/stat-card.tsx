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
    primary: 'bg-primary text-primary-foreground',
    success: 'bg-emerald-600 text-white',
    warning: 'bg-amber-500 text-white',
    info: 'bg-slate-600 text-white dark:bg-slate-500',
} as const;

/**
 * KPI tile: coloured icon square, label, value with the change vs the previous period (semantic:
 * `higherIsBetter` decides green/red), optional sparkline and loading skeleton (spec 23 §1).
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
    /** Optional icon in a coloured square. */
    icon?: LucideIcon;
    tone?: keyof typeof tones;
    /** Headline figure: a brand-coloured edge. */
    highlight?: boolean;
}) {
    const __ = useTrans();

    if (loading) {
        return (
            <div className="flex gap-4 rounded-2xl border border-border/70 bg-card p-5" aria-busy>
                <Skeleton className="size-12 rounded-xl" />
                <div className="grid flex-1 gap-2">
                    <Skeleton className="h-3 w-24" />
                    <Skeleton className="h-6 w-20" />
                    <Skeleton className="h-3 w-16" />
                </div>
            </div>
        );
    }

    const direction = delta === undefined || delta === null || delta === 0 ? 0 : delta > 0 ? 1 : -1;
    const good = direction === 0 ? null : direction > 0 === higherIsBetter;
    const Icon = direction > 0 ? ArrowUpRight : direction < 0 ? ArrowDownRight : Minus;
    const hasDelta = delta !== undefined && delta !== null;

    return (
        <div
            className={cn(
                'flex h-full flex-col gap-3 rounded-2xl border bg-card p-5 shadow-[0_1px_2px_rgb(0_0_0/0.03)] dark:shadow-none',
                highlight ? 'border-primary/35' : 'border-border/70 dark:border-transparent',
            )}
            title={hint}
        >
            <div className="flex items-start gap-4">
                {Icon_ && (
                    <span
                        className={cn(
                            'flex size-12 shrink-0 items-center justify-center rounded-xl',
                            tones[tone],
                        )}
                    >
                        <Icon_ className="size-5" aria-hidden />
                    </span>
                )}
                <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-medium text-foreground/80">{label}</p>
                    <div className="mt-1 flex flex-wrap items-baseline gap-x-2 gap-y-1">
                        <p className="text-2xl leading-tight font-bold tabular-nums">{value}</p>
                        {hasDelta && (
                            <span
                                className={cn(
                                    'inline-flex items-center gap-0.5 text-xs font-semibold',
                                    good === true
                                        ? 'text-success'
                                        : good === false
                                          ? 'text-destructive'
                                          : 'text-muted-foreground',
                                )}
                            >
                                <Icon className="size-3.5" aria-hidden />
                                {`${Math.abs(delta).toFixed(1)}%`}
                                <span className="sr-only">
                                    {good === null
                                        ? __('No change')
                                        : good
                                          ? __('Improving')
                                          : __('Worsening')}
                                </span>
                            </span>
                        )}
                    </div>
                    {(hasDelta || hint) && (
                        <p className="mt-0.5 truncate text-xs text-muted-foreground">
                            {hint ?? __('vs previous period')}
                        </p>
                    )}
                </div>
            </div>
            {sparkline && <Sparkline values={sparkline} className="mt-auto h-8 w-full" />}
        </div>
    );
}
