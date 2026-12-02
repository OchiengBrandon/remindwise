<?php

declare(strict_types=1);

namespace App\Domain\Settings\Models;

use App\Domain\Settings\Enums\SettingScope;
use App\Models\Model;
use Carbon\CarbonImmutable;
use Database\Factories\SettingValueHistoryFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use LogicException;

/**
 * Append-only change log of setting values (spec 02 §2). Secret values are stored masked.
 *
 * @property string $id
 * @property string $definition_key
 * @property SettingScope $scope_type
 * @property string $scope_id
 * @property mixed $old_value
 * @property mixed $new_value
 * @property string|null $changed_by_type
 * @property string|null $changed_by
 * @property CarbonImmutable $changed_at
 * @property string|null $reason
 */
#[UseFactory(SettingValueHistoryFactory::class)]
class SettingValueHistory extends Model
{
    /** @use HasFactory<SettingValueHistoryFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $table = 'setting_value_history';

    protected $fillable = ['definition_key', 'scope_type', 'scope_id', 'old_value', 'new_value', 'changed_by_type', 'changed_by', 'changed_at', 'reason'];

    protected $attributes = ['scope_id' => '', 'old_value' => null, 'new_value' => null, 'changed_by_type' => null, 'changed_by' => null, 'reason' => null];

    protected function casts(): array
    {
        return ['scope_type' => SettingScope::class, 'old_value' => 'json', 'new_value' => 'json', 'changed_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(static fn (): never => throw new LogicException('Setting history is append-only.'));
        static::deleting(static fn (): never => throw new LogicException('Setting history is append-only.'));
    }
}
