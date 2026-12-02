<?php

declare(strict_types=1);

namespace App\Domain\Settings\Models;

use App\Domain\Settings\Enums\SettingScope;
use App\Domain\Settings\Support\Scope;
use App\Models\Model;
use Carbon\CarbonImmutable;
use Database\Factories\SettingValueFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A value stored at one scope. Read and written only through the Settings service, which addresses
 * rows by explicit scope (platform rows have no tenant, so the tenant global scope does not apply).
 * Secret values hold an encrypted string.
 *
 * @property string $id
 * @property string $definition_key
 * @property SettingScope $scope_type
 * @property string $scope_id
 * @property mixed $value
 * @property string|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[UseFactory(SettingValueFactory::class)]
class SettingValue extends Model
{
    /** @use HasFactory<SettingValueFactory> */
    use HasFactory;

    protected $fillable = ['definition_key', 'scope_type', 'scope_id', 'value', 'updated_by'];

    protected $attributes = ['scope_id' => '', 'value' => null, 'updated_by' => null];

    protected $hidden = ['value'];

    protected function casts(): array
    {
        return ['scope_type' => SettingScope::class, 'value' => 'json'];
    }

    /** @return BelongsTo<SettingDefinition, $this> */
    public function definition(): BelongsTo
    {
        return $this->belongsTo(SettingDefinition::class, 'definition_key', 'key');
    }

    public function scope(): Scope
    {
        return new Scope($this->scope_type, $this->scope_id === '' ? null : $this->scope_id);
    }

    /** @param Builder<self> $query */
    protected function scopeAt(Builder $query, Scope $scope): void
    {
        $query->where('scope_type', $scope->type->value)->where('scope_id', $scope->storageId());
    }
}
