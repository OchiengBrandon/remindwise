<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
| Tenant application routes. Registered under /t/{tenant} with web, auth, tenant and
| tenant.member middleware (bootstrap/app.php). Subdomains and custom domains reach the same
| routes through IdentifyTenantFromHost.
*/

Route::inertia('dashboard', 'dashboard')->name('dashboard');
