<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Listeners;

use App\Domain\Audit\Support\Audit;
use App\Domain\Identity\Support\StaffDirectory;
use App\Domain\Integrations\Events\IntegrationFailed;
use App\Domain\Notifications\Support\InAppNotification;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use Illuminate\Support\Facades\Notification;

/** Tells the people who manage integrations that a connection stopped working (spec 13 §3 health). */
final readonly class NotifyIntegrationFailure
{
    public function __construct(private CurrentTenant $current, private StaffDirectory $staff) {}

    public function handle(IntegrationFailed $event): void
    {
        $connection = $event->connection;
        $tenant = Tenant::query()->whereKey($connection->tenant_id)->first();
        if ($tenant === null) {
            return;
        }
        $this->current->runAs($tenant, function () use ($connection, $event, $tenant): void {
            Audit::record('integration.failed', 'Integration stopped working', $connection, null, extra: ['error' => $event->error]);
            Notification::send($this->staff->withPermission('integrations.manage'), new InAppNotification(
                title: __(':name stopped working', ['name' => $connection->name]),
                body: $event->error,
                url: route('integrations.show', ['tenant' => $tenant->slug, 'connection' => $connection->id]),
                icon: 'plug',
                tenantId: $tenant->id,
            ));
        });
    }
}
