<?php

declare(strict_types=1);

use App\Domain\Platform\Models\PlatformUser;
use App\Models\User;
use Database\Seeders\Core\CoreSeeder;
use Inertia\Testing\AssertableInertia as Assert;

it('shows the release notes to signed-in users and operators only', function (): void {
    $this->seed(CoreSeeder::class);
    $this->get('/whats-new')->assertRedirect();

    $this->actingAs(User::factory()->create())->get('/whats-new')->assertInertia(fn (Assert $p): Assert => $p
        ->component('changelog')->where('html', fn (string $html): bool => str_contains($html, '<h2>') && ! str_contains($html, '<script')));

    $this->actingAs(PlatformUser::factory()->create(), 'platform')->get('/platform/whats-new')
        ->assertInertia(fn (Assert $p): Assert => $p->component('platform/changelog'));
});
