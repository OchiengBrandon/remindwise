<?php

declare(strict_types=1);

namespace App\Domain\Email\Support;

use App\Domain\Email\Data\OutboundEmail;
use App\Domain\Email\Models\EmailMessageDetail;
use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Messaging\Models\Message;
use App\Domain\Messaging\Support\OutboxRecorder;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Support\Clock\Clock;
use App\Support\Facades\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Email side of the dispatch pipeline (spec 07 §4): claim due email messages per workspace and hand
 * each to that workspace's provider. Accepted = "sent"; delivery, bounces and opens come from webhooks.
 */
final readonly class EmailDispatcher
{
    public const string LOCK = 'remindwise:email-dispatch';

    public function __construct(
        private EmailDriverRegistry $drivers,
        private CurrentTenant $current,
        private Clock $clock,
        private OutboxRecorder $recorder,
        private EmailContent $content,
    ) {}

    /** @return int emails handed to providers */
    public function run(int $limit = 200): int
    {
        $lock = Cache::lock(self::LOCK, 120);
        if (! $lock->get()) {
            return 0;
        }

        try {
            $sent = 0;
            $tenantIds = Message::acrossTenants()->where('channel', 'email')->whereIn('status', ['queued', 'scheduled'])
                ->where('scheduled_for', '<=', $this->clock->now())->distinct()->pluck('tenant_id');
            foreach (Tenant::query()->whereIn('id', $tenantIds)->get() as $tenant) {
                try {
                    $sent += $this->current->runAs($tenant, fn (): int => $this->forTenant($limit));
                } catch (Throwable $e) {
                    report($e);
                }
            }

            return $sent;
        } finally {
            $lock->release();
        }
    }

    /** Sends one waiting email right now (test sends), with the same atomic claim. */
    public function sendNow(Message $message): bool
    {
        $claimed = Message::query()->whereKey($message->id)->whereIn('status', ['queued', 'scheduled'])
            ->update(['status' => 'sending', 'updated_at' => $this->clock->now()]);

        return $claimed === 1 && $this->send(Message::query()->whereKey($message->id)->firstOrFail());
    }

    private function forTenant(int $limit): int
    {
        if (Settings::get('messaging.paused')->bool()) {
            return 0;
        }

        $ids = Message::query()->where('channel', 'email')->whereIn('status', ['queued', 'scheduled'])
            ->where('scheduled_for', '<=', $this->clock->now())->orderBy('scheduled_for')->limit($limit)->pluck('id');
        if ($ids->isEmpty()) {
            return 0;
        }
        Message::query()->whereIn('id', $ids)->whereIn('status', ['queued', 'scheduled'])->update(['status' => 'sending', 'updated_at' => $this->clock->now()]);

        $sent = 0;
        foreach (Message::query()->whereIn('id', $ids)->where('status', 'sending')->get() as $message) {
            $sent += $this->send($message) ? 1 : 0;
        }

        return $sent;
    }

    private function send(Message $message): bool
    {
        $detail = EmailMessageDetail::query()->where('message_id', $message->id)->first();
        if ($detail === null || $detail->from_email === '') {
            $this->recorder->fail($message, 'no_sender', __('No sender address is set up for this email.'), false);

            return false;
        }

        $provider = ChannelProvider::query()->whereKey($message->provider_id)->where('channel', 'email')->where('is_active', true)->first()
            ?? ChannelProvider::query()->where('channel', 'email')->where('is_active', true)->orderByDesc('is_default')->first();
        if ($provider === null) {
            $this->recorder->fail($message, 'no_provider', __('No active email provider is configured.'), false);

            return false;
        }

        $email = new OutboundEmail(
            reference: $message->id,
            fromEmail: $detail->from_email,
            fromName: $detail->from_name,
            to: $detail->to,
            subject: $detail->subject,
            html: $this->content->html($detail),
            text: (string) $detail->text_body,
            replyTo: $detail->reply_to,
            cc: $detail->cc ?? [],
            bcc: $detail->bcc ?? [],
            headers: ['X-Entity-Ref-ID' => $message->id],
        );

        try {
            $result = $this->drivers->get($provider->driver_key)->send($provider, $email);
        } catch (EmailSendFailed $e) {
            $this->recorder->fail($message, $e->errorCode, $e->getMessage(), $e->retryable);

            return false;
        } catch (Throwable $e) {
            Log::error('email driver crashed', ['driver' => $provider->driver_key, 'error' => $e->getMessage()]);
            $this->recorder->fail($message, 'driver_error', $e->getMessage(), true);

            return false;
        }

        $message->forceFill([
            'status' => 'sent', 'provider_id' => $provider->id, 'provider_message_id' => mb_substr($result->providerMessageId, 0, 100),
            'submitted_at' => $this->clock->now(), 'attempts' => $message->attempts + 1,
        ])->save();
        $detail->forceFill(['provider_message_id' => $result->providerMessageId, 'smtp_message_id' => $result->smtpMessageId])->save();
        $this->recorder->event($message, 'sent', ['provider' => $provider->driver_key, 'provider_message_id' => $result->providerMessageId]);
        if ($provider->driver_key === 'log' && (bool) (($provider->config ?? [])['mark_delivered'] ?? true)) {
            $this->recorder->deliver($message, 'delivered', 'LOG', null);
        }

        return true;
    }
}
