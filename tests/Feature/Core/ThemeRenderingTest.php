<?php

declare(strict_types=1);

it('injects theme tokens, density and the appearance default into the page', function (): void {
    config(['remindwise.branding.density' => 'compact', 'remindwise.branding.dark_mode_default' => 'dark']);

    $html = $this->get('/login')->assertOk()->getContent();

    expect($html)->toContain('data-density="compact"')
        ->toContain('data-appearance-default="dark"')
        ->toContain('--primary-500:oklch(')
        ->toContain('class="dark"');
});

it('lets the user appearance cookie win over the branding default', function (): void {
    config(['remindwise.branding.dark_mode_default' => 'dark']);

    $html = $this->withUnencryptedCookie('appearance', 'light')->get('/login')->getContent();

    expect($html)->toContain('data-appearance-default="light"')->not->toContain('class="dark"');
});
