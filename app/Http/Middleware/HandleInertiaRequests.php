<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Runtime\RuntimeMode;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'runtime' => $this->runtime(...),
        ];
    }

    /**
     * Transport details for the frontend `useLive()` hook (Reverb on vps, polling on shared).
     *
     * @return array{mode: string, live: array{transport: string, poll_seconds: int}}
     */
    private function runtime(): array
    {
        $mode = resolve(RuntimeMode::class);

        return [
            'mode' => $mode->value,
            'live' => [
                'transport' => $mode->liveTransport()->value,
                'poll_seconds' => config()->integer('remindwise.live.poll_seconds_fallback'),
            ],
        ];
    }
}
