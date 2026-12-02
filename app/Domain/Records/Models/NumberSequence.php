<?php

declare(strict_types=1);

namespace App\Domain\Records\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use Database\Factories\NumberSequenceFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

#[UseFactory(NumberSequenceFactory::class)]
class NumberSequence extends Model
{
    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<NumberSequenceFactory> */
    use HasFactory;

    protected $fillable = ['entity_key', 'period', 'next_value'];

    protected function casts(): array
    {
        return [
            'next_value' => 'integer',
        ];
    }
}
