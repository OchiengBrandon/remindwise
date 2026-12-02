<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use Database\Factories\SmsTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

#[UseFactory(SmsTemplateFactory::class)]
class SmsTemplate extends Model
{
    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<SmsTemplateFactory> */
    use HasFactory;

    protected $fillable = ['key', 'language', 'name', 'category', 'body', 'is_active', 'version'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'version' => 'integer',
        ];
    }
}
