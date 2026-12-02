<?php

declare(strict_types=1);

namespace App\Domain\Ops\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Last-seen timestamp of a background process (scheduler, workers).
 *
 * @property string $name
 * @property CarbonImmutable $beat_at
 * @property array<string, mixed>|null $meta
 */
final class SystemHeartbeat extends Model
{
    public const string SCHEDULER = 'scheduler';

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'name';

    protected $keyType = 'string';

    protected $fillable = ['name', 'beat_at', 'meta'];

    protected function casts(): array
    {
        return ['beat_at' => 'immutable_datetime', 'meta' => 'array'];
    }
}
