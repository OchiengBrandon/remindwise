import { Head, Link, usePoll } from '@inertiajs/react';
import {
    AlertTriangle,
    BellRing,
    CalendarCheck,
    MessageSquare,
    PackageCheck,
    RadioTower,
} from 'lucide-react';
import { EmptyState } from '@/components/foundation/states';
import { StatCard } from '@/components/foundation/stat-card';
import { PageHeader } from '@/components/layout/page-header';
import type { AppointmentRow, StatusDef } from '@/components/scheduling/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useTrans } from '@/lib/i18n';
import { useCan } from '@/lib/permissions';
import { useTerm } from '@/lib/terms';
import { today as todayRoute } from '@/routes/appointments';
import { index as ordersIndex } from '@/routes/orders';
import { index as outboxIndex } from '@/routes/outbox';
import { index as peopleIndex, show as personShow } from '@/routes/people';
import { index as providersIndex } from '@/routes/providers';
import { create as sendCreate } from '@/routes/send';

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
}: {
    stats: Stats;
    today: AppointmentRow[];
    statuses: StatusDef[];
    provider: { name: string; balance: string | null; health: string } | null;
}) {
    const __ = useTrans();
    const term = useTerm();
    const can = useCan();
    usePoll(60_000);
    const status = (key: string) => statuses.find((s) => s.key === key);

    return (
        <>
            <Head title={__('Dashboard')} />
            <div className="flex flex-col gap-5 p-4 md:p-6">
                <PageHeader
                    title={__('Dashboard')}
                    description={new Date().toLocaleDateString([], { dateStyle: 'full' })}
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
                    <div className="flex flex-wrap items-center gap-3 rounded-lg border border-warning bg-warning/10 p-3 text-sm">
                        <AlertTriangle className="size-4 text-warning-foreground" />
                        {__('No SMS provider is connected yet, so messages cannot be sent.')}
                        <Button size="sm" variant="outline" asChild className="ms-auto">
                            <Link href={providersIndex.url()}>{__('Connect Onfon')}</Link>
                        </Button>
                    </div>
                )}
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <Link
                        href={todayRoute.url()}
                        className="rounded-xl focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <StatCard
                            label={__(':term today', { term: term('appointment', true) })}
                            value={String(stats.appointments_today)}
                            icon={CalendarCheck}
                            tone="primary"
                            hint={__(':count unconfirmed tomorrow', {
                                count: stats.unconfirmed_tomorrow,
                            })}
                        />
                    </Link>
                    <Link href={ordersIndex.url()}>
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
                    <Link href={peopleIndex.url(undefined, { query: { filter: 'recall_due' } })}>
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
                    <Link href={outboxIndex.url()}>
                        <StatCard
                            label={__('SMS last 7 days')}
                            value={String(stats.messages_7d)}
                            icon={MessageSquare}
                            tone="info"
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
                </div>
                <div className="grid gap-4 lg:grid-cols-3">
                    <Card className="gap-2 py-4 lg:col-span-2">
                        <CardHeader className="px-4">
                            <CardTitle className="text-base">
                                {__(':term today', { term: term('appointment', true) })}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="px-4">
                            {today.length === 0 ? (
                                <EmptyState title={__('Nothing booked today')} />
                            ) : (
                                <ul className="divide-y">
                                    {today.map((a) => (
                                        <li
                                            key={a.id}
                                            className="flex flex-wrap items-center gap-2 py-2.5 text-sm"
                                        >
                                            <span className="w-20 font-semibold whitespace-nowrap tabular-nums">
                                                {new Date(a.starts_at).toLocaleTimeString([], {
                                                    hour: '2-digit',
                                                    minute: '2-digit',
                                                })}
                                            </span>
                                            <Link
                                                href={personShow.url({ person: a.person_id })}
                                                className="hover:underline"
                                            >
                                                {a.person_name}
                                            </Link>
                                            <span className="text-muted-foreground">{a.type}</span>
                                            <Badge
                                                variant="outline"
                                                className="ms-auto"
                                                style={{
                                                    borderColor: status(a.status)?.color,
                                                    color: status(a.status)?.color,
                                                }}
                                            >
                                                {__(status(a.status)?.label ?? a.status)}
                                            </Badge>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                    <Card className="gap-2 py-4">
                        <CardHeader className="px-4">
                            <CardTitle className="flex items-center gap-2 text-base">
                                <RadioTower className="size-4" />
                                {__('SMS account')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-2 px-4 text-sm">
                            {provider ? (
                                <>
                                    <div className="flex justify-between">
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
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">
                                            {__('Balance')}
                                        </span>
                                        <span className="font-medium">
                                            {provider.balance ?? '—'}
                                        </span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">
                                            {__('Failed (7 days)')}
                                        </span>
                                        <span
                                            className={
                                                stats.failed_7d > 0
                                                    ? 'font-medium text-destructive'
                                                    : ''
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
