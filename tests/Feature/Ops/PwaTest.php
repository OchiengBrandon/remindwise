<?php

declare(strict_types=1);

use App\Domain\Settings\Support\Scope;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantDomain;
use App\Support\Facades\Settings;
use Database\Seeders\Core\CoreSeeder;

beforeEach(function (): void {
    $this->seed(CoreSeeder::class);
});

it('serves a web manifest built from the branding settings', function (): void {
    Settings::set('platform.product_name', 'ClinicText', Scope::platform(), 'tests');
    Settings::set('branding.primary_color', '#1D4ED8', Scope::platform(), 'tests');
    Settings::set('pwa.short_name', 'Clinic', Scope::platform(), 'tests');

    $response = $this->get('/manifest.webmanifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json');

    $response->assertJson([
        'name' => 'ClinicText', 'short_name' => 'Clinic', 'display' => 'standalone', 'scope' => '/',
        'theme_color' => '#1D4ED8', 'background_color' => '#F3F3F0',
    ]);
    expect(collect($response->json('icons'))->pluck('purpose')->all())->toContain('any', 'maskable');
    expect($response->headers->get('Set-Cookie'))->toBeNull();
});

it('uses the workspace name and colour on the workspace\'s own domain', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'eye', 'name' => 'Eldoret Eye']);
    TenantDomain::factory()->verified()->create(['tenant_id' => $tenant->id, 'domain' => 'app.eldoreteye.example']);
    Settings::set('branding.primary_color', '#7C3AED', Scope::tenant($tenant), 'tests');

    $this->get('http://app.eldoreteye.example/manifest.webmanifest')->assertOk()
        ->assertJson(['name' => 'Eldoret Eye', 'theme_color' => '#7C3AED']);
});

it('serves the service worker from the root with the build version and no caching', function (): void {
    $response = $this->get('/sw.js')->assertOk()
        ->assertHeader('Service-Worker-Allowed', '/')
        ->assertHeader('Content-Type', 'application/javascript; charset=utf-8');

    $body = (string) $response->getContent();
    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($body)->not->toContain('__VERSION__')->not->toContain('__PRECACHE__')
        ->and($body)->toContain("const OFFLINE_URL = '/offline';")
        ->and($body)->toMatch("/const VERSION = '[0-9a-f]{12}';/");
});

it('shows a friendly offline page in the visitor\'s language', function (): void {
    $this->get('/offline')->assertOk()->assertSee('You are offline')->assertSee('Remindwise');
    $this->get('/offline?lang=xx')->assertOk()->assertSee('You are offline');
    $this->get('/offline?lang=sw')->assertOk()->assertSee('Uko nje ya mtandao');
});

it('links the manifest from every page and can be switched off', function (): void {
    $this->get('/login')->assertOk()->assertSee('rel="manifest"', false)->assertSee('name="theme-color"', false);

    Settings::set('pwa.enabled', false, Scope::platform(), 'tests');

    $this->get('/login')->assertOk()->assertDontSee('rel="manifest"', false);
    $this->get('/manifest.webmanifest')->assertNotFound();
    $this->get('/sw.js')->assertNotFound();
});
