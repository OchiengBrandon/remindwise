import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';

export type CapsuleSeries = { key: string; label: string; color: string };
export type CapsuleColumn = { key: string; label: string; values: Record<string, number> };

/** Height (%) of each stacked segment for one column, scaled to the tallest column. */
export function capsuleHeights(
    column: CapsuleColumn,
    series: CapsuleSeries[],
    max: number,
): number[] {
    if (max <= 0) return series.map(() => 0);
    return series.map((s) => ((column.values[s.key] ?? 0) / max) * 100);
}

/**
 * Vertical capsules, one per column, with stacked segments (e.g. messages per day split into
 * delivered / failed / waiting). Legend with each series' total and a headline total; every
 * capsule has a hover/focus tooltip and the figures are repeated in a screen-reader table.
 */
export function CapsuleChart({
    columns,
    series,
    total,
    totalLabel,
    caption,
    highlight,
    className,
}: {
    columns: CapsuleColumn[];
    series: CapsuleSeries[];
    total: number;
    totalLabel: string;
    caption: string;
    /** Column key drawn with a ring (e.g. today). */
    highlight?: string;
    className?: string;
}) {
    const sums = columns.map((c) => series.reduce((sum, s) => sum + (c.values[s.key] ?? 0), 0));
    const max = Math.max(0, ...sums);
    const seriesTotals = series.map((s) =>
        columns.reduce((sum, c) => sum + (c.values[s.key] ?? 0), 0),
    );

    return (
        <figure className={cn('flex flex-col gap-4', className)}>
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p className="font-display text-4xl leading-none tabular-nums">
                        {total.toLocaleString()}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground">{totalLabel}</p>
                </div>
                <ul className="flex flex-wrap gap-x-4 gap-y-1 text-xs">
                    {series.map((s, i) => (
                        <li key={s.key} className="flex items-center gap-1.5">
                            <span
                                className="size-2.5 rounded-full"
                                style={{ background: s.color }}
                                aria-hidden
                            />
                            <span className="text-muted-foreground">{s.label}</span>
                            <span className="font-semibold tabular-nums">
                                {seriesTotals[i].toLocaleString()}
                            </span>
                        </li>
                    ))}
                </ul>
            </div>
            <div className="flex h-48 items-stretch gap-1.5 sm:gap-2" aria-hidden>
                {columns.map((column, ci) => {
                    const heights = capsuleHeights(column, series, max);
                    return (
                        <Tooltip key={column.key}>
                            <TooltipTrigger asChild>
                                <div className="group flex min-w-0 flex-1 flex-col items-center gap-2">
                                    <span className="text-[11px] font-semibold tabular-nums">
                                        {sums[ci]}
                                    </span>
                                    <div
                                        className={cn(
                                            'relative flex w-full max-w-11 flex-1 flex-col-reverse gap-0.5 overflow-hidden rounded-full bg-chart-track p-0.5',
                                            highlight === column.key &&
                                                'ring-2 ring-foreground/60 ring-offset-2 ring-offset-card',
                                        )}
                                    >
                                        {series.map((s, si) =>
                                            heights[si] > 0 ? (
                                                <div
                                                    key={s.key}
                                                    className="w-full shrink-0 rounded-full transition-[height] group-hover:opacity-90"
                                                    style={{
                                                        height: `max(${heights[si]}%, 6px)`,
                                                        background: s.color,
                                                    }}
                                                />
                                            ) : null,
                                        )}
                                    </div>
                                    <span className="max-w-full truncate text-[11px] text-muted-foreground">
                                        {column.label}
                                    </span>
                                </div>
                            </TooltipTrigger>
                            <TooltipContent>
                                <p className="font-semibold">{column.label}</p>
                                {series.map((s) => (
                                    <p key={s.key}>
                                        {s.label}: {column.values[s.key] ?? 0}
                                    </p>
                                ))}
                            </TooltipContent>
                        </Tooltip>
                    );
                })}
            </div>
            <table className="sr-only">
                <caption>{caption}</caption>
                <thead>
                    <tr>
                        <th scope="col" />
                        {series.map((s) => (
                            <th key={s.key} scope="col">
                                {s.label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {columns.map((c) => (
                        <tr key={c.key}>
                            <th scope="row">{c.label}</th>
                            {series.map((s) => (
                                <td key={s.key}>{c.values[s.key] ?? 0}</td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </figure>
    );
}
