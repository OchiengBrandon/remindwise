<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model as EloquentModel;

/**
 * Base model for every Remindwise table: ULID primary keys (exposed ids), guarded mass assignment
 * (each model declares $fillable), UTC timestamps. Strictness (no lazy loading, no silently
 * discarded attributes) is switched on globally in AppServiceProvider outside production.
 */
abstract class Model extends EloquentModel
{
    use HasUlids;

    protected $dateFormat = 'Y-m-d H:i:s';
}
