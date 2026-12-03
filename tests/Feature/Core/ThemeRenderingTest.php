<?php

declare(strict_types=1);

use App\Domain\Settings\Support\Scope;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use App\Support\Facades\Settings;
use Database\Seeders\Core\CoreSeeder;

beforeEach(function (): void {
    $this->seed(CoreSeeder::class);
});

it('injects theme tokens, density and the appearance default from the branding settings', function (): void {
    Settings::set('branding.density', 'compact', Scope::platform(), 'tests');
    Settings::set('branding.dark_mode_default', 'dark', Scope::platform(), 'tests');

    $html = $this->get('/login')->assertOk()->getContent();

    expect($html)->toContain('data-density="compact"')
        ->toContain('data-appearance-default="dark"')
        ->toContain('--primary-500:oklch(')
        ->toContain("--app-heading-font:'Inter Variable'")
        ->toContain('--app-heading-transform:none')
        ->toContain('class="dark"');
});

it('lets the user appearance cookie win over the branding default', function (): void {
    Settings::set('branding.dark_mode_default', 'dark', Scope::platform(), 'tests');

    $html = $this->withUnencryptedCookie('appearance', 'light')->get('/login')->getContent();

    expect($html)->toContain('data-appearance-default="light"')->not->toContain('class="dark"');
});

it('uses the workspace colours inside that workspace', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'eye']);
    $owner = User::factory()->memberOf($tenant, owner: true)->create();
    Settings::set('branding.primary_color', '#DC2626', Scope::tenant($tenant), 'tests');

    $inside = $this->actingAs($owner)->get('/t/eye/dashboard')->getContent();
    $outside = $this->get('/login')->getContent();

    expect($inside)->not->toBe($outside);
    preg_match('/--primary-500:oklch\([0-9. ]+ ([0-9.]+)\)/', (string) $inside, $hue);
    expect((float) $hue[1])->toBeLessThan(40.0);
});

it('draws headings in capitals only for the condensed heading font', function (): void {
    Settings::set('branding.heading_font', 'Oswald', Scope::platform(), 'tests');

    expect($this->get('/login')->assertOk()->getContent())
        ->toContain("--app-heading-font:'Oswald Variable'")
        ->toContain('--app-heading-transform:uppercase')
        ->toContain('--app-heading-weight:600');
});
