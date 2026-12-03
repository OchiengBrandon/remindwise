<?php

declare(strict_types=1);

namespace App\Support\Theme;

use InvalidArgumentException;

/**
 * Builds the CSS custom properties for the tenant theme (spec 18 §1): a 50–950 OKLCH scale for
 * the primary and accent colours, contrast-checked foregrounds, and light/dark variants.
 */
final readonly class ThemeTokens
{
    /** Scale steps → OKLCH lightness. Chroma follows a bell curve peaking around 500–600. */
    public const array STEPS = [
        50 => 0.975, 100 => 0.945, 200 => 0.895, 300 => 0.82, 400 => 0.73, 500 => 0.645,
        600 => 0.565, 700 => 0.49, 800 => 0.42, 900 => 0.355, 950 => 0.27,
    ];

    /** Minimum WCAG contrast for text on the primary colour. */
    public const float MIN_CONTRAST = 4.5;

    /** Colours darker than this lightness get white text (deepened if needed); lighter ones dark text. */
    public const float LIGHT_TEXT_BELOW = 0.72;

    /** Bundled font stacks (self-hosted, see D-003). */
    public const array FONTS = [
        'Inter' => "'Inter Variable', ui-sans-serif, system-ui, sans-serif",
        'Geist' => "'Geist Variable', ui-sans-serif, system-ui, sans-serif",
    ];

    /** Display fonts for headings and big numbers. */
    public const array HEADING_FONTS = [
        'Oswald' => "'Oswald Variable', 'Arial Narrow', ui-sans-serif, sans-serif",
        'Inter' => self::FONTS['Inter'],
        'Geist' => self::FONTS['Geist'],
    ];

    /** Heading fonts drawn in capitals. */
    public const array CONDENSED_HEADING_FONTS = ['Oswald'];

    public function __construct(private ThemeSettings $settings) {}

    /** @return array<int, Oklch> step => colour */
    public function scale(Oklch $base): array
    {
        $scale = [];
        $peak = max($base->c, 0.0);

        foreach (self::STEPS as $step => $lightness) {
            // Lighter/darker steps carry less chroma, so tints stay clean and shades don't turn muddy.
            $distance = abs($lightness - 0.6) / 0.4;
            $chroma = $peak * max(0.15, 1 - $distance ** 2 * 0.85);
            $scale[$step] = (new Oklch($lightness, $chroma, $base->h))->clampToGamut();
        }

        return $scale;
    }

    /** Readable foreground for text on `$background`: white on mid/dark colours when it passes, else the stronger of white and near-black. */
    public function foregroundFor(Oklch $background): Oklch
    {
        $light = new Oklch(0.985, 0.0, 0.0);
        $dark = new Oklch(0.145, 0.0, 0.0);
        if ($background->l < self::LIGHT_TEXT_BELOW && $background->contrastWith($light) >= self::MIN_CONTRAST) {
            return $light;
        }

        return $background->contrastWith($light) >= $background->contrastWith($dark) ? $light : $dark;
    }

    /**
     * The brand colour adjusted (darker or lighter) until its best foreground meets the contrast target.
     */
    public function accessible(Oklch $color): Oklch
    {
        $candidate = $color->clampToGamut();
        $white = new Oklch(0.985, 0.0, 0.0);

        // Mid-tone colours (teal, blue, green…) read better with white text: deepen them until it passes.
        if ($candidate->l < self::LIGHT_TEXT_BELOW) {
            for ($i = 0; $i < 40 && $candidate->contrastWith($white) < self::MIN_CONTRAST; $i++) {
                $candidate = $candidate->withLightness($candidate->l - 0.015)->clampToGamut();
            }

            return $candidate;
        }

        for ($i = 0; $i < 40 && $candidate->contrastWith($this->foregroundFor($candidate)) < self::MIN_CONTRAST; $i++) {
            $towardsDark = $this->foregroundFor($candidate)->l > 0.5;
            $candidate = $candidate->withLightness($candidate->l + ($towardsDark ? -0.015 : 0.015))->clampToGamut();
        }

        return $candidate;
    }

    /** @return array{light: array<string, string>, dark: array<string, string>, root: array<string, string>} */
    public function variables(): array
    {
        $primary = $this->parse($this->settings->primaryColor(), 'primary');
        $accent = $this->parse($this->settings->accentColor(), 'accent');
        $primaryScale = $this->scale($primary);
        $accentScale = $this->scale($accent);

        $lightPrimary = $this->accessible($primary);
        // On dark surfaces use the brighter of the brand colour and its 400 step, so a vivid lime stays vivid.
        $darkPrimary = $this->accessible($primary->l >= $primaryScale[400]->l ? $primary : $primaryScale[400]);

        $light = ['--primary' => $lightPrimary->css(), '--primary-foreground' => $this->foregroundFor($lightPrimary)->css(), '--ring' => $primaryScale[300]->css(), '--sidebar-primary' => $lightPrimary->css(), '--sidebar-primary-foreground' => $this->foregroundFor($lightPrimary)->css(), '--brand-accent' => $accent->clampToGamut()->css(), '--brand-accent-foreground' => $this->foregroundFor($accent)->css()];
        $dark = ['--primary' => $darkPrimary->css(), '--primary-foreground' => $this->foregroundFor($darkPrimary)->css(), '--ring' => $primaryScale[600]->css(), '--sidebar-primary' => $darkPrimary->css(), '--sidebar-primary-foreground' => $this->foregroundFor($darkPrimary)->css(), '--brand-accent' => $accentScale[400]->css(), '--brand-accent-foreground' => $this->foregroundFor($accentScale[400])->css()];

        $root = [];

        foreach ($primaryScale as $step => $color) {
            $root["--primary-{$step}"] = $color->css();
        }

        foreach ($accentScale as $step => $color) {
            $root["--accent-{$step}"] = $color->css();
        }

        $radius = max(0, min(24, $this->settings->radius()));
        $root['--radius'] = ($radius / 16).'rem';
        $root['--app-font'] = self::FONTS[$this->settings->fontFamily()] ?? self::FONTS['Inter'];
        $heading = array_key_exists($this->settings->headingFont(), self::HEADING_FONTS) ? $this->settings->headingFont() : 'Inter';
        $root['--app-heading-font'] = self::HEADING_FONTS[$heading];
        // Oswald is a condensed display face made for capitals; text faces read better in sentence case.
        $condensed = in_array($heading, self::CONDENSED_HEADING_FONTS, true);
        $root['--app-heading-transform'] = $condensed ? 'uppercase' : 'none';
        $root['--app-heading-weight'] = $condensed ? '600' : '700';
        $root['--app-heading-tracking'] = $condensed ? '0.01em' : '-0.015em';

        return ['root' => $root, 'light' => $light, 'dark' => $dark];
    }

    /** Inline stylesheet injected into the HTML head (no FOUC, works before JS loads). */
    public function stylesheet(): string
    {
        $vars = $this->variables();
        $block = static fn (array $map): string => implode('', array_map(
            static fn (string $name, string $value): string => $name.':'.$value.';',
            array_keys($map),
            $map,
        ));

        return ':root{'.$block($vars['root']).$block($vars['light']).'}'
            .'.dark{'.$block($vars['dark']).'}';
    }

    /** Browser/OS chrome colour (address bar, installed app title bar): the brand colour as given. */
    public function themeColor(): string
    {
        $hex = $this->settings->primaryColor();

        return preg_match('/^#[0-9a-f]{6}$/i', $hex) === 1 ? $hex : config()->string('remindwise.branding.primary_color');
    }

    public function density(): string
    {
        return $this->settings->density() === 'compact' ? 'compact' : 'comfortable';
    }

    public function appearanceDefault(): string
    {
        $mode = $this->settings->darkModeDefault();

        return in_array($mode, ['light', 'dark', 'system'], true) ? $mode : 'system';
    }

    private function parse(string $hex, string $name): Oklch
    {
        try {
            return Oklch::fromHex($hex);
        } catch (InvalidArgumentException) {
            return Oklch::fromHex(config()->string("remindwise.branding.{$name}_color"));
        }
    }
}
