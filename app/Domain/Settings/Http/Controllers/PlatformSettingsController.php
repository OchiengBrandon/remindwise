<?php

declare(strict_types=1);

namespace App\Domain\Settings\Http\Controllers;

use App\Domain\Settings\Actions\SaveSettings;
use App\Domain\Settings\Services\SettingsService;
use App\Domain\Settings\Support\Scope;
use App\Domain\Settings\Support\SettingsPresenter;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Platform settings (`platform.settings.manage`): every definition allowing the platform scope. */
final class PlatformSettingsController extends Controller
{
    public function index(SettingsPresenter $presenter, SettingsService $settings): Response
    {
        return Inertia::render('platform/settings', [
            'rows' => $presenter->rows(Scope::platform(), $settings->platform(), static fn (): bool => true, SettingsPresenter::activeFeatures(null)),
            'scope' => 'platform',
            'scopes' => ['can_manage' => true, 'branches' => []],
            'roles' => [],
        ]);
    }

    public function update(Request $request, SaveSettings $save): RedirectResponse
    {
        $data = $request->validate([
            'values' => ['present', 'array'],
            'reset' => ['present', 'array'],
            'reset.*' => ['string', 'max:150'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $count = $save->handle(Scope::platform(), $data['values'], array_values($data['reset']), static fn (): bool => true, $data['reason'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice(':count setting saved.|:count settings saved.', $count, ['count' => $count])]);

        return to_route('platform.settings.index');
    }
}
