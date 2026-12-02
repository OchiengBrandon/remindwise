<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Jobs;

use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Messaging\Models\Message;
use App\Domain\Messaging\Support\DriverRegistry;
use App\Domain\Messaging\Support\SmsDispatcher;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Applies a provider's delivery-report webhook (spec 06 §4 DLR push), on the `critical` queue. */
final class ProcessDeliveryReports implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** @param array<string, mixed> $input */
    public function __construct(public readonly string $providerId, public readonly array $input) {}

    public function handle(DriverRegistry $drivers, SmsDispatcher $dispatcher, CurrentTenant $current): void
    {
        $provider = ChannelProvider::acrossTenants()->find($this->providerId);
        $tenant = $provider === null ? null : Tenant::query()->find($provider->tenant_id);
        if ($provider === null || $tenant === null) {
            return;
        }

        $current->runAs($tenant, function () use ($drivers, $dispatcher, $provider): void {
            foreach ($drivers->get($provider->driver_key)->parseDeliveryReports($provider, $this->input) as $report) {
                $message = Message::query()->where('provider_message_id', $report['provider_message_id'])->first();
                // Final states are kept, except a late "delivered" which always wins.
                $final = $message !== null && in_array($message->status, ['delivered', 'failed', 'rejected', 'expired'], true);
                if ($message !== null && (! $final || $report['status'] === 'delivered')) {
                    $dispatcher->deliver($message, $report['status'], $report['raw'], $report['error']);
                }
            }
        });
    }
}
