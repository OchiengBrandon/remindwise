<?php

declare(strict_types=1);

namespace App\Support\Theme;

/**
 * Branding values (spec 02 §6 `branding.*`) resolved for the current tenant/user.
 * Bound to the Settings service in module 02; config fallback until then.
 */
interface ThemeSettings
{
    public function primaryColor(): string;

    public function accentColor(): string;

    /** Card radius in px (inputs use radius − 4). */
    public function radius(): int;

    /** One of the bundled families (Inter, Geist). */
    public function fontFamily(): string;

    /** Display font for page titles and figures (Oswald, Inter, Geist). */
    public function headingFont(): string;

    /** comfortable | compact */
    public function density(): string;

    /** system | light | dark — the default when the user has not chosen. */
    public function darkModeDefault(): string;
}
