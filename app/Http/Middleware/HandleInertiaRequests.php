<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Identity\Http\Controllers\PreferenceController;
use App\Domain\Identity\Permissions\PermissionRegistry;
use App\Domain\Identity\Support\CurrentMembership;
use App\Domain\Messaging\Models\Conversation;
use App\Domain\Ops\Support\PwaPresenter;
use App\Domain\Platform\Enums\PlatformAbility;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\ImpersonationSession;
use App\Domain\Settings\Exceptions\UnknownSetting;
use App\Domain\Settings\Models\SettingDefinition;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use App\Support\Facades\Settings;
use App\Support\Runtime\RuntimeMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Inertia\Middleware;
use Laravel\Pennant\Feature;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => fn (): string => Settings::get('platform.product_name')->string(),
            // Product branding for the sign-in screens and the shell (platform settings, spec 02).
            'brand' => fn (): array => [
                'logo' => Settings::get('platform.product_logo')->stringOrNull(),
                'support_email' => Settings::get('platform.support_email')->stringOrNull(),
            ],
            'auth' => [
                'user' => $request->user(),
            ],
            'pwa' => fn (): array => resolve(PwaPresenter::class)->clientConfig(),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'locale' => app()->getLocale(),
            'translations' => fn (): array => $this->translations(app()->getLocale()),
            'runtime' => $this->runtime(...),
            'tenant' => fn (): ?array => $this->tenant($request),
            'workspaces' => fn (): array => $this->workspaces($request),
            'can' => fn (): array => $this->abilities($request),
            'operator' => $this->operator(...),
            'impersonation' => $this->impersonation(...),
            'locales' => config()->array('remindwise.locales'),
            // Active feature flags for the workspace (spec 02 §4); menus and widgets hide the rest.
            'features' => $this->features(...),
            'terms' => $this->terms(...),
            // Set per request from security.session_lifetime (ApplySessionLifetime); null for guests.
            'session_lifetime_minutes' => fn (): ?int => Auth::guard('web')->check() || Auth::guard('platform')->check()
                ? config()->integer('session.lifetime')
                : null,
            'branch_switcher' => $this->branches(...),
            'notifications_unread' => fn (): int => $this->unreadNotifications($request),
            // Conversations with unread replies, for the Inbox badge (spec 08 §5.5).
            'inbox_unread' => fn (): int => resolve(CurrentTenant::class)->id() !== null && Gate::allows('inbox.manage')
                ? Conversation::query()->where('unread_count', '>', 0)->count()
                : 0,
            'map' => fn (): array => [
                'tile_url' => config()->string('remindwise.map.tile_url'),
                'attribution' => config()->string('remindwise.map.attribution'),
                'default_center' => config()->array('remindwise.map.default_center'),
            ],
        ];
    }

    /**
     * UI chrome strings for the active locale (domain wording comes from the database).
     *
     * @return array<string, string>
     */
    private function translations(string $locale): array
    {
        $path = lang_path($locale.'.json');

        if (! is_file($path)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? array_filter($decoded, is_string(...)) : [];
    }

    /**
     * The active workspace. On global pages (profile, security) the user's last workspace is
     * shared for navigation only (`in_context = false`).
     *
     * @return array{id: string, slug: string, name: string, timezone: string, in_context: bool}|null
     */
    private function tenant(Request $request): ?array
    {
        $tenant = resolve(CurrentTenant::class)->get();
        $inContext = $tenant !== null;
        $user = $request->user();

        if ($tenant === null && $user instanceof User && $user->last_tenant_id !== null) {
            $tenant = $user->accessibleTenants()->firstWhere('id', $user->last_tenant_id);
        }

        return $tenant === null ? null : [
            'id' => $tenant->id,
            'slug' => $tenant->slug,
            'name' => $tenant->name,
            'timezone' => $tenant->timezone,
            'in_context' => $inContext,
        ];
    }

    /**
     * Branch switcher data: branches the member may use and the one currently selected.
     *
     * @return array{current: string|null, options: array<int, array{id: string, name: string}>}|null
     */
    private function branches(): ?array
    {
        $membership = resolve(CurrentMembership::class)->get();

        if ($membership === null) {
            return null;
        }

        $options = Branch::query()->active()->orderByDesc('is_default')->orderBy('name')->get(['id', 'name'])
            ->filter(static fn (Branch $b): bool => $membership->canAccessBranch($b->id))
            ->map(static fn (Branch $b): array => ['id' => $b->id, 'name' => $b->name])
            ->values()
            ->all();
        $selected = session(PreferenceController::branchSessionKey());

        return [
            'current' => is_string($selected) && collect($options)->contains('id', $selected) ? $selected : null,
            'options' => $options,
        ];
    }

    /**
     * Business wording (terminology.<term>.<one|other>) for the current workspace.
     *
     * @return array<string, array<string, string>>
     */
    private function terms(): array
    {
        $terms = [];
        foreach (SettingDefinition::query()->where('key', 'like', 'terminology.%')->pluck('key') as $key) {
            $parts = explode('.', (string) $key);
            if (count($parts) === 3) {
                // Seeded wording follows the interface language (lang/*.json); custom words pass through as typed.
                $terms[$parts[1]][$parts[2]] = __(Settings::get((string) $key)->string());
            }
        }

        return $terms;
    }

    /** @return list<string> */
    private function features(): array
    {
        $tenant = resolve(CurrentTenant::class)->get();
        if ($tenant === null) {
            return [];
        }

        $scope = Feature::for($tenant);

        return array_values(array_filter(Feature::defined(), $scope->active(...)));
    }

    private function unreadNotifications(Request $request): int
    {
        $user = $request->user();
        $tenantId = resolve(CurrentTenant::class)->id();

        return $user instanceof User && $tenantId !== null
            ? $user->unreadNotifications()->where('tenant_id', $tenantId)->count()
            : 0;
    }

    /** @return array{operator: string|null, user: string|null, expires_at: string}|null */
    private function impersonation(): ?array
    {
        $impersonation = resolve(ImpersonationSession::class)->current();

        return $impersonation === null ? null : [
            'operator' => $impersonation->operator?->name,
            'user' => $impersonation->user?->name,
            'expires_at' => $impersonation->expires_at->toIso8601String(),
        ];
    }

    /**
     * Signed-in platform operator and the platform abilities they hold.
     *
     * @return array{id: string, name: string, email: string, role: string, abilities: list<string>}|null
     */
    private function operator(): ?array
    {
        $operator = Auth::guard('platform')->user();

        if (! $operator instanceof PlatformUser) {
            return null;
        }

        return [
            'id' => $operator->id,
            'name' => $operator->name,
            'email' => $operator->email,
            'role' => $operator->role->value,
            'abilities' => array_values(array_map(
                static fn (PlatformAbility $a): string => $a->value,
                array_filter(PlatformAbility::cases(), $operator->allows(...)),
            )),
        ];
    }

    /**
     * Permission names the user holds in the active tenant (owners: every registered permission).
     * Drives permission-aware UI; the server still authorises every action.
     *
     * @return list<string>
     */
    private function abilities(Request $request): array
    {
        $user = $request->user();
        $membership = resolve(CurrentMembership::class)->get();

        if (! $user instanceof User || $membership === null) {
            return [];
        }

        if ($membership->is_owner) {
            return resolve(PermissionRegistry::class)->names();
        }

        return array_values($user->getAllPermissions()->pluck('name')->unique()->sort()->values()->all());
    }

    /**
     * Workspaces for the tenant switcher (only for signed-in users).
     *
     * @return array<int, array{id: string, slug: string, name: string}>
     */
    private function workspaces(Request $request): array
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return [];
        }

        return $user->accessibleTenants()
            ->map(static fn (Tenant $tenant): array => ['id' => $tenant->id, 'slug' => $tenant->slug, 'name' => $tenant->name])
            ->values()
            ->all();
    }

    /**
     * Transport details for the frontend `useLive()` hook (Reverb on vps, polling on shared).
     *
     * @return array{mode: string, live: array{transport: string, poll_seconds: int}}
     */
    private function runtime(): array
    {
        $mode = resolve(RuntimeMode::class);

        return [
            'mode' => $mode->value,
            'live' => [
                'transport' => $mode->liveTransport()->value,
                'poll_seconds' => $this->liveCheckSeconds(),
            ],
        ];
    }

    /** How often open screens ask whether anything changed (`notifications.live_check_seconds`). */
    private function liveCheckSeconds(): int
    {
        try {
            return Settings::get('notifications.live_check_seconds')->int();
        } catch (UnknownSetting) {
            return config()->integer('remindwise.live.poll_seconds_fallback');
        }
    }
}
