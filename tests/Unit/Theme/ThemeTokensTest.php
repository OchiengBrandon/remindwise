<?php

declare(strict_types=1);

use App\Support\Theme\ConfigThemeSettings;
use App\Support\Theme\Oklch;
use App\Support\Theme\ThemeSettings;
use App\Support\Theme\ThemeTokens;

it('converts sRGB hex to OKLCH and back', function (string $hex, float $l, float $c, float $h): void {
    $color = Oklch::fromHex($hex);

    expect($color->l)->toEqualWithDelta($l, 0.002)
        ->and($color->c)->toEqualWithDelta($c, 0.002)
        ->and($color->toHex())->toBe(strtolower($hex));

    if ($c > 0.01) {
        expect($color->h)->toEqualWithDelta($h, 0.5);
    }
})->with([
    'white' => ['#ffffff', 1.0, 0.0, 0.0],
    'black' => ['#000000', 0.0, 0.0, 0.0],
    'sky 500' => ['#0ea5e9', 0.6847, 0.1479, 237.32],
    'red' => ['#ff0000', 0.628, 0.2577, 29.23],
]);

it('rejects malformed colours', function (): void {
    expect(fn (): Oklch => Oklch::fromHex('#12'))->toThrow(InvalidArgumentException::class)
        ->and(Oklch::fromHex('#abc')->toHex())->toBe('#aabbcc');
});

it('builds an 11-step scale with decreasing lightness, all inside sRGB', function (): void {
    $scale = (new ThemeTokens(new ConfigThemeSettings))->scale(Oklch::fromHex('#0EA5E9'));

    expect(array_keys($scale))->toBe([50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950]);

    $previous = 1.1;
    foreach ($scale as $color) {
        expect($color->l)->toBeLessThan($previous)->and($color->inGamut())->toBeTrue();
        $previous = $color->l;
    }
});

it('fixes low-contrast brand colours automatically', function (string $hex): void {
    $tokens = new ThemeTokens(new ConfigThemeSettings);
    $fixed = $tokens->accessible(Oklch::fromHex($hex));

    expect($fixed->contrastWith($tokens->foregroundFor($fixed)))->toBeGreaterThanOrEqual(ThemeTokens::MIN_CONTRAST);
})->with(['#fde047', '#7dd3fc', '#22c55e', '#111827', '#ffffff']);

it('renders the stylesheet from branding settings', function (): void {
    app()->instance(ThemeSettings::class, new class implements ThemeSettings
    {
        public function primaryColor(): string
        {
            return '#16A34A';
        }

        public function accentColor(): string
        {
            return 'not-a-colour';
        }

        public function radius(): int
        {
            return 8;
        }

        public function fontFamily(): string
        {
            return 'Geist';
        }

        public function headingFont(): string
        {
            return 'Unknown';
        }

        public function density(): string
        {
            return 'compact';
        }

        public function darkModeDefault(): string
        {
            return 'dark';
        }
    });

    $tokens = resolve(ThemeTokens::class);
    $css = $tokens->stylesheet();

    expect($css)->toStartWith(':root{')
        ->toContain('--primary-500:oklch(')
        ->toContain('--accent-950:oklch(')
        ->toContain('--radius:0.5rem;')
        ->toContain("--app-font:'Geist Variable'")
        ->toContain("--app-heading-font:'Inter Variable'")
        ->toContain('--app-heading-transform:none')
        ->toContain('.dark{--primary:oklch(')
        ->and($tokens->density())->toBe('compact')
        ->and($tokens->appearanceDefault())->toBe('dark');
});
