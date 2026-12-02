import { ArrowDownRight, ArrowUpRight, Minus } from 'lucide-react';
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
}: {
    label: string;
    value: React.ReactNode;
    delta?: number | null;
    higherIsBetter?: boolean;
    sparkline?: number[];
    loading?: boolean;
    hint?: string;
}) {
    const __ = useTrans();

    if (loading) {
        return (
            <div className="grid gap-2 rounded-lg border p-4" aria-busy>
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
        <div className="grid gap-1 rounded-lg border bg-card p-4" title={hint}>
            <p className="text-xs font-medium text-muted-foreground">{label}</p>
            <div className="flex items-end justify-between gap-2">
                <p className="text-2xl font-semibold tabular-nums">{value}</p>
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
        </div>
    );
}
