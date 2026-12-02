<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use Database\Factories\MessageEventFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

#[UseFactory(MessageEventFactory::class)]
class MessageEvent extends Model
{
    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<MessageEventFactory> */
    use HasFactory;

    protected $fillable = ['message_id', 'type', 'at', 'data'];

    protected function casts(): array
    {
        return [
            'at' => 'immutable_datetime',
            'data' => 'array',
        ];
    }

    public $timestamps = false;
}
