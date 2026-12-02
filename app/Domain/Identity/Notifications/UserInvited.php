<?php

declare(strict_types=1);

namespace App\Domain\Identity\Notifications;

use App\Domain\Identity\Models\Invitation;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Invitation email (system template `system.user_invite`). Module 07 replaces the rendering with
 * the DB template; the data passed here is the template's variable set.
 */
final class UserInvited extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Invitation $invitation,
        public readonly Tenant $tenant,
        public readonly string $acceptUrl,
        public readonly ?string $inviterName,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $hours = (int) round(now()->diffInHours($this->invitation->expires_at));

        return (new MailMessage)
            ->subject(__('You have been invited to :workspace', ['workspace' => $this->tenant->name]))
            ->greeting(__('Hello!'))
            ->line($this->inviterName !== null
                ? __(':inviter invited you to join :workspace.', ['inviter' => $this->inviterName, 'workspace' => $this->tenant->name])
                : __('You have been invited to join :workspace.', ['workspace' => $this->tenant->name]))
            ->action(__('Accept invitation'), $this->acceptUrl)
            ->line(__('This invitation expires in :hours hours.', ['hours' => $hours]))
            ->line(__('If you were not expecting this invitation, you can ignore this email.'));
    }
}
