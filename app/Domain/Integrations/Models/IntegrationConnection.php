<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use Carbon\CarbonImmutable;
use Database\Factories\IntegrationConnectionFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A workspace's connection to one integration (spec 13 §1). Credentials and OAuth tokens are
 * encrypted at rest and never leave the server.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $definition_key
 * @property string $name
 * @property string $status
 * @property array<string, mixed>|null $credentials
 * @property array<string, mixed>|null $config
 * @property array{access_token?: string, refresh_token?: string, expires_at?: int, scopes?: string}|null $oauth_tokens
 * @property string $webhook_secret
 * @property CarbonImmutable|null $last_success_at
 * @property string|null $last_error
 * @property CarbonImmutable|null $last_error_at
 * @property int $consecutive_failures
 * @property string|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[UseFactory(IntegrationConnectionFactory::class)]
class IntegrationConnection extends Model
{
    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<IntegrationConnectionFactory> */
    use HasFactory;

    public const string CONNECTED = 'connected';

    public const string ERROR = 'error';

    public const string DISCONNECTED = 'disconnected';

    public const string PENDING_AUTH = 'pending_auth';

    protected $fillable = ['definition_key', 'name', 'status', 'credentials', 'config', 'oauth_tokens', 'webhook_secret', 'last_success_at', 'last_error', 'last_error_at', 'consecutive_failures', 'created_by'];

    protected $hidden = ['credentials', 'oauth_tokens', 'webhook_secret'];

    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array',
            'oauth_tokens' => 'encrypted:array',
            'config' => 'array',
            'last_success_at' => 'immutable_datetime',
            'last_error_at' => 'immutable_datetime',
            'consecutive_failures' => 'integer',
        ];
    }

    /** @return list<string> */
    protected function auditExcept(): array
    {
        return ['credentials', 'oauth_tokens', 'webhook_secret', 'last_success_at', 'last_error', 'last_error_at', 'consecutive_failures'];
    }

    public function credential(string $key): ?string
    {
        $value = ($this->credentials ?? [])[$key] ?? null;

        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return ($this->config ?? [])[$key] ?? $default;
    }

    public function isLive(): bool
    {
        return in_array($this->status, [self::CONNECTED, self::ERROR], true);
    }

    /** @return HasMany<IntegrationMapping, $this> */
    public function mappings(): HasMany
    {
        return $this->hasMany(IntegrationMapping::class, 'connection_id')->orderBy('sort_order');
    }

    /** @return HasMany<IntegrationSyncRun, $this> */
    public function syncRuns(): HasMany
    {
        return $this->hasMany(IntegrationSyncRun::class, 'connection_id');
    }

    /** @return HasMany<IntegrationLog, $this> */
    public function logs(): HasMany
    {
        return $this->hasMany(IntegrationLog::class, 'connection_id');
    }
}
