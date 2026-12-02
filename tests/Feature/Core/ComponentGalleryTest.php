<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia as Assert;

it('serves the component gallery outside production', function (): void {
    $this->get('/dev/components')->assertOk()->assertInertia(fn (Assert $page): Assert => $page->component('dev/components'));
});

it('hides the component gallery in production', function (): void {
    config(['remindwise.dev_gallery_environments' => ['local', 'staging']]);
    app()->detectEnvironment(fn (): string => 'production');

    $this->get('/dev/components')->assertNotFound();
});
