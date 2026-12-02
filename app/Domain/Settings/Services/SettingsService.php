<?php

declare(strict_types=1);

namespace App\Domain\Settings\Services;

use App\Domain\Audit\Support\Audit;
use App\Domain\Identity\Http\Controllers\PreferenceController;
use App\Domain\Identity\Models\Membership;
use App\Domain\Identity\Support\CurrentMembership;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Settings\Contracts\SettingStore;
use App\Domain\Settings\Data\ResolvedSetting;
use App\Domain\Settings\Enums\SettingScope;
use App\Domain\Settings\Enums\SettingType;
use App\Domain\Settings\Exceptions\ScopeNotAllowed;
use App\Domain\Settings\Features\SettingsFeatureDriver;
use App\Domain\Settings\Models\SettingDefinition;
use App\Domain\Settings\Models\SettingValueHistory;
use App\Domain\Settings\Support\Scope;
use App\Domain\Settings\Support\SecretValues;
use App\Domain\Settings\Support\SettingCaster;
use App\Domain\Settings\Support\SettingValidator;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use App\Support\Clock\Clock;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Pennant\Feature;

/**
 * The single source of configurable values (spec 02 §3).
 *
 *   Settings::get('sms.max_segments')->int();                         // current context
 *   Settings::for($tenant, $branch, $user)->get('messaging.quiet_hours.window')->timeRange();
 *   Settings::set('branding.primary_color', '#0EA5E9', Scope::tenant($tenant));
 *   Settings::reset('branding.primary_color', Scope::tenant($tenant));
 *   Settings::explain('messaging.paused');
 */
final class SettingsService
{
    private ?ScopedSettings $current = null;

    private ?string $currentKey = null;

    public function __construct(
        private readonly SettingStore $store,
        private readonly SettingCaster $caster,
        private readonly SettingValidator $validator,
        private readonly CurrentTenant $tenant,
        private readonly Clock $clock,
        private readonly SecretValues $secrets,
    ) {}

    public function for(Tenant|string|null $tenant = null, Branch|string|null $branch = null, User|string|null $user = null): ScopedSettings
    {
        $chain = [];
        if ($user !== null) {
            $chain[] = Scope::user($user);
        }
        if ($branch !== null) {
            $chain[] = Scope::branch($branch);
        }
        if ($tenant !== null) {
            $chain[] = Scope::tenant($tenant);
        }
        $chain[] = Scope::platform();

        return new ScopedSettings($this->store, $this->caster, $this->secrets, $chain);
    }

    /** Platform-level view (platform value or default), e.g. for the product name. */
    public function platform(): ScopedSettings
    {
        return $this->for();
    }

    /** The request's context: signed-in user, active branch, current tenant. */
    public function current(): ScopedSettings
    {
        // Rebuilt whenever the tenant or user changes (runAs, sign-in, workers handling many tenants).
        $key = ($this->tenant->id() ?? '-').'|'.($this->userId() ?? '-');
        if (! $this->current instanceof ScopedSettings || $this->currentKey !== $key) {
            $this->current = $this->for($this->tenant->id(), $this->activeBranchId(), $this->userId());
            $this->currentKey = $key;
        }

        return $this->current;
    }

    public function get(string $key): ResolvedSetting
    {
        return $this->current()->get($key);
    }

    public function value(string $key): mixed
    {
        return $this->current()->value($key);
    }

    /** @return list<array{scope: string, scope_id: string|null, allowed: bool, present: bool, value: mixed, winner: bool}> */
    public function explain(string $key): array
    {
        return $this->current()->explain($key);
    }

    public function definition(string $key): SettingDefinition
    {
        return $this->platform()->definition($key);
    }

    /**
     * Stores a value at one scope after checking the scope is allowed and the value is valid.
     *
     * @throws ValidationException|ScopeNotAllowed
     */
    public function set(string $key, mixed $value, Scope $scope, ?string $reason = null): void
    {
        $definition = $this->definition($key);
        if (! $definition->allowsScope($scope->type)) {
            throw ScopeNotAllowed::for($key, $scope);
        }

        // Keyword lists accept loose input ("stop, ndio") and are validated in canonical form.
        if ($definition->type === SettingType::KeywordList && $value !== null) {
            $value = SettingCaster::keywords($value);
        }

        $this->validator->validate($definition, $value);
        $raw = $this->caster->normalise($definition, $value);
        $before = $this->store->values($scope);
        $exists = array_key_exists($key, $before);
        $old = $exists ? $this->plain($definition, $before[$key]) : null;

        if ($exists && $this->same($old, $raw)) {
            return;
        }

        $stored = $definition->isSecret() ? $this->secrets->encrypt($raw) : $raw;

        DB::transaction(function () use ($definition, $scope, $stored, $old, $raw, $reason): void {
            $this->store->put($definition->key, $scope, $stored, $this->actorId());
            $this->record($definition, $scope, $old, $raw, $reason, 'setting_changed');
        });
        $this->afterWrite($definition);
    }

