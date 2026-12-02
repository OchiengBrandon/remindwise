<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Models;

use App\Models\Model;
use Carbon\CarbonImmutable;
use Database\Factories\TenantDomainFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A custom domain mapped to a tenant, verified with a DNS TXT record (spec 01 §4.3).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $domain
 * @property string $verification_token
 * @property CarbonImmutable|null $verified_at
 * @property CarbonImmutable|null $last_checked_at
 * @property bool $is_primary
 */
#[UseFactory(TenantDomainFactory::class)]
class TenantDomain extends Model
{
    /** @use HasFactory<TenantDomainFactory> */
    use HasFactory;

    protected $fillable = ['tenant_id', 'domain', 'verification_token', 'is_primary'];

    protected function casts(): array
    {
        return [
            'verified_at' => 'immutable_datetime',
            'last_checked_at' => 'immutable_datetime',
            'is_primary' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (TenantDomain $domain): void {
            $domain->domain = Str::lower(trim($domain->domain, " .\t\n"));

            if (! isset($domain->verification_token) || $domain->verification_token === '') {
                $domain->verification_token = Str::random(40);
            }
        });
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    /** DNS name the tenant must create the TXT record on. */
    public function txtRecordName(string $prefix): string
    {
        return $prefix.'.'.$this->domain;
    }

    /** Expected TXT record value. */
    public function txtRecordValue(string $prefix): string
    {
        return $prefix.'-verification='.$this->verification_token;
    }
}
