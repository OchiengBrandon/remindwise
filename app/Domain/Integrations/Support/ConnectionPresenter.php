<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Support;

use App\Domain\Integrations\Contracts\OAuthConnector;
use App\Domain\Integrations\Models\IntegrationConnection;
use App\Domain\Integrations\Models\IntegrationLog;
use App\Domain\Integrations\Models\IntegrationSyncRun;

/** Props for the integrations pages. Never includes credential or token values. */
final readonly class ConnectionPresenter
{
    public function __construct(private ConnectorRegistry $registry) {}

    /** @return array<string, mixed> */
    public function summary(IntegrationConnection $c): array
    {
        return [
            ...$c->only(['id', 'definition_key', 'name', 'status', 'last_error', 'consecutive_failures']),
            'last_success_at' => $c->last_success_at?->toIso8601String(),
            'last_error_at' => $c->last_error_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function detail(IntegrationConnection $c): array
    {
        $connector = $this->registry->get($c->definition_key);
        $definition = $connector->definition();

        return [
            'connection' => [
                ...$this->summary($c),
                'config' => [...FieldSchema::defaults($definition->config), ...($c->config ?? [])],
                'credentials_set' => array_keys(array_filter($c->credentials ?? [])),
                'signed_in' => isset(($c->oauth_tokens ?? [])['access_token']),
                'webhook_url' => route('webhooks.integrations', ['connection' => $c->id, 'secret' => $c->webhook_secret]),
            ],
            'definition' => [
                'key' => $definition->key,
                'name' => $definition->name,
                'category' => $definition->category,
                'description' => $definition->description,
                'icon' => $definition->icon,
                'auth_type' => $definition->authType,
                'uses_oauth' => $connector instanceof OAuthConnector,
                'config_schema' => $definition->config,
                'credentials_schema' => $definition->credentials,
                'actions' => $definition->actions,
                'sync_jobs' => $definition->syncJobs,
                'triggers' => $definition->triggers,
                'docs_url' => $definition->docsUrl,
                'is_beta' => $definition->isBeta,
                'redirect_uri' => $connector instanceof OAuthConnector ? route('integrations.oauth.callback', ['definition' => $definition->key]) : null,
            ],
            'runs' => IntegrationSyncRun::query()->where('connection_id', $c->id)->latest('started_at')->limit(20)->get()
                ->map(fn (IntegrationSyncRun $r): array => [
                    ...$r->only(['id', 'job_key', 'status', 'stats', 'error']),
                    'started_at' => $r->started_at->toIso8601String(),
                    'finished_at' => $r->finished_at?->toIso8601String(),
                ])->all(),
            'logs' => IntegrationLog::query()->where('connection_id', $c->id)->latest('created_at')->limit(50)->get()
                ->map(fn (IntegrationLog $l): array => [
                    ...$l->only(['id', 'direction', 'method', 'url', 'status_code', 'duration_ms', 'request', 'response', 'error']),
                    'created_at' => $l->created_at->toIso8601String(),
                ])->all(),
        ];
    }
}
