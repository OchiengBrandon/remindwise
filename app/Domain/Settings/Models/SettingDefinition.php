<?php

declare(strict_types=1);

namespace App\Domain\Settings\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Settings\Enums\SettingScope;
use App\Domain\Settings\Enums\SettingType;
use App\Models\Model;
use Carbon\CarbonImmutable;
use Database\Factories\SettingDefinitionFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Platform catalogue entry describing one configurable value (spec 02 §2). Seeded by each module,
 * editable by the platform owner.
 *
 * @property string $id
 * @property string $key
 * @property string $group
 * @property string|null $section
 * @property array<string, string> $label
 * @property array<string, string>|null $description
 * @property SettingType $type
 * @property array<string, mixed>|null $options
 * @property mixed $default_value
 * @property list<string> $scopes_allowed
 * @property bool $is_secret
 * @property bool $is_public
 * @property string $requires_permission
 * @property string|null $requires_feature
 * @property array<string, mixed>|null $validation
 * @property array<string, mixed>|null $ui_hint
 * @property int $sort_order
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[UseFactory(SettingDefinitionFactory::class)]
class SettingDefinition extends Model
{
    use Audited;

    /** @use HasFactory<SettingDefinitionFactory> */
    use HasFactory;

    protected $fillable = [
        'key', 'group', 'section', 'label', 'description', 'type', 'options', 'default_value', 'scopes_allowed',
        'is_secret', 'is_public', 'requires_permission', 'requires_feature', 'validation', 'ui_hint', 'sort_order', 'is_active',
    ];

    protected $attributes = [
        'section' => null, 'description' => null, 'options' => null, 'default_value' => null, 'is_secret' => false,
        'is_public' => false, 'requires_permission' => 'settings.manage', 'requires_feature' => null, 'validation' => null,
        'ui_hint' => null, 'sort_order' => 0, 'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'label' => 'array',
            'description' => 'array',
            'type' => SettingType::class,
            'options' => 'array',
            'default_value' => 'json',
            'scopes_allowed' => 'array',
            'is_secret' => 'boolean',
            'is_public' => 'boolean',
            'validation' => 'array',
            'ui_hint' => 'array',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // A secret can never be exposed to the frontend.
        static::saving(static function (self $definition): void {
            if ($definition->isSecret() && $definition->is_public) {
                throw new LogicException("Setting [{$definition->key}] is secret and cannot be public.");
            }
        });
    }

    /** @return HasMany<SettingValue, $this> */
    public function values(): HasMany
    {
        return $this->hasMany(SettingValue::class, 'definition_key', 'key');
    }

    /** @param Builder<self> $query */
    protected function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function allowsScope(SettingScope $scope): bool
    {
        return in_array($scope->value, $this->scopes_allowed, true);
    }

    /** Secret-typed definitions are always secret, whatever the flag says. */
    public function isSecret(): bool
    {
        return $this->is_secret || $this->type === SettingType::Secret;
    }

    public function labelFor(string $locale): string
    {
        return $this->label[$locale] ?? $this->label['en'] ?? $this->key;
    }

    public function descriptionFor(string $locale): ?string
    {
        return $this->description[$locale] ?? $this->description['en'] ?? null;
    }

    /**
     * Default values can be secret; they never reach the audit log.
     *
     * @return list<string>
     */
    protected function auditExcept(): array
    {
        return ['default_value'];
    }
}
