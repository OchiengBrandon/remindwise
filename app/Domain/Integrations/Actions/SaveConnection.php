<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Actions;

use App\Domain\Integrations\Contracts\OAuthConnector;
use App\Domain\Integrations\Models\IntegrationConnection;
use App\Domain\Integrations\Support\ConnectorRegistry;
use App\Domain\Integrations\Support\FieldSchema;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Creates or updates a connection from the connect form: config and credentials validated against
 * the connector's schema; blank secret fields keep the stored value.
 */
final readonly class SaveConnection
{
    public function __construct(private ConnectorRegistry $registry) {}

    /** @param array{name: string, config?: array<string, mixed>, credentials?: array<string, mixed>} $input */
    public function handle(string $definitionKey, array $input, ?IntegrationConnection $connection = null, ?User $by = null): IntegrationConnection
    {
        $connector = $this->registry->get($definitionKey);
        $definition = $connector->definition();
        $stored = $connection instanceof IntegrationConnection ? ($connection->credentials ?? []) : [];
        $kept = array_keys(array_filter($stored, static fn (mixed $v): bool => is_string($v) && $v !== ''));

        $config = FieldSchema::validate($definition->config, $input['config'] ?? [], 'config');
        $typed = array_filter($input['credentials'] ?? [], static fn (mixed $v): bool => is_string($v) && trim($v) !== '');
        $valid = FieldSchema::validate($definition->credentials, $typed, 'credentials', $kept);
        $credentials = array_filter([...$stored, ...array_intersect_key($valid, $typed)], static fn (mixed $v): bool => is_string($v) && $v !== '');

        $connection ??= new IntegrationConnection([
            'definition_key' => $definitionKey,
            'webhook_secret' => Str::random(48),
            'created_by' => $by?->id,
            'status' => $connector instanceof OAuthConnector ? IntegrationConnection::PENDING_AUTH : IntegrationConnection::CONNECTED,
        ]);
        $connection->fill([
            'name' => $input['name'],
            'config' => [...($connection->config ?? []), ...$config],
            'credentials' => $credentials,
        ]);
        if ($connection->status === IntegrationConnection::DISCONNECTED) {
            $connection->status = $connector instanceof OAuthConnector ? IntegrationConnection::PENDING_AUTH : IntegrationConnection::CONNECTED;
        }
        $connection->save();

        return $connection;
    }
}
