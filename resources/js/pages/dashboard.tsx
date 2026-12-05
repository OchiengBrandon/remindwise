import { Head, Link, router, usePage, usePoll } from '@inertiajs/react';
import {
    AlertTriangle,
    BellRing,
    CalendarCheck,
    MessageSquare,
    PackageCheck,
    RadioTower,
} from 'lucide-react';
import { useLive } from '@/hooks/use-live';
import { CapsuleChart } from '@/components/charts/capsule-chart';
import { DotMatrix } from '@/components/charts/dot-matrix';
import { PillTimeline } from '@/components/charts/pill-timeline';
import { EmptyState } from '@/components/foundation/states';
import { StatCard } from '@/components/foundation/stat-card';
import { PageHeader } from '@/components/layout/page-header';
import type { AppointmentRow, StatusDef } from '@/components/scheduling/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useTrans } from '@/lib/i18n';
import { useCan } from '@/lib/permissions';
import { useTerm } from '@/lib/terms';
import { today as todayRoute } from '@/routes/appointments';
import { index as ordersIndex } from '@/routes/orders';
import { index as outboxIndex } from '@/routes/outbox';
import { index as peopleIndex, show as personShow } from '@/routes/people';
import { index as providersIndex } from '@/routes/providers';
import { create as sendCreate } from '@/routes/send';

type TrendDay = {
    date: string;
    appointments: number;
    sent: number;
    delivered: number;
    failed: number;
};
type AheadDay = { date: string; confirmed: number; pending: number };

/** Percentage change of the latest half of a series against the half before (null when no base). */
export function halfDelta(values: number[]): number | null {
    const half = Math.floor(values.length / 2);
    const previous = values.slice(0, half).reduce((a, b) => a + b, 0);
    const latest = values.slice(half).reduce((a, b) => a + b, 0);
    return previous === 0 ? null : ((latest - previous) / previous) * 100;
}

const dayLabel = (date: string, locale: string) =>
    new Date(`${date}T00:00:00`).toLocaleDateString(locale, { weekday: 'short' });

type Stats = {
    appointments_today: number;
    unconfirmed_tomorrow: number;
    ready_orders: number;
    oldest_ready_days: number | null;
    recalls_due_30d: number;
    messages_7d: number;
    delivery_rate_7d: number | null;
    scheduled_messages: number;
    failed_7d: number;
    people: number;
};

