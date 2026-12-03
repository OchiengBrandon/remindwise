<?php

declare(strict_types=1);

namespace App\Domain\Email\Actions;

use App\Domain\Email\Support\EmailDriverRegistry;
use App\Domain\Messaging\Models\ChannelProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Creates or updates an email provider; blank secret fields keep the stored value; one default per workspace. */
final readonly class SaveEmailProvider
{
    public function __construct(private EmailDriverRegistry $drivers) {}

    /** @param array{driver_key: string, name: string, credentials?: array<string, string|null>|null, config?: array<string, mixed>|null, is_active: bool, is_default: bool} $data */
    public function handle(?ChannelProvider $provider, array $data): ChannelProvider
    {
        return DB::transaction(function () use ($provider, $data): ChannelProvider {
            $defaults = $this->drivers->get($data['driver_key'])->defaultConfig();
            $typed = array_filter($data['credentials'] ?? [], static fn (mixed $v): bool => is_string($v) && $v !== '');
            $attributes = [
                'channel' => 'email',
                'driver_key' => $data['driver_key'],
                'name' => $data['name'],
                'config' => [...$defaults, ...($provider->config ?? []), ...($data['config'] ?? [])],
                'is_active' => $data['is_active'],
                'is_default' => $data['is_default'],
            ];

            if (! $provider instanceof ChannelProvider) {
                $provider = ChannelProvider::query()->create([...$attributes, 'credentials' => $typed, 'dlr_secret' => Str::random(40)]);
            } else {
                $provider->update([...$attributes, 'credentials' => [...($provider->credentials ?? []), ...$typed]]);
            }

            $isOnly = ! ChannelProvider::query()->where('channel', 'email')->whereKeyNot($provider->id)->exists();
            if ($provider->is_default || $isOnly) {
                ChannelProvider::query()->where('channel', 'email')->whereKeyNot($provider->id)->update(['is_default' => false]);
                $provider->forceFill(['is_default' => true])->save();
            }

            return $provider;
        });
    }
}
