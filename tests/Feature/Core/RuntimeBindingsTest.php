<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Pdf\PdfRenderer;
use App\Support\Facades\Settings;
use App\Support\Runtime\RuntimeMode;
use Inertia\Testing\AssertableInertia as Assert;

it('binds the dompdf renderer in shared mode and renders a real PDF', function (): void {
    app()->instance(RuntimeMode::class, RuntimeMode::Shared);

    $renderer = resolve(PdfRenderer::class);
    $bytes = $renderer->render('<h1>Hello</h1><p>Runtime test</p>', ['format' => 'a4']);

    expect($renderer->driver())->toBe('dompdf')
        ->and(substr($bytes, 0, 4))->toBe('%PDF');
});

it('binds the browsershot renderer in vps mode', function (): void {
    app()->instance(RuntimeMode::class, RuntimeMode::Vps);

    expect(resolve(PdfRenderer::class)->driver())->toBe('browsershot');
});

it('shares the live transport with the frontend', function (RuntimeMode $mode, string $transport): void {
    app()->instance(RuntimeMode::class, $mode);

    $this->actingAs(User::factory()->create())
        ->get('/settings/profile')
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('runtime.mode', $mode->value)
            ->where('runtime.live.transport', $transport)
            ->where('runtime.live.poll_seconds', Settings::get('notifications.live_check_seconds')->int()));
})->with([
    [RuntimeMode::Vps, 'reverb'],
    [RuntimeMode::Shared, 'polling'],
]);
