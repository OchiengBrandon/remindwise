<?php

declare(strict_types=1);

namespace App\Domain\Audit\Support;

use App\Domain\Audit\Models\Activity;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/** Explicit audit entries for things model events don't capture (auth, permissions, lifecycle). */
final class Audit
{
    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @param  array<string, mixed>  $extra
     */
    public static function record(
        string $event,
        string $description,
        ?Model $subject = null,
        ?Authenticatable $causer = null,
        array $old = [],
        array $new = [],
        array $extra = [],
        ?string $tenantId = null,
    ): ?Activity {
        $properties = $extra;

        if ($old !== []) {
            $properties['old'] = $old;
        }

        if ($new !== []) {
            $properties['attributes'] = $new;
        }

        $logger = activity('audit')->event($event)->withProperties($properties);

        if ($subject instanceof Model) {
            $logger->performedOn($subject);
        }

        if ($causer instanceof Model) {
            $logger->causedBy($causer);
        }

        if ($tenantId !== null) {
            $logger->tap(static function (Activity $activity) use ($tenantId): void {
                $activity->tenant_id = $tenantId;
            });
        }

        $activity = $logger->log($description);

        return $activity instanceof Activity ? $activity : null;
    }
}
