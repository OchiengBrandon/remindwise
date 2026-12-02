<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Support;

use App\Domain\Tenancy\Support\CurrentTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Generic in-app notification for staff (spec 18 §2 bell). Modules send it with a title, body,
 * optional link and icon key; the tenant it belongs to is captured from the active context.
 */
class InAppNotification extends Notification
{
    use Queueable;

    public ?string $tenantId;

    public function __construct(
        public readonly string $title,
        public readonly ?string $body = null,
        public readonly ?string $url = null,
        public readonly string $icon = 'bell',
        ?string $tenantId = null,
    ) {
        $this->tenantId = $tenantId ?? resolve(CurrentTenant::class)->id();
    }

    /** @return list<class-string> */
    public function via(object $notifiable): array
    {
        return [TenantDatabaseChannel::class];
    }

    /** @return array{title: string, body: string|null, url: string|null, icon: string} */
    public function toDatabase(object $notifiable): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'url' => $this->url, 'icon' => $this->icon];
    }

    public function databaseType(object $notifiable): string
    {
        return 'in_app';
    }
}
