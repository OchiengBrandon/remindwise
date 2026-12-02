<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Support;

use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\Notification;

/** Database channel that also stores the notification's tenant so the bell shows per-workspace items. */
final class TenantDatabaseChannel extends DatabaseChannel
{
    /** @return array<string, mixed> */
    protected function buildPayload($notifiable, Notification $notification): array
    {
        $payload = parent::buildPayload($notifiable, $notification);
        $payload['tenant_id'] = property_exists($notification, 'tenantId') ? $notification->tenantId : null;

        return $payload;
    }
}
