import { Head, Link, router, usePoll } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { PageHeader } from '@/components/layout/page-header';
import { AppointmentSheet } from '@/components/scheduling/appointment-sheet';
import { StatusMenu } from '@/components/scheduling/status-menu';
import type { AppointmentRow, SchedulingOptions } from '@/components/scheduling/types';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/lib/i18n';
import { useTerm } from '@/lib/terms';
import { show as personShow } from '@/routes/people';
import { status as statusRoute } from '@/routes/appointments';

/** Reception board (spec 05 §3): one column per status, one-tap moves, walk-in booking. */
export default function Today({
    date,
    appointments,
    options,
}: {
    date: string;
    appointments: AppointmentRow[];
    options: SchedulingOptions;
}) {
    const __ = useTrans();
    const term = useTerm();
    const [booking, setBooking] = useState(false);
    usePoll(30_000, { only: ['appointments'] });
    const columns = options.statuses.filter((s) => s.stage !== 'cancelled');
    const time = (iso: string) =>
        new Date(iso).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    const next = (status: string) => {
        const i = columns.findIndex((c) => c.key === status);
        return columns[i + 1] && columns[i + 1].stage !== 'no_show' ? columns[i + 1] : null;
    };
    const now = new Date();

    return (
        <>
            <Head title={__('Today')} />
            <div className="flex flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title={__('Today')}
                    description={`${new Date(`${date}T00:00:00`).toLocaleDateString([], { dateStyle: 'full' })} · ${appointments.length} ${term('appointment', true).toLowerCase()}`}
                    actions={
                        <Button size="sm" onClick={() => setBooking(true)}>
                            <Plus className="size-4" />
                            {__('Walk-in')}
                        </Button>
                    }
                />
                <div className="flex gap-3 overflow-x-auto pb-2">
                    {columns.map((col) => {
                        const items = appointments.filter((a) => a.status === col.key);
                        return (
                            <section
                                key={col.key}
                                className="flex w-64 shrink-0 flex-col rounded-2xl border bg-muted/20"
                            >
                                <header className="flex items-center gap-2 border-b px-3 py-2 text-sm font-medium">
                                    <span
                                        className="size-2 rounded-full"
                                        style={{ backgroundColor: col.color }}
                                        aria-hidden
                                    />
                                    {__(col.label)}
                                    <span className="ms-auto text-muted-foreground tabular-nums">
                                        {items.length}
                                    </span>
                                </header>
                                <ul className="flex flex-col gap-2 p-2">
                                    {items.map((a) => {
                                        const n = next(a.status);
                                        const late =
                                            col.stage === 'open' && new Date(a.starts_at) < now;
                                        return (
                                            <li
                                                key={a.id}
                                                className="rounded-md border bg-background p-2 text-sm shadow-xs"
                                            >
                                                <div className="flex items-center gap-2">
                                                    <span
                                                        className={
                                                            late
                                                                ? 'font-semibold text-destructive'
                                                                : 'font-semibold'
                                                        }
                                                    >
                                                        {time(a.starts_at)}
                                                    </span>
                                                    <Link
                                                        href={personShow.url({
                                                            person: a.person_id,
                                                        })}
                                                        className="truncate hover:underline"
                                                    >
                                                        {a.person_name}
                                                    </Link>
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {a.type}
                                                    {a.practitioner && ` · ${a.practitioner}`}
                                                </div>
                                                <div className="mt-2 flex items-center gap-1">
                                                    {n && (
                                                        <Button
                                                            size="sm"
                                                            className="h-7 px-2 text-xs"
                                                            onClick={() =>
                                                                router.put(
                                                                    statusRoute.url({
                                                                        appointment: a.id,
                                                                    }),
                                                                    { status: n.key },
                                                                    { preserveScroll: true },
                                                                )
                                                            }
                                                        >
                                                            {__(n.label)}
                                                        </Button>
                                                    )}
                                                    <div className="ms-auto">
                                                        <StatusMenu
                                                            appointment={a}
                                                            options={options}
                                                        />
                                                    </div>
                                                </div>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </section>
                        );
                    })}
                </div>
            </div>
            {booking && (
                <AppointmentSheet
                    open
                    onOpenChange={setBooking}
                    options={options}
                    defaultStart={`${date}T${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`}
                />
            )}
        </>
    );
}
