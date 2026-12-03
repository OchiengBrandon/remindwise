<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Http\Controllers;

use App\Domain\Audit\Support\Audit;
use App\Domain\Integrations\Actions\SaveConnection;
use App\Domain\Integrations\Contracts\OAuthConnector;
use App\Domain\Integrations\Exceptions\IntegrationException;
use App\Domain\Integrations\Jobs\RunIntegrationSync;
use App\Domain\Integrations\Models\IntegrationConnection;
use App\Domain\Integrations\Models\IntegrationDefinition;
use App\Domain\Integrations\Support\ConnectionPresenter;
use App\Domain\Integrations\Support\ConnectorRegistry;
use App\Domain\Integrations\Support\FieldSchema;
use App\Domain\Integrations\Support\OAuthFlow;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Integrations catalogue, connect form, connection detail, test, actions tester, sync, disconnect (spec 13 §4). */
final class IntegrationController extends Controller
{
    public function __construct(private readonly ConnectorRegistry $registry, private readonly ConnectionPresenter $presenter) {}

    public function index(): Response
    {
        Gate::authorize('integrations.manage');

        return Inertia::render('integrations/index', [
            'definitions' => IntegrationDefinition::query()->whereIn('key', array_keys($this->registry->all()))->orderBy('category')->orderBy('name')->get()
                ->map(fn (IntegrationDefinition $d): array => [...$d->only(['key', 'name', 'category', 'description', 'icon', 'auth_type', 'config_schema', 'credentials_schema', 'docs_url', 'is_beta']), 'defaults' => FieldSchema::defaults($d->config_schema)])->all(),
            'connections' => IntegrationConnection::query()->latest()->get()->map(fn (IntegrationConnection $c): array => $this->presenter->summary($c))->all(),
        ]);
    }

    public function store(Request $request, SaveConnection $save): HttpResponse
    {
        Gate::authorize('integrations.manage');
        $data = $request->validate([
            'definition_key' => ['required', Rule::in(array_keys($this->registry->all()))],
            'name' => ['required', 'string', 'max:120'],
            'config' => ['nullable', 'array'],
            'credentials' => ['nullable', 'array'],
        ]);
        $user = $request->user();
        $connection = $save->handle($data['definition_key'], $data, by: $user instanceof User ? $user : null);

        if ($this->registry->get($connection->definition_key) instanceof OAuthConnector) {
            return $this->authorizeRedirect($request, $connection);
        }
        $this->runTest($connection);

        return to_route('integrations.show', ['connection' => $connection->id]);
    }

    public function show(IntegrationConnection $connection): Response
    {
        Gate::authorize('integrations.manage');

        return Inertia::render('integrations/show', $this->presenter->detail($connection));
    }

    public function update(Request $request, IntegrationConnection $connection, SaveConnection $save): RedirectResponse
    {
        Gate::authorize('integrations.manage');
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'config' => ['nullable', 'array'], 'credentials' => ['nullable', 'array']]);
        $save->handle($connection->definition_key, $data, $connection);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Saved.')]);

        return back();
    }

    public function signIn(Request $request, IntegrationConnection $connection): HttpResponse
    {
        Gate::authorize('integrations.manage');

        return $this->authorizeRedirect($request, $connection);
    }

    public function test(IntegrationConnection $connection): RedirectResponse
    {
        Gate::authorize('integrations.manage');
        $this->runTest($connection);

        return back();
    }

    public function execute(Request $request, IntegrationConnection $connection, string $action): RedirectResponse
    {
        Gate::authorize('integrations.manage');
        $definition = $this->registry->get($connection->definition_key)->definition();
        abort_unless(isset($definition->actions[$action]), 404);
        $input = FieldSchema::validate($definition->actions[$action]['input'], (array) $request->input('input', []), 'input');

        try {
            $output = $this->registry->get($connection->definition_key)->execute($action, $input, $connection);
            Audit::record('integration.action_run', 'Integration action run', $connection, $request->user(), extra: ['action' => $action]);
            Inertia::flash('action_result', ['action' => $action, 'ok' => true, 'output' => $output]);
        } catch (IntegrationException $e) {
            Inertia::flash('action_result', ['action' => $action, 'ok' => false, 'output' => ['error' => $e->getMessage()]]);
        }

        return back();
    }

    public function sync(IntegrationConnection $connection, string $job): RedirectResponse
    {
        Gate::authorize('integrations.manage');
        abort_unless(isset($this->registry->get($connection->definition_key)->definition()->syncJobs[$job]), 404);
        dispatch(new RunIntegrationSync($connection->id, $job));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Sync started.')]);

        return back();
    }

    public function destroy(Request $request, IntegrationConnection $connection): RedirectResponse
    {
        Gate::authorize('integrations.manage');
        if ($connection->status === IntegrationConnection::DISCONNECTED) {
            $connection->delete();
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Removed.')]);

            return to_route('integrations.index');
        }
        $connection->forceFill(['status' => IntegrationConnection::DISCONNECTED, 'credentials' => [], 'oauth_tokens' => null])->save();
        Audit::record('integration.disconnected', 'Integration disconnected', $connection, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Disconnected. Stored keys were deleted.')]);

        return back();
    }

    private function runTest(IntegrationConnection $connection): void
    {
        try {
            $result = $this->registry->get($connection->definition_key)->test($connection);
            Inertia::flash('toast', ['type' => $result->ok ? 'success' : 'error', 'message' => $result->message]);
        } catch (IntegrationException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);
        }
    }

    private function authorizeRedirect(Request $request, IntegrationConnection $connection): HttpResponse
    {
        try {
            $url = resolve(OAuthFlow::class)->start($connection, $request->session(), route('integrations.show', ['connection' => $connection->id]));
        } catch (IntegrationException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return to_route('integrations.show', ['connection' => $connection->id]);
        }

        return Inertia::location($url);
    }
}
