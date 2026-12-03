<?php

declare(strict_types=1);

namespace App\Domain\Ops\Support;

use App\Domain\Settings\Exceptions\UnknownSetting;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Domain\Tenancy\Support\TenantHostResolver;
use App\Support\Facades\Settings;
use Closure;
use Illuminate\Http\Request;

/**
 * Installable-app pieces (spec 18 §PWA): the web manifest from branding settings, the service worker
 * stamped with the current build so every deploy is picked up, and the offline fallback page.
 * On a workspace's own domain the workspace's name and colours are used.
 */
final readonly class PwaPresenter
{
    public const string OFFLINE_PATH = '/offline';

    /** Static files the worker keeps so the offline page and icons work without a connection. */
    public const array PRECACHE = [self::OFFLINE_PATH, '/favicon.svg', '/icons/icon-192.png', '/icons/icon-512.png'];

    public function __construct(private TenantHostResolver $hosts, private CurrentTenant $current) {}

    public function enabled(): bool
    {
        try {
            return Settings::get('pwa.enabled')->bool();
        } catch (UnknownSetting) {
            // Before the settings are seeded (fresh install) the app simply isn't installable yet.
            return false;
        }
    }

    /** @return array{enabled: bool, update_minutes: int} What the page needs to register the worker. */
    public function clientConfig(): array
    {
        $enabled = $this->enabled();

        return [
            'enabled' => $enabled,
            'update_minutes' => $enabled ? Settings::get('pwa.update_check_minutes')->int() : 0,
        ];
    }

    /** @return array<string, mixed> */
    public function manifest(Request $request): array
    {
        return $this->forHost($request, function (?Tenant $tenant): array {
            $name = $tenant->name ?? Settings::get('platform.product_name')->string();
            $short = Settings::get('pwa.short_name')->stringOrNull() ?? $name;
            $logo = Settings::get('platform.product_logo')->stringOrNull();

            return [
                'id' => '/',
                'name' => $name,
                'short_name' => mb_strimwidth($short, 0, 30),
                'description' => __('Reminders and messages for your customers, by SMS and email.'),
                'lang' => app()->getLocale(),
                'start_url' => '/?source=pwa',
                'scope' => '/',
                'display' => 'standalone',
                'display_override' => ['standalone', 'minimal-ui'],
                'orientation' => 'any',
                'theme_color' => Settings::get('branding.primary_color')->string(),
                'background_color' => Settings::get('pwa.background_color')->string(),
                'categories' => ['business', 'productivity'],
                'icons' => array_values(array_filter([
                    ['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                    ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                    ['src' => '/icons/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
                    $logo === null ? null : ['src' => $logo, 'sizes' => 'any', 'purpose' => 'any'],
                ])),
            ];
        });
    }

    /** Service worker source with the build version and precache list filled in. */
    public function serviceWorker(): string
    {
        $template = (string) file_get_contents(resource_path('pwa/sw.js'));

        return strtr($template, [
            '__VERSION__' => $this->version(),
            '__OFFLINE_URL__' => self::OFFLINE_PATH,
            '__PRECACHE__' => (string) json_encode(self::PRECACHE, JSON_UNESCAPED_SLASHES),
        ]);
    }

    /** Changes on every deploy (the Vite manifest lists hashed file names), so browsers fetch the new worker. */
    public function version(): string
    {
        $manifest = public_path('build/manifest.json');

        return mb_substr(hash('sha256', is_file($manifest) ? (string) file_get_contents($manifest) : (string) config('app.key')), 0, 12);
    }

    /** @return array{name: string, color: string, background: string} */
    public function offlineBranding(Request $request): array
    {
        return $this->forHost($request, static fn (?Tenant $tenant): array => [
            'name' => $tenant->name ?? Settings::get('platform.product_name')->string(),
            'color' => Settings::get('branding.primary_color')->string(),
            'background' => Settings::get('pwa.background_color')->string(),
        ]);
    }

    /**
     * @template T
     *
     * @param  Closure(?Tenant): T  $callback
     * @return T
     */
    private function forHost(Request $request, Closure $callback): mixed
    {
        $slug = $this->hosts->slugForHost($request->getHost());
        $tenant = $slug === null ? null : Tenant::query()->where('slug', $slug)->first();

        return $tenant === null ? $callback(null) : $this->current->runAs($tenant, static fn (): mixed => $callback($tenant));
    }
}
