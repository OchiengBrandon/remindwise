import { Head, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Plus } from 'lucide-react';
import { useState } from 'react';
import { PageHeader } from '@/components/layout/page-header';
import { AppointmentSheet } from '@/components/scheduling/appointment-sheet';
import { StatusMenu } from '@/components/scheduling/status-menu';
import type { AppointmentRow, SchedulingOptions } from '@/components/scheduling/types';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/lib/i18n';
import { useTerm } from '@/lib/terms';
import { cn } from '@/lib/utils';
import { calendar } from '@/routes/appointments';

type Props = {
    view: 'day' | 'week';
    from: string;
    to: string;
    timezone: string;
    appointments: AppointmentRow[];
    options: SchedulingOptions;
};

/** Days between two ISO dates (inclusive), as YYYY-MM-DD strings. */
export function daysBetween(from: string, to: string): string[] {
    const out: string[] = [];
    const d = new Date(`${from}T00:00:00`);
    const end = new Date(`${to}T00:00:00`);
    while (d <= end) {
        out.push(
            `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`,
        );
        d.setDate(d.getDate() + 1);
    }
    return out;
}

const shift = (date: string, days: number) => {
    const d = new Date(`${date}T00:00:00`);
    d.setDate(d.getDate() + days);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

export default function Calendar({ view, from, to, appointments, options }: Props) {
    const __ = useTrans();
    const term = useTerm();
    const [editing, setEditing] = useState<AppointmentRow | null>(null);
    const [booking, setBooking] = useState<string | null>(null);
    const go = (date: string, v = view) =>
        router.get(
            calendar.url(undefined, { query: { date, view: v } }),
            {},
            { preserveScroll: true },
        );
    const days = daysBetween(from, to);
    const today = shift(new Date().toISOString().slice(0, 10), 0);
    const time = (iso: string) =>
        new Date(iso).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

    return (
        <>
            <Head title={__('Calendar')} />
            <div className="flex flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title={__('Calendar')}
                    description={
                        new Date(`${from}T00:00:00`).toLocaleDateString([], {
                            dateStyle: 'medium',
                        }) +
                        (view === 'week'
                            ? ` – ${new Date(`${to}T00:00:00`).toLocaleDateString([], { dateStyle: 'medium' })}`
                            : '')
                    }
                    actions={
                        <>
                            <div className="flex items-center rounded-md border">
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    aria-label={__('Previous')}
                                    onClick={() => go(shift(from, view === 'day' ? -1 : -7))}
                                >
                                    <ChevronLeft className="size-4" />
                                </Button>
                                <Button variant="ghost" size="sm" onClick={() => go(today)}>
                                    {__('Today')}
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    aria-label={__('Next')}
                                    onClick={() => go(shift(from, view === 'day' ? 1 : 7))}
                                >
                                    <ChevronRight className="size-4" />
                                </Button>
                            </div>
                            <div className="flex rounded-md border">
                                {(['day', 'week'] as const).map((v) => (
                                    <Button
                                        key={v}
                                        variant={view === v ? 'secondary' : 'ghost'}
                                        size="sm"
                                        onClick={() => go(from, v)}
                                    >
                                        {v === 'day' ? __('Day') : __('Week')}
                                    </Button>
                                ))}
                            </div>
                            <Button
                                size="sm"
                                onClick={() => setBooking(`${view === 'day' ? from : today}T09:00`)}
                            >
                                <Plus className="size-4" />
                                {__('Book')}
                            </Button>
                        </>
                    }
                />
                <div
                    className={cn('grid gap-2', view === 'week' ? 'md:grid-cols-7' : 'grid-cols-1')}
                >
                    {days.map((day) => {
                        const items = appointments.filter(
                            (a) =>
                                new Date(a.starts_at).toDateString() ===
                                new Date(`${day}T00:00:00`).toDateString(),
                        );
                        return (
                            <section
                                key={day}
                                className={cn(
                                    'flex min-h-40 flex-col rounded-2xl border',
                                    day === today && 'border-primary',
                                )}
                            >
                                <header className="flex items-center justify-between border-b px-2 py-1.5 text-sm">
                                    <span
                                        className={cn(
                                            'font-medium',
                                            day === today && 'text-primary',
                                        )}
                                    >
                                        {new Date(`${day}T00:00:00`).toLocaleDateString([], {
                                            weekday: 'short',
                                            day: 'numeric',
                                            month: 'short',
                                        })}
                                    </span>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        className="size-6"
                                        aria-label={__('Book on :day', { day })}
                                        onClick={() => setBooking(`${day}T09:00`)}
                                    >
                                        <Plus className="size-3.5" />
                                    </Button>
                                </header>
                                <ul className="flex flex-1 flex-col gap-1 p-1.5">
                                    {items.length === 0 && (
                                        <li className="p-2 text-xs text-muted-foreground">
                                            {__('Free')}
                                        </li>
                                    )}
                                    {items.map((a) => (
                                        <li
                                            key={a.id}
                                            className="rounded-md border-s-4 bg-muted/40 p-2 text-xs"
                                            style={{ borderInlineStartColor: a.color ?? undefined }}
                                        >
                                            <button
                                                type="button"
                                                className="w-full text-start"
                                                onClick={() => setEditing(a)}
                                            >
                                                <div className="font-medium">
                                                    {time(a.starts_at)} · {a.person_name}
                                                </div>
                                                <div className="text-muted-foreground">
                                                    {a.type}
                                                </div>
                                            </button>
                                            <div className="mt-1">
                                                <StatusMenu appointment={a} options={options} />
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        );
                    })}
                </div>
                {appointments.length === 0 && (
                    <p className="text-center text-sm text-muted-foreground">
                        {__('No :term in this period.', {
                            term: term('appointment', true).toLowerCase(),
                        })}
                    </p>
                )}
            </div>
            {booking && (
                <AppointmentSheet
                    key={booking}
                    open
                    onOpenChange={(o) => !o && setBooking(null)}
                    options={options}
                    defaultStart={booking}
                />
            )}
            {editing && (
                <AppointmentSheet
                    key={editing.id}
                    open
                    onOpenChange={(o) => !o && setEditing(null)}
                    options={options}
                    appointment={editing}
                />
            )}
        </>
    );
}
