<?php

declare(strict_types=1);

namespace App\Domain\Records\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Messaging\Support\Audience;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use Database\Factories\GroupFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A named set of people (spec 04 §3). `static` groups keep explicit members; `dynamic` groups carry
 * an audience rule (see {@see Audience}) and resolve their members when used.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string|null $description
 * @property string $type
 * @property string $entity_scope
 * @property string|null $rule
 * @property string|null $color
 * @property int $member_count_cached
 * @property array<string, mixed>|null $remote_sync
 * @property bool $is_archived
 * @property string|null $created_by
 */
#[UseFactory(GroupFactory::class)]
class Group extends Model
{
    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<GroupFactory> */
    use HasFactory;

    public const string STATIC = 'static';

    public const string DYNAMIC = 'dynamic';

    public const string MEMBER_PERSON = 'person';

    protected $fillable = ['name', 'description', 'type', 'entity_scope', 'rule', 'color', 'member_count_cached', 'remote_sync', 'is_archived', 'created_by'];

    protected function casts(): array
    {
        return [
            'member_count_cached' => 'integer',
            'remote_sync' => 'array',
            'is_archived' => 'boolean',
        ];
    }

    /** @return HasMany<GroupMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(GroupMember::class);
    }

    /** @return BelongsToMany<Person, $this> */
    public function people(): BelongsToMany
    {
        return $this->belongsToMany(Person::class, 'group_members', 'group_id', 'member_id')
            ->wherePivot('member_type', self::MEMBER_PERSON);
    }

    public function isDynamic(): bool
    {
        return $this->type === self::DYNAMIC;
    }

    /**
     * Messageable people in the group right now (active, with a phone).
     *
     * @return Builder<Person>
     */
    public function audience(): Builder
    {
        if ($this->isDynamic()) {
            return Audience::query((string) $this->rule);
        }

        return Audience::query('all_people')->whereIn('id', $this->members()->where('member_type', self::MEMBER_PERSON)->select('member_id'));
    }

    /** Current member count: dynamic groups re-evaluate, static groups count rows. */
    public function liveCount(): int
    {
        return $this->isDynamic()
            ? Audience::query((string) $this->rule)->count()
            : $this->members()->count();
    }

    /** @param Builder<self> $query */
    protected function scopeActive(Builder $query): void
    {
        $query->where('is_archived', false);
    }
}
