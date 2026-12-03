<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Http\Controllers;

use App\Domain\Integrations\Models\IntegrationConnection;
use App\Domain\Integrations\Support\ConnectorRegistry;
use App\Domain\Integrations\Support\IntegrationHttp;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Callbacks from external systems to a connection (`/webhooks/integrations/{connection}/{secret}`). */
final class IntegrationWebhookController extends Controller
{
    public function __invoke(Request $request, string $connection, string $secret, ConnectorRegistry $registry, CurrentTenant $current, IntegrationHttp $http): Response
    {
        $row = IntegrationConnection::acrossTenants()->whereKey($connection)->first();
        abort_if($row === null || ! hash_equals($row->webhook_secret, $secret) || ! $row->isLive() || ! $registry->has($row->definition_key), 404);
        $tenant = Tenant::query()->whereKey($row->tenant_id)->firstOrFail();

        return $current->runAs($tenant, function () use ($row, $request, $registry, $http): Response {
            $response = $registry->get($row->definition_key)->handleWebhook($request, $row);
            $http->logInbound($row, $request->method(), $request->fullUrl(), $request->all(), $response->getStatusCode());

            return $response;
        });
    }
}
