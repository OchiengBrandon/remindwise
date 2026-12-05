<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Support;

use App\Domain\Messaging\Data\ConnectionTest;
use App\Domain\Messaging\Models\ChannelProvider;
use App\Support\Clock\Clock;
use App\Support\Facades\Settings;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Keeps a provider's credit balance and health fresh: asked of the provider after sends and while a
 * screen showing it is open, at most every `messaging.balance_refresh_seconds`. Saving the balance
 * moves the `balance` live stamp, so open screens show the new figure by themselves.
 */
final readonly class ProviderBalance
{
    /** Seconds two refreshes of one provider are kept apart even when forced (concurrent sends). */
    private const int MIN_GAP_SECONDS = 3;

    public function __construct(private DriverRegistry $drivers, private Clock $clock) {}

    /** Asks the provider now and stores health + balance. */
    public function check(ChannelProvider $provider): ConnectionTest
    {
        try {
            $result = $this->drivers->get($provider->driver_key)->test($provider);
        } catch (Throwable $e) {
            $result = new ConnectionTest(false, $e->getMessage());
        }

        $provider->forceFill([
            'health_status' => $result->ok ? 'healthy' : 'down',
            'health_checked_at' => $this->clock->now(),
            'last_balance' => $result->balance !== null ? ['amount' => $result->balance] : $provider->last_balance,
            'last_balance_at' => $result->balance !== null ? $this->clock->now() : $provider->last_balance_at,
        ])->save();

        return $result;
    }

    /**
     * Refreshes when the stored figure is older than the setting (or always with `$force`, e.g. right
     * after a send), never more than once every few seconds per provider.
     */
    public function refresh(ChannelProvider $provider, bool $force = false): void
    {
        if (! $provider->is_active || $provider->channel !== 'sms') {
            return;
        }

        $checked = $provider->health_checked_at;
        $maxAge = Settings::get('messaging.balance_refresh_seconds')->int();
        if (! $force && $checked !== null && $checked->diffInSeconds($this->clock->now()) < $maxAge) {
            return;
        }

        if (! Cache::add('provider-balance:'.$provider->id, true, self::MIN_GAP_SECONDS)) {
            return;
        }

        $this->check($provider);
    }

    /** Refreshes the workspace's default SMS provider after the response is sent, when its figure is old. */
    public function refreshDefaultAfterResponse(): void
    {
        $provider = ChannelProvider::query()->where('channel', 'sms')->where('is_active', true)->orderByDesc('is_default')->first();
        if ($provider === null) {
            return;
        }

        app()->terminating(fn () => $this->refresh($provider));
    }
}
