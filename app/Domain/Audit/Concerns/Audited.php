<?php

declare(strict_types=1);

namespace App\Domain\Audit\Concerns;

use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Audit every create/update/delete of the model (spec 01 §7, CLAUDE.md Golden Rule 5).
 * Only changed attributes are stored; secrets and hidden attributes are never logged.
 */
trait Audited
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('audit')
            ->logAll()
            ->logExcept(array_merge($this->getHidden(), [
                'password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes',
                'token_hash', 'updated_at', 'created_at',
            ], $this->auditExcept()))
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn (string $event): string => class_basename(static::class).' '.$event);
    }

    /** @return list<string> additional attributes to keep out of the audit trail */
    protected function auditExcept(): array
    {
        return [];
    }
}
