<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Listeners;

use App\Domain\Integrations\Connectors\CalendarConnector;
use App\Domain\Integrations\Contracts\IntegrationConnector;
use App\Domain\Integrations\Jobs\PushAppointmentToCalendar;
use App\Domain\Integrations\Models\IntegrationConnection;
use App\Domain\Integrations\Support\ConnectorRegistry;
use App\Domain\Scheduling\Events\AppointmentChanged;
use Illuminate\Foundation\Bus\PendingDispatch;

/** Every booked, moved, cancelled or completed appointment is sent to the workspace's calendars. */
final readonly class SendAppointmentToCalendars
{
    public function __construct(private ConnectorRegistry $registry) {}

    public function handle(AppointmentChanged $event): void
    {
        $keys = array_keys(array_filter($this->registry->all(), fn (IntegrationConnector $c): bool => $c instanceof CalendarConnector));
        if ($keys === []) {
            return;
        }
        IntegrationConnection::query()->whereIn('definition_key', $keys)->where('status', IntegrationConnection::CONNECTED)->pluck('id')
            ->each(fn (string $id): PendingDispatch => dispatch(new PushAppointmentToCalendar($id, $event->appointment->id)));
    }
}
