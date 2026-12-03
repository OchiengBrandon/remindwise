<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Jobs;

use App\Domain\Integrations\Contracts\StaffAlertChannel;
use App\Domain\Integrations\Models\IntegrationConnection;
use App\Domain\Integrations\Support\ConnectorRegistry;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/** Posts one staff alert to every connected chat tool that forwards notifications. */
final class PostStaffAlert implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public string $tenantId, public string $title, public ?string $body, public ?string $url) {}

    public function handle(CurrentTenant $current, ConnectorRegistry $registry): void
    {
        $tenant = Tenant::query()->whereKey($this->tenantId)->first();
        if ($tenant === null) {
            return;
        }
        $current->runAs($tenant, function () use ($registry): void {
            foreach (IntegrationConnection::query()->whereIn('status', [IntegrationConnection::CONNECTED, IntegrationConnection::ERROR])->get() as $connection) {
                if (! $registry->has($connection->definition_key)) {
                    continue;
                }
                $connector = $registry->get($connection->definition_key);
                if (! $connector instanceof StaffAlertChannel || ! (bool) $connection->setting('forward_notifications', true)) {
                    continue;
                }
                try {
                    $connector->post($connection, $this->title, $this->body, $this->url);
                } catch (Throwable $e) {
                    report($e);
                }
            }
        });
    }
}
