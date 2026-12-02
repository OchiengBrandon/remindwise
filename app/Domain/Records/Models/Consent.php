<?php

declare(strict_types=1);

namespace App\Domain\Records\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use Database\Factories\ConsentFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

#[UseFactory(ConsentFactory::class)]
class Consent extends Model
{
    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<ConsentFactory> */
    use HasFactory;

    protected $fillable = ['person_id', 'channel', 'category', 'status', 'source', 'evidence', 'recorded_by', 'recorded_at'];

    protected function casts(): array
    {
        return [
            'evidence' => 'array',
            'recorded_at' => 'immutable_datetime',
        ];
    }

    public $timestamps = false;
}
