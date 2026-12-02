<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('answers the framework health route', function (): void {
    $this->get('/up')->assertOk();
});

it('renders the login page', function (): void {
    $this->get('/login')->assertOk();
});

it('redirects guests from the app root to login', function (): void {
    $this->get('/')->assertRedirect();
    $this->get('/workspaces')->assertRedirect('/login');
});
