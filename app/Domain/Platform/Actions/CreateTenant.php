<?php

declare(strict_types=1);

namespace App\Domain\Platform\Actions;

use App\Domain\Identity\Actions\InviteUser;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\BusinessPacks;
use Illuminate\Support\Facades\DB;

/** Platform creates a tenant in `onboarding` and invites its owner (spec 01 §6 Platform → Tenants). */
final readonly class CreateTenant
{
    public function __construct(private InviteUser $invite) {}

    /** @param array{name: string, slug: string, business_type_key: string, timezone: string, plan_id: string|null, trial_days: int|null, owner_email: string} $data */
    public function handle(array $data, PlatformUser $operator): Tenant
    {
        $tenant = DB::transaction(static fn (): Tenant => Tenant::query()->create([
            'name' => $data['name'],
            'slug' => $data['slug'],
            'business_type_key' => $data['business_type_key'],
            'timezone' => $data['timezone'],
            'plan_id' => $data['plan_id'],
            'status' => TenantStatus::Onboarding,
            'onboarding_state' => ['step' => 'business_details', 'completed' => []],
            'trial_ends_at' => $data['trial_days'] !== null ? now()->addDays($data['trial_days']) : null,
        ]));

        // The business type's pack seeds wording, lists, templates and reminders (spec 19).
        BusinessPacks::apply($tenant);

        $this->invite->handle($tenant, null, $data['owner_email'], [], null, null, asOwner: true, inviterName: $operator->name);

        return $tenant;
    }
}
