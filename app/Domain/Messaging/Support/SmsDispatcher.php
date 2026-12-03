<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Support;

use App\Domain\Messaging\Data\OutboundSms;
use App\Domain\Messaging\Events\MessageStatusChanged;
use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Messaging\Models\Message;
use App\Domain\Messaging\Models\MessageEvent;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Support\Clock\Clock;
use App\Support\Facades\Settings;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Dispatch pipeline (spec 08 §6 steps 2–3): claim due messages, group by provider and sender, send in
 * batches, record provider ids, retry transport failures with the `messaging.retry.*` backoff.
 */
final readonly class SmsDispatcher
{
    public const string LOCK = 'remindwise:sms-dispatch';

    public function __construct(private DriverRegistry $drivers, private CurrentTenant $current, private Clock $clock) {}

    /** @return int messages handed to providers */
    public function run(int $limit = 500): int
    {
        $lock = Cache::lock(self::LOCK, 120);
        if (! $lock->get()) {
            return 0;
        }

        try {
            $sent = 0;
            $tenantIds = Message::acrossTenants()->whereIn('status', ['queued', 'scheduled'])->where('scheduled_for', '<=', $this->clock->now())->distinct()->pluck('tenant_id');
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

    private function forTenant(int $limit): int
    {
        if (Settings::get('messaging.paused')->bool()) {
            return 0;
        }

        $ids = Message::query()->whereIn('status', ['queued', 'scheduled'])->where('scheduled_for', '<=', $this->clock->now())->orderBy('scheduled_for')->limit($limit)->pluck('id');
        if ($ids->isEmpty()) {
            return 0;
        }
        // Atomic claim: only rows still waiting move to "sending".
        Message::query()->whereIn('id', $ids)->whereIn('status', ['queued', 'scheduled'])->update(['status' => 'sending', 'updated_at' => $this->clock->now()]);

        return $this->sendClaimed(Message::query()->whereIn('id', $ids)->where('status', 'sending')->get());
    }

    /**
     * Sends one waiting message right now, in this request: no cron, queue or dispatcher lock.
     * Used for sign-in codes. The atomic claim keeps the scheduler from sending it twice.
     */
    public function sendNow(Message $message): bool
    {
        $claimed = Message::query()->whereKey($message->id)->whereIn('status', ['queued', 'scheduled'])
            ->update(['status' => 'sending', 'updated_at' => $this->clock->now()]);

        return $claimed === 1 && $this->sendClaimed(Message::query()->whereKey($message->id)->get()) === 1;
    }

    /** @param Collection<int, Message> $messages rows already moved to "sending" */
    private function sendClaimed(Collection $messages): int
    {
        $sent = 0;
        foreach ($messages->groupBy(fn (Message $m): string => $m->provider_id.'|'.$m->sender_id) as $group) {
            $provider = ChannelProvider::query()->whereKey($group->first()?->provider_id)->where('is_active', true)->first()
                ?? ChannelProvider::query()->where('channel', 'sms')->where('is_active', true)->orderByDesc('is_default')->first();
            if ($provider === null) {
                $group->each(fn (Message $m) => $this->fail($m, 'no_provider', __('No active SMS provider is configured.'), false));

                continue;
            }

            $driver = $this->drivers->get($provider->driver_key);
            $size = max(1, (int) (($provider->config ?? [])['batch_size'] ?? 100));
            foreach ($group->chunk($size) as $chunk) {
                $sender = (string) ($chunk->first()->sender_id ?? $provider->default_sender_id ?? '');
                $batch = array_values($chunk->map(fn (Message $m): OutboundSms => new OutboundSms($m->id, $m->to_address, $m->body_rendered, $m->encoding === 'UCS2'))->all());

                try {
                    $result = $driver->send($provider, $sender, $batch);
                } catch (Throwable $e) {
                    Log::error('sms driver crashed', ['driver' => $provider->driver_key, 'error' => $e->getMessage()]);
                    $chunk->each(fn (Message $m) => $this->fail($m, 'driver_error', $e->getMessage(), true));

                    continue;
                }

                foreach ($chunk as $message) {
                    if (array_key_exists($message->id, $result->accepted)) {
                        $message->forceFill([
                            'status' => 'submitted', 'provider_id' => $provider->id, 'sender_id' => $sender,
                            'provider_message_id' => $result->accepted[$message->id], 'submitted_at' => $this->clock->now(),
                            'attempts' => $message->attempts + 1,
                        ])->save();
                        $this->event($message, 'submitted', ['provider_message_id' => $result->accepted[$message->id]]);
                        if ($provider->driver_key === 'log' && (($provider->config ?? [])['mark_delivered'] ?? true)) {
                            $this->deliver($message, 'delivered', 'LOG', null);
                        }
                        $sent++;
                    } else {
                        $f = $result->failed[$message->id] ?? ['code' => 'no_result', 'message' => '', 'retryable' => false];
                        $this->fail($message, $f['code'], $f['message'], $f['retryable']);
                    }
                }
            }
        }

        return $sent;
    }

    /** Applies a delivery report to a message. */
    public function deliver(Message $message, string $status, string $raw, ?string $error): void
    {
        $now = $this->clock->now();
        $message->forceFill(array_filter([
            'status' => $status,
            'provider_status_raw' => $raw,
            'delivered_at' => $status === 'delivered' ? $now : null,
            'failed_at' => in_array($status, ['failed', 'rejected', 'expired'], true) ? $now : null,
            'last_error_code' => $error,
        ], static fn (mixed $v): bool => $v !== null))->save();
        $this->event($message, 'dlr', ['status' => $status, 'raw' => $raw, 'error' => $error]);
        event(new MessageStatusChanged($message));
    }

    private function fail(Message $message, string $code, string $error, bool $retryable): void
    {
        $attempts = $message->attempts + 1;
        $max = Settings::get('messaging.retry.max_attempts')->int();
        $backoff = Settings::get('messaging.retry.backoff')->array();

        if ($retryable && $attempts < $max) {
            $delay = (int) ($backoff[$attempts - 1] ?? end($backoff) ?: 60);
            $message->forceFill(['status' => 'queued', 'attempts' => $attempts, 'scheduled_for' => $this->clock->now()->addSeconds($delay), 'last_error_code' => $code, 'last_error_message' => mb_substr($error, 0, 500)])->save();
            $this->event($message, 'retry', ['code' => $code, 'error' => $error, 'in_seconds' => $delay]);

            return;
        }

        $message->forceFill(['status' => 'failed', 'attempts' => $attempts, 'failed_at' => $this->clock->now(), 'last_error_code' => $code, 'last_error_message' => mb_substr($error, 0, 500)])->save();
        $this->event($message, 'failed', ['code' => $code, 'error' => $error]);
        event(new MessageStatusChanged($message));
    }

    /** @param array<string, mixed> $data */
    private function event(Message $message, string $type, array $data = []): void
    {
        MessageEvent::query()->create(['message_id' => $message->id, 'type' => $type, 'at' => $this->clock->now(), 'data' => $data]);
    }
}
