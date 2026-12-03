<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Contracts;

use App\Domain\Integrations\Data\Definition;
use App\Domain\Integrations\Data\SyncResult;
use App\Domain\Integrations\Data\TestResult;
use App\Domain\Integrations\Models\IntegrationConnection;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A connector type (spec 13 §3). Connections, mappings and schedules are data; this is the code. */
interface IntegrationConnector
{
    public function definition(): Definition;

    public function test(IntegrationConnection $connection): TestResult;

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed> output shown in the actions tester and passed to callers
     */
    public function execute(string $action, array $input, IntegrationConnection $connection): array;

    /** Request sent by the external system to this connection's webhook URL. */
    public function handleWebhook(Request $request, IntegrationConnection $connection): Response;

    /** @param array<string, mixed>|null $cursor */
    public function sync(string $jobKey, IntegrationConnection $connection, ?array $cursor): SyncResult;
}
