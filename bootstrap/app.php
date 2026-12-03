<?php

declare(strict_types=1);

use App\Domain\Identity\Http\Middleware\ApplySessionLifetime;
use App\Domain\Identity\Http\Middleware\EnsureSmsSignInCode;
use App\Domain\Identity\Http\Middleware\EnsureTenantMember;
use App\Domain\Identity\Http\Middleware\RequireTwoFactor;
use App\Domain\Platform\Http\Middleware\AuthorizePlatform;
use App\Domain\Platform\Http\Middleware\TrackImpersonation;
use App\Domain\Settings\Http\Middleware\EnsureFeature;
use App\Domain\Tenancy\Http\IdentifyTenantFromHost;
use App\Domain\Tenancy\Http\ResolveTenant;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SendAfterResponse;
use App\Http\Middleware\SetLocale;
use App\Support\Observability\AssignCorrelationId;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::group([], base_path('routes/ops.php'));
            Route::middleware('web')->prefix('platform')->name('platform.')->group(base_path('routes/platform.php'));

            Route::middleware(['web', 'auth:web', 'tenant', 'tenant.member', 'tenant.2fa'])
                ->prefix(config('remindwise.tenancy.path_prefix', 't').'/{tenant}')
                ->group(base_path('routes/tenant.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // Custom domains / subdomains are rewritten to the canonical /t/{slug} path before routing.
        $middleware->prepend([AssignCorrelationId::class, IdentifyTenantFromHost::class]);
        $middleware->append(SendAfterResponse::class);
        $middleware->alias([
            'tenant' => ResolveTenant::class,
            'tenant.member' => EnsureTenantMember::class,
            'tenant.2fa' => RequireTwoFactor::class,
            'platform.can' => AuthorizePlatform::class,
            'feature' => EnsureFeature::class,
        ]);
        // Tenant context must exist before route-model binding so bound models are tenant-scoped.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ResolveTenant::class);
        $middleware->appendToPriorityList(after: ResolveTenant::class, append: EnsureTenantMember::class);

        $middleware->redirectGuestsTo(fn (Request $request): string => $request->is('platform', 'platform/*') ? route('platform.login') : route('login'));
        $middleware->redirectUsersTo(fn (Request $request): string => $request->is('platform', 'platform/*') ? route('platform.tenants.index') : route('workspaces.index'));

        $middleware->web(prepend: [ApplySessionLifetime::class], append: [
            HandleAppearance::class,
            TrackImpersonation::class,
            SetLocale::class,
            EnsureSmsSignInCode::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
