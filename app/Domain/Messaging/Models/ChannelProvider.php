<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use Database\Factories\ChannelProviderFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

#[UseFactory(ChannelProviderFactory::class)]
class ChannelProvider extends Model
{
    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<ChannelProviderFactory> */
    use HasFactory;

    protected $fillable = ['channel', 'driver_key', 'name', 'credentials', 'config', 'default_sender_id', 'dlr_secret', 'is_active', 'is_default', 'health_status', 'health_checked_at', 'last_balance', 'last_balance_at'];

    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array',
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
