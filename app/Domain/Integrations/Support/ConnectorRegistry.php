<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Support;

use App\Domain\Integrations\Contracts\IntegrationConnector;
use App\Domain\Integrations\Models\IntegrationDefinition;
use InvalidArgumentException;

/** Connector types registered in code; `sync()` mirrors them into integration_definitions. */
final class ConnectorRegistry
{
    /** @var array<string, IntegrationConnector> */
    private array $connectors = [];

    /** @param iterable<IntegrationConnector> $connectors */
    public function __construct(iterable $connectors)
    {
        foreach ($connectors as $connector) {
            $this->connectors[$connector->definition()->key] = $connector;
        }
    }

    public function get(string $key): IntegrationConnector
    {
        return $this->connectors[$key] ?? throw new InvalidArgumentException("Unknown integration [{$key}].");
    }

    public function has(string $key): bool
    {
        return isset($this->connectors[$key]);
    }

    /** @return array<string, IntegrationConnector> */
    public function all(): array
    {
        return $this->connectors;
    }

    public function sync(): int
    {
        foreach ($this->connectors as $connector) {
            $row = $connector->definition()->toRow();
            IntegrationDefinition::query()->updateOrCreate(['key' => $row['key']], $row);
        }

        return count($this->connectors);
    }
}