    /** Removes the value at one scope so the next level up applies again. */
    public function reset(string $key, Scope $scope, ?string $reason = null): void
    {
        $definition = $this->definition($key);
        $before = $this->store->values($scope);

        if (! array_key_exists($key, $before)) {
            return;
        }

        $old = $this->plain($definition, $before[$key]);

        DB::transaction(function () use ($definition, $scope, $old, $reason): void {
            $this->store->forget($definition->key, $scope);
            $this->record($definition, $scope, $old, null, $reason, 'setting_reset');
        });
        $this->afterWrite($definition);
    }

    private function afterWrite(SettingDefinition $definition): void
    {
        $this->current = null;

        // Pennant memoises flags per request; a flag change must show immediately.
        if (str_starts_with($definition->key, SettingsFeatureDriver::PREFIX)) {
            Feature::flushCache();
        }
    }

    /** Forget the per-request context (after a branch switch, sign-in, or in long-running workers). */
    public function refresh(): void
    {
        $this->current = null;
    }

    /** Equality that ignores JSON object key order (databases may reorder keys). */
    private function same(mixed $a, mixed $b): bool
    {
        $canon = static function (mixed $v) use (&$canon): mixed {
            if (! is_array($v)) {
                return $v;
            }
            if (! array_is_list($v)) {
                ksort($v);
            }

            return array_map($canon, $v);
        };

        return $canon($a) === $canon($b);
    }

    /** Stored value in plain form (decrypted for secrets). */
    private function plain(SettingDefinition $definition, mixed $stored): mixed
    {
        return $definition->isSecret() ? $this->secrets->decrypt($stored, $definition->key) : $stored;
    }

    private function record(SettingDefinition $definition, Scope $scope, mixed $old, mixed $new, ?string $reason, string $event): void
    {
        [$actorType, $actorId] = $this->actor();

        if ($definition->isSecret()) {
            $old = SecretValues::mask($old);
            $new = SecretValues::mask($new);
        }

        SettingValueHistory::query()->create([
            'definition_key' => $definition->key,
            'scope_type' => $scope->type,
            'scope_id' => $scope->storageId(),
            'old_value' => $old,
            'new_value' => $new,
            'changed_by_type' => $actorType,
            'changed_by' => $actorId,
            'changed_at' => $this->clock->now(),
            'reason' => $reason,
        ]);

        Audit::record(
            $event,
            $event === 'setting_reset' ? 'Setting reset to inherited value' : 'Setting changed',
            $definition,
            Auth::guard('web')->user() ?? Auth::guard('platform')->user(),
            ['value' => $old],
            ['value' => $new],
            ['key' => $definition->key, 'scope' => $scope->type->value, 'scope_id' => $scope->id, 'reason' => $reason],
            tenantId: $this->tenantIdOf($scope),
        );
    }

    /** Tenant the audit entry belongs to, so tenant admins see their own changes. */
    private function tenantIdOf(Scope $scope): ?string
    {
        return match ($scope->type) {
            SettingScope::Tenant => $scope->id,
            SettingScope::Branch => $this->tenant->withoutTenant(static fn (): ?string => Branch::query()->whereKey($scope->id)->value('tenant_id')),
            SettingScope::User => $this->tenant->id(),
            SettingScope::Platform => null,
        };
    }

    /** @return array{0: string, 1: string|null} */
    private function actor(): array
    {
        $user = Auth::guard('web')->user();
        if ($user instanceof User) {
            return ['user', $user->id];
        }

        $operator = Auth::guard('platform')->user();

        return $operator instanceof PlatformUser ? ['platform_user', $operator->id] : ['system', null];
    }

    private function actorId(): ?string
    {
        return $this->actor()[1];
    }

    private function userId(): ?string
    {
        $user = Auth::guard('web')->user();

        return $user instanceof User ? $user->id : null;
    }

    /** The branch picked in the branch switcher, if the member may use it. */
    private function activeBranchId(): ?string
    {
        if (! $this->tenant->check() || ! app()->bound('session')) {
            return null;
        }

        $branchId = session(PreferenceController::branchSessionKey());
        $userId = $this->userId();
        $membership = resolve(CurrentMembership::class)->get()
            ?? ($userId === null ? null : Membership::query()->where('user_id', $userId)->first());

        return is_string($branchId) && $membership !== null && $membership->canAccessBranch($branchId)
            && Branch::query()->whereKey($branchId)->exists() ? $branchId : null;
    }
}
