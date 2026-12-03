<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Connectors;

use App\Domain\Integrations\Contracts\IntegrationConnector;
use App\Domain\Integrations\Data\SyncResult;
use App\Domain\Integrations\Exceptions\IntegrationException;
use App\Domain\Integrations\Models\IntegrationConnection;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Defaults for connectors without webhooks or sync jobs. */
abstract class BaseConnector implements IntegrationConnector
{
    public function handleWebhook(Request $request, IntegrationConnection $connection): Response
    {
        return response()->noContent(404);
    }

    public function sync(string $jobKey, IntegrationConnection $connection, ?array $cursor): SyncResult
    {
        throw new IntegrationException(__('This integration has no sync job :job.', ['job' => $jobKey]));
    }

    protected function unknownAction(string $action): never
    {
        throw new IntegrationException(__('Unknown action :action.', ['action' => $action]));
    }

    /** @param array<string, mixed> $input */
    protected function input(array $input, string $key): string
    {
        $value = $input[$key] ?? null;
        if (! is_scalar($value) || trim((string) $value) === '') {
            throw new IntegrationException(__('Fill in :field.', ['field' => $key]));
        }

        return trim((string) $value);
    }
}
