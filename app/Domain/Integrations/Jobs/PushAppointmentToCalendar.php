<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Jobs;

use App\Domain\Integrations\Connectors\CalendarConnector;
use App\Domain\Integrations\Exceptions\IntegrationException;
use App\Domain\Integrations\Models\IntegrationConnection;
use App\Domain\Integrations\Support\ConnectorRegistry;
use App\Domain\Scheduling\Models\Appointment;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Support\Facades\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Sends one appointment's current state to one calendar connection. */
final class PushAppointmentToCalendar implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public string $connectionId, public string $appointmentId) {}

    public function tries(): int
    {
        return Settings::get('integrations.push.attempts')->int();
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return array_values(array_map(intval(...), Settings::get('integrations.push.backoff_seconds')->list()));
    }

    public function handle(CurrentTenant $current, ConnectorRegistry $registry): void
    {
        $connection = IntegrationConnection::acrossTenants()->whereKey($this->connectionId)->first();
        if ($connection === null || $connection->status !== IntegrationConnection::CONNECTED || ! $registry->has($connection->definition_key)) {
            return;
        }
        $connector = $registry->get($connection->definition_key);
        $tenant = Tenant::query()->whereKey($connection->tenant_id)->first();
        if (! $connector instanceof CalendarConnector || $tenant === null) {
            return;
        }
        $current->runAs($tenant, function () use ($connector, $connection): void {
            $appointment = Appointment::query()->withTrashed()->whereKey($this->appointmentId)->first();
            if ($appointment === null) {
                $connector->remove($connection, $this->appointmentId);

                return;
            }
            try {
                $connector->push($connection, $appointment);
            } catch (IntegrationException) {
                // Retried by the queue; the failure is already on the connection's health and log.
                $waits = $this->backoff();
                $this->release($waits[min($this->attempts(), count($waits)) - 1] ?? 0);
            }
        });
    }
}
