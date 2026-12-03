import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import { cn } from '@/lib/utils';

export type TimelineItem = {
    id: string;
    label: string;
    detail?: string | null;
    start: Date;
    end: Date;
    color?: string | null;
    href?: NonNullable<InertiaLinkProps['href']>;
};

/** Whole hours covering every item (at least one hour). */
export function timelineWindow(items: TimelineItem[]): { from: number; to: number } {
    if (items.length === 0) return { from: 0, to: 0 };
    const from = Math.min(...items.map((i) => i.start.getHours()));
    const to = Math.max(...items.map((i) => i.end.getHours() + (i.end.getMinutes() > 0 ? 1 : 0)));
    return { from, to: Math.max(to, from + 1) };
}

/** Left offset and width (%) of an item inside the window. */
export function timelinePosition(
    item: TimelineItem,
    range: { from: number; to: number },
): { left: number; width: number } {
    const span = (range.to - range.from) * 60;
    const minutes = (d: Date) => (d.getHours() - range.from) * 60 + d.getMinutes();
    const left = Math.max(0, (minutes(item.start) / span) * 100);
    const width = Math.max(4, ((minutes(item.end) - minutes(item.start)) / span) * 100);
    return { left, width: Math.min(width, 100 - left) };
}

/**
 * Horizontal pill timeline over an hour axis: one row per item (e.g. today's bookings),
 * the pill coloured by its status and linking to the record.
 */
export function PillTimeline({
    items,
    now,
    className,
}: {
    items: TimelineItem[];
    now?: Date;
    className?: string;
}) {
    const range = timelineWindow(items);
    const hours = Array.from({ length: range.to - range.from + 1 }, (_, i) => range.from + i);
    const nowPos =
        now && now.getHours() >= range.from && now.getHours() < range.to
            ? (((now.getHours() - range.from) * 60 + now.getMinutes()) /
                  ((range.to - range.from) * 60)) *
              100
            : null;

    return (
        <div className={cn('relative flex flex-col gap-2', className)}>
            <div className="relative ms-0 h-5 text-[11px] text-muted-foreground" aria-hidden>
                {hours.map((h, i) => (
                    <span
                        key={h}
                        className="absolute -translate-x-1/2 tabular-nums first:translate-x-0 last:-translate-x-full"
                        style={{ left: `${(i / (hours.length - 1)) * 100}%` }}
                    >
                        {String(h).padStart(2, '0')}:00
                    </span>
                ))}
            </div>
            <div className="relative flex flex-col gap-2">
                <div
                    className="pointer-events-none absolute inset-0 flex justify-between"
                    aria-hidden
                >
                    {hours.map((h) => (
                        <span key={h} className="w-px bg-border" />
                    ))}
                </div>
                {nowPos !== null && (
                    <span
                        className="pointer-events-none absolute inset-y-0 z-10 w-0.5 rounded-full bg-brand-accent"
                        style={{ left: `${nowPos}%` }}
                        aria-hidden
                    />
                )}
                <ul className="relative flex flex-col gap-2">
                    {items.map((item) => {
                        const pos = timelinePosition(item, range);
                        const time = `${item.start.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}–${item.end.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}`;
                        const body = (
                            <>
                                <span
                                    className="size-2 shrink-0 rounded-full"
                                    style={{ background: item.color ?? 'currentColor' }}
                                    aria-hidden
                                />
                                <span className="truncate font-medium">{item.label}</span>
                                {item.detail && (
                                    <span className="hidden truncate text-muted-foreground sm:inline">
                                        {item.detail}
                                    </span>
                                )}
                            </>
                        );
                        const pill =
                            'flex h-9 min-w-0 items-center gap-2 rounded-full bg-accent px-3 text-xs outline-none hover:bg-secondary focus-visible:ring-[3px] focus-visible:ring-ring/50';
                        return (
                            <li key={item.id} className="relative h-9">
                                <div
                                    className="absolute inset-y-0"
                                    style={{
                                        left: `${pos.left}%`,
                                        width: `max(${pos.width}%, 7rem)`,
                                        maxWidth: `${100 - pos.left}%`,
                                    }}
                                >
                                    {item.href ? (
                                        <Link
                                            href={item.href}
                                            className={pill}
                                            title={`${time} · ${item.label}`}
                                        >
                                            {body}
                                        </Link>
                                    ) : (
                                        <div className={pill} title={`${time} · ${item.label}`}>
                                            {body}
                                        </div>
                                    )}
                                </div>
                                <span className="sr-only">{time}</span>
                            </li>
                        );
                    })}
                </ul>
            </div>
        </div>
    );
}
