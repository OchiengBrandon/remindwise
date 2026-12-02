<?php

declare(strict_types=1);

use App\Domain\Platform\Models\PlatformUser;
use App\Models\User;

it('reports guests as signed out', function (): void {
    $this->getJson('/session/keepalive')->assertUnauthorized()->assertJson(['authenticated' => false]);
});

it('keeps a signed-in user session alive', function (): void {
    $this->actingAs(User::factory()->create(), 'web')
        ->getJson('/session/keepalive')
        ->assertOk()
        ->assertJson(['authenticated' => true]);
});

it('keeps a signed-in operator session alive', function (): void {
    $this->actingAs(PlatformUser::factory()->create(), 'platform')
        ->getJson('/session/keepalive')
        ->assertOk();
});

it('shares the session lifetime only with signed-in users', function (): void {
    $this->get('/login')->assertInertia(fn ($page) => $page->where('session_lifetime_minutes', null));

    $this->actingAs(User::factory()->create(), 'web')
        ->get('/workspaces')
        ->assertInertia(fn ($page) => $page->where('session_lifetime_minutes', config()->integer('session.lifetime')));
});
