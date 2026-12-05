<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use Carbon\CarbonImmutable;
use Database\Factories\ChannelProviderFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * @property string $id
 * @property string $id
 * @property string $tenant_id
 * @property string $channel
 * @property string $driver_key
 * @property string $name
 * @property array<string, mixed>|null $credentials
 * @property array<string, mixed>|null $config
 * @property string|null $default_sender_id
 * @property string $dlr_secret
 * @property bool $is_active
 * @property bool $is_default
 * @property string $health_status
 * @property CarbonImmutable|null $health_checked_at
 * @property array<string, mixed>|null $last_balance
 * @property CarbonImmutable|null $last_balance_at
 * @property CarbonImmutable|null $last_dlr_at
 * @property CarbonImmutable|null $last_inbound_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[UseFactory(ChannelProviderFactory::class)]
class ChannelProvider extends Model
{
    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<ChannelProviderFactory> */
    use HasFactory;

    protected $fillable = ['channel', 'driver_key', 'name', 'credentials', 'config', 'default_sender_id', 'dlr_secret', 'is_active', 'is_default', 'health_status', 'health_checked_at', 'last_balance', 'last_balance_at', 'last_dlr_at', 'last_inbound_at'];

    /** False when the provider cannot push delivery reports: accepted messages then count as sent. */
    public function waitsForDeliveryReports(): bool
    {
        return (($this->config ?? [])['dlr_mode'] ?? 'callback') !== 'none';
    }

    public function deliveryReportUrl(): string
    {
        return route('webhooks.sms.dlr', ['provider' => $this->id, 'secret' => $this->dlr_secret]);
    }

    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array',
            'last_dlr_at' => 'immutable_datetime',
            'last_inbound_at' => 'immutable_datetime',
            'config' => 'array',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'health_checked_at' => 'immutable_datetime',
            'last_balance' => 'array',
            'last_balance_at' => 'immutable_datetime',
        ];
    }

    protected $hidden = ['credentials', 'dlr_secret'];

    /** @return list<string> */
    protected function auditExcept(): array
    {
        return ['credentials', 'dlr_secret', 'last_balance', 'last_balance_at', 'health_checked_at', 'health_status'];
    }
}
