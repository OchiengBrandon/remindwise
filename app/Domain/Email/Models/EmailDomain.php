<?php

declare(strict_types=1);

namespace App\Domain\Email\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use Carbon\CarbonImmutable;
use Database\Factories\EmailDomainFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A sending domain and the state of its DNS records (spec 07 §2).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $domain
 * @property string|null $provider_id
 * @property string $spf_status
 * @property string $dkim_status
 * @property string $dmarc_status
 * @property string $return_path_status
 * @property string $mx_status
 * @property list<array{type: string, host: string, value: string, purpose: string, status: string}>|null $verification_records
 * @property CarbonImmutable|null $last_checked_at
 * @property CarbonImmutable|null $verified_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read ChannelProvider|null $provider
 */
#[UseFactory(EmailDomainFactory::class)]
class EmailDomain extends Model
{
    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<EmailDomainFactory> */
    use HasFactory;

    protected $fillable = ['domain', 'provider_id', 'spf_status', 'dkim_status', 'dmarc_status', 'return_path_status', 'mx_status', 'verification_records', 'last_checked_at', 'verified_at'];

    protected function casts(): array
    {
        return [
            'verification_records' => 'array',
            'last_checked_at' => 'immutable_datetime',
            'verified_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<ChannelProvider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(ChannelProvider::class, 'provider_id');
    }

    /** @return HasMany<EmailIdentity, $this> */
    public function identities(): HasMany
    {
        return $this->hasMany(EmailIdentity::class, 'domain_id');
    }
}
