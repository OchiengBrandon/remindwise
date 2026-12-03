<?php

declare(strict_types=1);

namespace App\Support\Theme;

final class ConfigThemeSettings implements ThemeSettings
{
    public function primaryColor(): string
    {
        return config()->string('remindwise.branding.primary_color');
    }

    public function accentColor(): string
    {
        return config()->string('remindwise.branding.accent_color');
    }

    public function radius(): int
    {
        return config()->integer('remindwise.branding.radius');
    }

    public function fontFamily(): string
    {
        return config()->string('remindwise.branding.font_family');
    }

    public function headingFont(): string
    {
        return config()->string('remindwise.branding.heading_font');
    }

    public function density(): string
    {
        return config()->string('remindwise.branding.density');
    }

    public function darkModeDefault(): string
    {
        return config()->string('remindwise.branding.dark_mode_default');
    }
}
