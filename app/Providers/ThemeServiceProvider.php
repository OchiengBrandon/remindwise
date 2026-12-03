<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Theme\SettingsThemeSettings;
use App\Support\Theme\ThemeSettings;
use Illuminate\Support\ServiceProvider;

class ThemeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bindIf(ThemeSettings::class, SettingsThemeSettings::class);
    }
}
