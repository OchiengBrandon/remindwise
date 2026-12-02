<?php

declare(strict_types=1);

namespace App\Domain\Scheduling\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Records\Models\Person;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use Database\Factories\VisitFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[UseFactory(VisitFactory::class)]
class Visit extends Model
{
    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<VisitFactory> */
    use HasFactory;

    protected $fillable = ['branch_id', 'person_id', 'appointment_id', 'visit_type_key', 'visited_at', 'primary_user_id', 'outcome_key', 'recall_interval', 'recall_due_at', 'notes'];

    protected function casts(): array
    {
        return [
            'visited_at' => 'immutable_datetime',
            'recall_due_at' => 'immutable_date',
            'notes' => 'encrypted',
        ];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
