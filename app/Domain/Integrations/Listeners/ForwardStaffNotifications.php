<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Listeners;

use App\Domain\Integrations\Jobs\PostStaffAlert;
use App\Domain\Notifications\Support\InAppNotification;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Cache;

/** Mirrors each staff notification once (not once per recipient) to connected chat tools. */
final class ForwardStaffNotifications
{
    public function handle(NotificationSent $event): void
    {
        $notification = $event->notification;
        if (! $notification instanceof InAppNotification || $notification->tenantId === null || $notification->id === null) {
            return;
        }
        if (! Cache::add('integrations:forwarded:'.$notification->id, true, 3600)) {
            return;
        }
        dispatch(new PostStaffAlert($notification->tenantId, $notification->title, $notification->body, $notification->url));
    }
}
