<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Http\Controllers;

use App\Domain\Audit\Support\Audit;
use App\Domain\Integrations\Exceptions\IntegrationException;
use App\Domain\Integrations\Models\IntegrationConnection;
use App\Domain\Integrations\Support\OAuthFlow;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** `/integrations/oauth/{definition}/callback` (spec 13 §3): state check, PKCE code exchange, tokens stored. */
final class OAuthCallbackController extends Controller
{
    public function __invoke(Request $request, string $definition, OAuthFlow $flow, CurrentTenant $current): RedirectResponse
    {
        $pending = $flow->pull($request->session(), $request->string('state')->toString());
        abort_if($pending === null, 403, __('This sign-in link has expired. Start again from Integrations.'));
        $tenant = Tenant::query()->whereKey($pending['tenant'])->firstOrFail();
        $user = $request->user();
        abort_unless($user instanceof User && $user->accessibleTenants()->contains('id', $tenant->id), 403);

        return $current->runAs($tenant, function () use ($request, $definition, $flow, $pending): RedirectResponse {
            $connection = IntegrationConnection::query()->whereKey($pending['connection'])->where('definition_key', $definition)->firstOrFail();
            if ($request->filled('error') || ! $request->filled('code')) {
                Inertia::flash('toast', ['type' => 'error', 'message' => __('Sign-in was cancelled or refused: :reason', ['reason' => $request->string('error_description', $request->string('error', '-')->toString())->toString()])]);

                return redirect()->to($pending['return']);
            }
            try {
                $flow->complete($connection, $request->string('code')->toString(), $pending['verifier']);
                Audit::record('integration.connected', 'Integration account connected', $connection, $request->user());
                Inertia::flash('toast', ['type' => 'success', 'message' => __('Connected.')]);
            } catch (IntegrationException $e) {
                Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);
            }

            return redirect()->to($pending['return']);
        });
    }
}
