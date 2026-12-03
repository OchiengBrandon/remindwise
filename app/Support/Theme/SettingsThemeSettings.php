<?php

declare(strict_types=1);

namespace App\Support\Theme;

use App\Support\Facades\Settings;
use Throwable;

/**
 * Branding read from the Settings service (`branding.*`) for the workspace and user in context,
 * falling back to config before the settings tables exist (fresh install, unit tests).
 */
final readonly class SettingsThemeSettings implements ThemeSettings
{
    public function __construct(private ConfigThemeSettings $fallback) {}

    public function primaryColor(): string
    {
        return $this->read('branding.primary_color', $this->fallback->primaryColor(...));
    }

    public function accentColor(): string
    {
        return $this->read('branding.accent_color', $this->fallback->accentColor(...));
    }

    public function radius(): int
    {
        try {
            return Settings::get('branding.radius')->int();
        } catch (Throwable) {
            return $this->fallback->radius();
        }
    }

    public function fontFamily(): string
    {
        return $this->read('branding.font_family', $this->fallback->fontFamily(...));
    }

    public function headingFont(): string
    {
        return $this->read('branding.heading_font', $this->fallback->headingFont(...));
    }

    public function density(): string
    {
        return $this->read('branding.density', $this->fallback->density(...));
    }

    public function darkModeDefault(): string
    {
        return $this->read('branding.dark_mode_default', $this->fallback->darkModeDefault(...));
    }

    /** @param  callable(): string  $fallback */
    private function read(string $key, callable $fallback): string
    {
        try {
            return Settings::get($key)->stringOrNull() ?? $fallback();
        } catch (Throwable) {
            return $fallback();
        }
    }
}
