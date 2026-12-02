<?php

declare(strict_types=1);

namespace App\Domain\Platform\Actions;

use App\Domain\Audit\Support\Audit;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Validation\ValidationException;

/** Lifecycle transitions with reasons and timestamps (spec 01 §3 tenants.status). */
final class ChangeTenantStatus
{
    public function handle(Tenant $tenant, TenantStatus $to, ?string $reason): Tenant
    {
        if (! $tenant->status->canTransitionTo($to)) {
            throw ValidationException::withMessages(['status' => __('A :from workspace cannot become :to.', ['from' => $tenant->status->value, 'to' => $to->value])]);
        }

        if ($to === TenantStatus::Suspended && ($reason === null || trim($reason) === '')) {
            throw ValidationException::withMessages(['reason' => __('Give a reason for suspending the workspace.')]);
        }

        $from = $tenant->status;

        $tenant->forceFill(match ($to) {
            TenantStatus::Suspended => ['status' => $to, 'suspended_at' => now(), 'suspension_reason' => $reason],
            TenantStatus::Active => ['status' => $to, 'suspended_at' => null, 'suspension_reason' => null],
            TenantStatus::Closed => ['status' => $to, 'closed_at' => now()],
            TenantStatus::Onboarding => ['status' => $to],
        })->save();

        Audit::record('status_changed', 'Workspace status changed', $tenant, auth('platform')->user(), ['status' => $from->value], ['status' => $to->value], ['reason' => $reason], $tenant->getKey());

        return $tenant;
    }
}
