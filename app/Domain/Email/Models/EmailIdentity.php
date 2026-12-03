<?php

declare(strict_types=1);

namespace App\Domain\Email\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use Carbon\CarbonImmutable;
use Database\Factories\EmailIdentityFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A "From" address the workspace sends as, optionally limited to message categories or a branch (spec 07 §2).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $domain_id
 * @property string|null $branch_id
 * @property string $from_name
 * @property string $from_email
 * @property string|null $reply_to
 * @property list<string>|null $categories_allowed
 * @property bool $is_default
 * @property string|null $signature_html
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read EmailDomain $domain
 */
#[UseFactory(EmailIdentityFactory::class)]
class EmailIdentity extends Model
{
    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<EmailIdentityFactory> */
    use HasFactory;

    protected $fillable = ['domain_id', 'branch_id', 'from_name', 'from_email', 'reply_to', 'categories_allowed', 'is_default', 'signature_html'];

    protected function casts(): array
    {
        return [
            'categories_allowed' => 'array',
            'is_default' => 'boolean',
        ];
    }

    /** @return BelongsTo<EmailDomain, $this> */
    public function domain(): BelongsTo
    {
        return $this->belongsTo(EmailDomain::class, 'domain_id');
    }

    /** True when this identity may send messages of $category (no list = any category). */
    public function allows(string $category): bool
    {
        return $this->categories_allowed === null || $this->categories_allowed === [] || in_array($category, $this->categories_allowed, true);
    }
}