export default function Dashboard({
    stats,
    today,
    statuses,
    provider,
    trend,
    ahead,
}: {
    stats: Stats;
    today: AppointmentRow[];
    statuses: StatusDef[];
    trend: TrendDay[];
    ahead: AheadDay[];
    provider: {
        name: string;
        balance: string | null;
        balance_at: string | null;
        health: string;
    } | null;
}) {
    const __ = useTrans();
    const term = useTerm();
    const can = useCan();
    // Time-based figures (today, next 7 days) refresh each minute; message figures as soon as they change.
    usePoll(60_000);
    useLive('messages', () => router.reload());
    // The balance is asked of the provider after each send and while this page is open.
    useLive('balance', () => router.reload({ only: ['provider'] }));
    const { locale } = usePage().props;
    const status = (key: string) => statuses.find((s) => s.key === key);
    const appointmentsTrend = trend.map((d) => d.appointments);
    const sentTrend = trend.map((d) => d.sent);
    const week = trend.slice(-7);

    return (
        <>
            <Head title={__('Dashboard')} />
            <div className="flex flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title={__('Dashboard')}
                    description={new Date().toLocaleDateString(locale, { dateStyle: 'full' })}
                    actions={
                        can('messages.send') && (
                            <Button size="sm" asChild>
                                <Link href={sendCreate.url()}>
                                    <MessageSquare className="size-4" />
                                    {__('Send SMS')}
                                </Link>
                            </Button>
                        )
                    }
                />
                {!provider && can('providers.manage') && (
                    <div className="flex flex-wrap items-center gap-3 rounded-2xl border border-warning bg-warning/10 p-4 text-sm">
                        <AlertTriangle className="size-4 text-warning-foreground" />
                        {__('No SMS provider is connected yet, so messages cannot be sent.')}
                        <Button size="sm" variant="outline" asChild className="ms-auto">
                            <Link href={providersIndex.url()}>{__('Connect Onfon')}</Link>
                        </Button>
                    </div>
                )}
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <Link
                        href={todayRoute.url()}
                        className="rounded-2xl focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <StatCard
                            highlight
                            label={__(':term today', { term: term('appointment', true) })}
                            value={String(stats.appointments_today)}
                            icon={CalendarCheck}
                            sparkline={appointmentsTrend}
                            delta={halfDelta(appointmentsTrend)}
                            hint={__(':count unconfirmed tomorrow', {
                                count: stats.unconfirmed_tomorrow,
                            })}
                        />
                    </Link>
                    <Link href={outboxIndex.url()} className="rounded-2xl">
                        <StatCard
                            label={__('SMS last 7 days')}
                            value={String(stats.messages_7d)}
                            icon={MessageSquare}
                            tone="info"
                            sparkline={sentTrend}
                            delta={halfDelta(sentTrend)}
                            hint={[
                                stats.delivery_rate_7d !== null
                                    ? __(':rate% delivered', { rate: stats.delivery_rate_7d })
                                    : null,
                                __(':count scheduled', { count: stats.scheduled_messages }),
                            ]
                                .filter(Boolean)
                                .join(' · ')}
                        />
                    </Link>
                    <Link href={ordersIndex.url()} className="rounded-2xl">
                        <StatCard
                            label={__('Ready for collection')}
                            value={String(stats.ready_orders)}
                            icon={PackageCheck}
                            tone="success"
                            hint={
                                stats.oldest_ready_days !== null
                                    ? __('Oldest waiting :n days', { n: stats.oldest_ready_days })
                                    : undefined
                            }
                        />
                    </Link>
                    <Link
                        href={peopleIndex.url(undefined, { query: { filter: 'recall_due' } })}
                        className="rounded-2xl"
                    >
                        <StatCard
                            label={__('Recalls due (30 days)')}
                            value={String(stats.recalls_due_30d)}
                            icon={BellRing}
                            tone="warning"
                            hint={__(':count :term in total', {
                                count: stats.people,
                                term: term('person', true).toLowerCase(),
                            })}
                        />
                    </Link>
                </div>
                <div className="grid gap-4 lg:grid-cols-5">
                    <Card className="gap-4 py-5 lg:col-span-3">
                        <CardHeader className="flex-row flex-wrap items-center justify-between gap-2 px-5">
                            <CardTitle>{__('Messages this week')}</CardTitle>
                            <Button
                                size="sm"
                                variant="secondary"
                                className="hidden sm:inline-flex"
                                asChild
                            >
                                <Link href={outboxIndex.url()}>{__('Message log')}</Link>
                            </Button>
                        </CardHeader>
                        <CardContent className="px-5">
                            <CapsuleChart
                                caption={__('Messages sent per day')}
                                total={week.reduce((sum, d) => sum + d.sent, 0)}
                                totalLabel={__('SMS sent in the last 7 days')}
                                highlight={week[week.length - 1]?.date}
                                series={[
                                    {
                                        key: 'delivered',
                                        label: __('Delivered'),
                                        color: 'var(--chart-1)',
                                    },
                                    {
                                        key: 'failed',
                                        label: __('Failed'),
                                        color: 'var(--chart-2)',
                                    },
                                    {
                                        key: 'waiting',
                                        label: __('Waiting for report'),
                                        color: 'var(--chart-4)',
                                    },
                                ]}
                                columns={week.map((d) => ({
                                    key: d.date,
                                    label: dayLabel(d.date, locale),
                                    values: {
                                        delivered: d.delivered,
                                        failed: d.failed,
                                        waiting: Math.max(0, d.sent - d.delivered - d.failed),
                                    },
                                }))}
                            />
                        </CardContent>
                    </Card>
                    <Card className="gap-4 py-5 lg:col-span-2">
                        <CardHeader className="px-5">
                            <CardTitle>{__('Next 7 days')}</CardTitle>
                            <CardDescription>
                                {__(':count :term booked', {
                                    count: ahead.reduce((s, d) => s + d.confirmed + d.pending, 0),
                                    term: term('appointment', true).toLowerCase(),
                                })}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="px-5">
                            <DotMatrix
                                caption={__('Bookings per day for the next 7 days')}
                                unitLabel={(unit) =>
                                    unit === 1
                                        ? __('1 dot = 1 booking')
                                        : __('1 dot = :n bookings', { n: unit })
                                }
                                series={[
                                    {
                                        key: 'confirmed',
                                        label: __('Confirmed'),
                                        color: 'var(--chart-1)',
                                    },
                                    {
                                        key: 'pending',
                                        label: __('Not confirmed yet'),
                                        color: 'var(--chart-2)',
                                    },
                                ]}
                                columns={ahead.map((d) => ({
                                    key: d.date,
                                    label: dayLabel(d.date, locale),
                                    values: { confirmed: d.confirmed, pending: d.pending },
                                }))}
                            />
                        </CardContent>
                    </Card>
                </div>
                <div className="grid gap-4 lg:grid-cols-5">
                    <Card className="gap-4 py-5 lg:col-span-3">
                        <CardHeader className="flex-row flex-wrap items-center justify-between gap-2 px-5">
                            <CardTitle>
                                {__(':term today', { term: term('appointment', true) })}
                            </CardTitle>
                            <Button size="sm" variant="secondary" asChild>
                                <Link href={todayRoute.url()}>{__('Open today')}</Link>
                            </Button>
                        </CardHeader>
                        <CardContent className="px-5">
                            {today.length === 0 ? (
                                <EmptyState title={__('Nothing booked today')} />
                            ) : (
                                <PillTimeline
                                    now={new Date()}
                                    className="max-h-96 overflow-y-auto"
                                    items={today.map((a) => ({
                                        id: a.id,
                                        label: a.person_name ?? '—',
                                        detail: [a.type, __(status(a.status)?.label ?? a.status)]
                                            .filter(Boolean)
                                            .join(' · '),
                                        start: new Date(a.starts_at),
                                        end: new Date(a.ends_at),
                                        color: status(a.status)?.color,
                                        href: personShow.url({ person: a.person_id }),
                                    }))}
                                />
                            )}
                        </CardContent>
                    </Card>
                    <Card className="gap-4 py-5 lg:col-span-2">
                        <CardHeader className="flex-row flex-wrap items-center justify-between gap-2 px-5">
                            <CardTitle>{__('SMS account')}</CardTitle>
                            <span className="flex size-10 items-center justify-center rounded-full bg-accent">
                                <RadioTower className="size-4" aria-hidden />
                            </span>
                        </CardHeader>
                        <CardContent className="grid gap-3 px-5 text-sm">
                            {provider ? (
                                <>
                                    <div>
                                        <p className="text-xs text-muted-foreground">
                                            {__('Balance')}
                                        </p>
                                        <p className="font-display text-4xl leading-tight tabular-nums">
                                            {provider.balance ?? '—'}
                                        </p>
                                        {provider.balance_at && (
                                            <p className="mt-1 flex items-center gap-1.5 text-xs text-muted-foreground">
                                                <span
                                                    className="size-1.5 animate-pulse rounded-full bg-success"
                                                    aria-hidden
                                                />
                                                {__('Live · updated :time', {
                                                    time: new Date(
                                                        provider.balance_at,
                                                    ).toLocaleTimeString([], {
                                                        hour: '2-digit',
                                                        minute: '2-digit',
                                                        second: '2-digit',
                                                    }),
                                                })}
                                            </p>
                                        )}
                                    </div>
                                    <div className="flex items-center justify-between rounded-full bg-accent px-4 py-2">
                                        <span className="text-muted-foreground">
                                            {provider.name}
                                        </span>
                                        <Badge
                                            variant={
                                                provider.health === 'healthy'
                                                    ? 'outline'
                                                    : 'destructive'
                                            }
                                        >
                                            {__(`health.${provider.health}`)}
                                        </Badge>
                                    </div>
                                    <div className="flex items-center justify-between rounded-full bg-accent px-4 py-2">
                                        <span className="text-muted-foreground">
                                            {__('Failed (7 days)')}
                                        </span>
                                        <span
                                            className={
                                                stats.failed_7d > 0
                                                    ? 'font-semibold text-destructive-foreground'
                                                    : 'font-semibold'
                                            }
                                        >
                                            {stats.failed_7d}
                                        </span>
                                    </div>
                                </>
                            ) : (
                                <p className="text-muted-foreground">{__('Not connected')}</p>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </>
    );
}
