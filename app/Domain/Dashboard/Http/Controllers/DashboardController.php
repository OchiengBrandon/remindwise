<?php

declare(strict_types=1);

namespace App\Domain\Dashboard\Http\Controllers;

use App\Domain\Dashboard\Support\DashboardSeries;
use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Messaging\Models\Message;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Support\OrderStages;
use App\Domain\Records\Models\Person;
use App\Domain\Scheduling\Models\Appointment;
use App\Domain\Scheduling\Support\AppointmentPresenter;
use App\Domain\Scheduling\Support\StatusPipeline;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Http\Controllers\Controller;
use App\Support\Clock\Clock;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Workspace dashboard (spec 19 C9, owner/reception view). */
final class DashboardController extends Controller
{
    public function __invoke(Clock $clock, CurrentTenant $tenant, DashboardSeries $series): Response
    {
        $tz = $tenant->timezone();
        $today = $clock->now($tz)->startOfDay();
        $open = StatusPipeline::keys('open');
        $ready = OrderStages::keys('ready');

        $todays = Appointment::query()->with(['person', 'type', 'practitioner'])->whereBetween('starts_at', [$today->utc(), $today->endOfDay()->utc()])->oldest('starts_at')->get();
        $week = Message::query()->where('created_at', '>=', $clock->now()->subDays(7));
        $sent = (clone $week)->whereIn('status', DashboardSeries::SENT)->count();
        $delivered = (clone $week)->where('status', 'delivered')->count();
        $readyOrders = Order::query()->whereIn('stage', $ready);
        $provider = ChannelProvider::query()->where('channel', 'sms')->orderByDesc('is_default')->first();

        return Inertia::render('dashboard', [
            'can_view' => Gate::allows('dashboard.view') || Gate::allows('records.view'),
            'stats' => [
                'appointments_today' => $todays->whereNotIn('status', StatusPipeline::keys('cancelled'))->count(),
                'unconfirmed_tomorrow' => Appointment::query()->whereBetween('starts_at', [$today->addDay()->utc(), $today->addDay()->endOfDay()->utc()])->whereIn('status', $open)->where('confirmation_status', 'pending')->count(),
                'ready_orders' => (clone $readyOrders)->count(),
                'oldest_ready_days' => ($oldest = (clone $readyOrders)->min('ready_at')) ? (int) $clock->now()->diffInDays($oldest, true) : null,
                'recalls_due_30d' => Person::query()->whereBetween('recall_due_at', [$today->toDateString(), $today->addDays(30)->toDateString()])->count(),
                'messages_7d' => $sent,
                'delivery_rate_7d' => $sent > 0 ? round($delivered / $sent * 100) : null,
                'scheduled_messages' => Message::query()->where('status', 'scheduled')->count(),
                'failed_7d' => (clone $week)->whereIn('status', DashboardSeries::FAILED)->count(),
                'people' => Person::query()->count(),
            ],
            'today' => $todays->map(fn (Appointment $a): array => AppointmentPresenter::row($a))->all(),
            'statuses' => StatusPipeline::all(),
            'trend' => $series->trend($today, $tz),
            'ahead' => $series->ahead($today, $tz),
            'provider' => $provider === null ? null : ['name' => $provider->name, 'balance' => $provider->last_balance['amount'] ?? null, 'balance_at' => $provider->last_balance_at?->toIso8601String(), 'health' => $provider->health_status],
        ]);
    }
}
