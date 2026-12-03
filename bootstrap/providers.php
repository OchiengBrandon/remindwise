<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Providers\AuditServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\IdentityServiceProvider;
use App\Providers\IntegrationsServiceProvider;
use App\Providers\LiveServiceProvider;
use App\Providers\MessagingServiceProvider;
use App\Providers\OpsServiceProvider;
use App\Providers\RuntimeServiceProvider;
use App\Providers\SettingsServiceProvider;
use App\Providers\TenancyServiceProvider;
use App\Providers\ThemeServiceProvider;

return [
    AppServiceProvider::class,
    AuditServiceProvider::class,
    FortifyServiceProvider::class,
    IdentityServiceProvider::class,
    IntegrationsServiceProvider::class,
    LiveServiceProvider::class,
    MessagingServiceProvider::class,
    OpsServiceProvider::class,
    RuntimeServiceProvider::class,
    SettingsServiceProvider::class,
    TenancyServiceProvider::class,
    ThemeServiceProvider::class,
];
