import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';

export type DotSeries = { key: string; label: string; color: string };
export type DotColumn = { key: string; label: string; values: Record<string, number> };

/**
 * How many units one dot stands for so the tallest column fits in `rows` dots,
 * and how many dots each series fills in a column (bottom-up, in series order).
 */
export function dotLayout(
    columns: DotColumn[],
    series: DotSeries[],
    rows: number,
): { unit: number; dots: number[][] } {
    const max = Math.max(
        0,
        ...columns.map((c) => series.reduce((sum, s) => sum + (c.values[s.key] ?? 0), 0)),
    );
    const unit = Math.max(1, Math.ceil(max / rows));
    const dots = columns.map((c) => {
        let left = rows;
        return series.map((s) => {
            const n = Math.min(left, Math.ceil((c.values[s.key] ?? 0) / unit));
            left -= n;
            return n;
        });
    });
    return { unit, dots };
}

/**
 * Dot-matrix columns: each column is a stack of dots, coloured by series from the bottom, empty
 * dots above. Used for bookings per day (confirmed vs waiting for a reply).
 */
export function DotMatrix({
    columns,
    series,
    rows = 10,
    unitLabel,
    caption,
    className,
}: {
    columns: DotColumn[];
    series: DotSeries[];
    rows?: number;
    /** Text for the dot scale, given the units per dot. */
    unitLabel: (unit: number) => string;
    caption: string;
    className?: string;
}) {
    const { unit, dots } = dotLayout(columns, series, rows);

    return (
        <figure className={cn('flex flex-col gap-3', className)}>
            <div className="flex items-stretch gap-2 sm:gap-3" aria-hidden>
                {columns.map((column, ci) => {
                    const colours: string[] = [];
                    series.forEach((s, si) => {
                        for (let i = 0; i < dots[ci][si]; i++) colours.push(s.color);
                    });
                    const sum = series.reduce((t, s) => t + (column.values[s.key] ?? 0), 0);
                    return (
                        <Tooltip key={column.key}>
                            <TooltipTrigger asChild>
                                <div className="flex min-w-0 flex-1 flex-col items-center gap-1.5">
                                    <span className="text-xs font-semibold tabular-nums">
                                        {sum}
                                    </span>
                                    <div className="flex flex-col-reverse gap-1">
                                        {Array.from({ length: rows }, (_, i) => (
                                            <span
                                                key={i}
                                                className="size-2.5 rounded-full bg-chart-track sm:size-3"
                                                style={
                                                    colours[i]
                                                        ? { background: colours[i] }
                                                        : undefined
                                                }
                                            />
                                        ))}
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
            <figcaption className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground">
                {series.map((s) => (
                    <span key={s.key} className="flex items-center gap-1.5">
                        <span
                            className="size-2.5 rounded-full"
                            style={{ background: s.color }}
                            aria-hidden
                        />
                        {s.label}
                    </span>
                ))}
                <span className="ms-auto">{unitLabel(unit)}</span>
            </figcaption>
            <table className="sr-only">
                <caption>{caption}</caption>
                <tbody>
                    {columns.map((c) => (
                        <tr key={c.key}>
                            <th scope="row">{c.label}</th>
                            {series.map((s) => (
                                <td key={s.key}>
                                    {s.label}: {c.values[s.key] ?? 0}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </figure>
    );
}
