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

export function Sparkline({ values, className }: { values: number[]; className?: string }) {
    const path = sparklinePath(values);
    if (path === '') return null;
    return (
        <svg
            viewBox="0 0 100 28"
            preserveAspectRatio="none"
            className={cn('h-7 w-24 text-primary', className)}
            aria-hidden
        >
            <path
                d={path}
                fill="none"
                stroke="currentColor"
                strokeWidth="2"
                vectorEffect="non-scaling-stroke"
                strokeLinejoin="round"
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
}) {
    const __ = useTrans();

    if (loading) {
        return (
            <div className="grid gap-2 rounded-xl border bg-card p-5 shadow-xs" aria-busy>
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
            className="group grid h-full gap-1 rounded-xl border bg-card p-5 shadow-xs transition hover:-translate-y-0.5 hover:shadow-md"
            title={hint}
        >
            <div className="flex items-start justify-between gap-2">
                <p className="text-sm font-medium text-muted-foreground">{label}</p>
                {Icon_ && (
                    <span
                        className={cn(
                            'flex size-9 shrink-0 items-center justify-center rounded-lg',
                            tones[tone],
                        )}
                    >
                        <Icon_ className="size-[18px]" aria-hidden />
                    </span>
                )}
            </div>
            <div className="flex items-end justify-between gap-2">
                <p className="text-3xl font-semibold tracking-tight tabular-nums">{value}</p>
                {sparkline && <Sparkline values={sparkline} />}
            </div>
            {delta !== undefined && delta !== null && (
                <p
                    className={cn(
                        'inline-flex items-center gap-0.5 text-xs font-medium',
                        good === true && 'text-success',
                        good === false && 'text-destructive',
                        good === null && 'text-muted-foreground',
                    )}
                >
                    <Icon className="size-3.5" aria-hidden />
                    {`${delta > 0 ? '+' : ''}${delta.toFixed(1)}%`}
                    <span className="sr-only">
                        {good === null ? __('No change') : good ? __('Improving') : __('Worsening')}
                    </span>
                    <span className="ms-1 font-normal text-muted-foreground">
                        {__('vs previous period')}
                    </span>
                </p>
            )}
            {hint && <p className="truncate text-xs text-muted-foreground">{hint}</p>}
        </div>
    );
}
