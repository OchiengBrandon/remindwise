<?php

declare(strict_types=1);

namespace App\Domain\Identity\Models;

use App\Models\Contracts\PlatformOwned;
use App\Models\Model;
use Carbon\CarbonImmutable;

/**
 * A one-time SMS code for the second sign-in step. Belongs to a user, sent through the SMS provider
 * of `tenant_id`; not tenant-scoped because it is used before any workspace is entered.
 *
 * @property string $id
 * @property string $user_id
 * @property string $tenant_id
 * @property string $phone_hash
 * @property string $code_hash
 * @property CarbonImmutable $expires_at
 * @property int $attempts
 * @property CarbonImmutable|null $consumed_at
 * @property CarbonImmutable|null $created_at
 */
class LoginCode extends Model implements PlatformOwned
{
    protected $fillable = ['user_id', 'tenant_id', 'phone_hash', 'code_hash', 'expires_at', 'attempts', 'consumed_at'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'consumed_at' => 'immutable_datetime',
            'attempts' => 'integer',
        ];
    }
}
