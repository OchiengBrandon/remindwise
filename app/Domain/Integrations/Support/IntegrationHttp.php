<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Support;

use App\Domain\Integrations\Exceptions\IntegrationException;
use App\Domain\Integrations\Models\IntegrationConnection;
use App\Domain\Integrations\Models\IntegrationLog;
use App\Support\Clock\Clock;
use App\Support\Facades\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Every outbound integration call goes through here (spec 13 §3): timeouts, retries with backoff,
 * the circuit breaker, health bookkeeping and a masked request/response log.
 */
final readonly class IntegrationHttp
{
    public function __construct(private ConnectionHealth $health, private Clock $clock) {}

    /**
     * @param  callable(PendingRequest): PendingRequest|null  $configure  auth and headers for this call
     * @param  array<string, mixed>  $options  `json`, `form`, `query`, `body`+`content_type`
     */
    public function send(IntegrationConnection $connection, string $method, string $url, array $options = [], ?callable $configure = null): Response
    {
        if ($this->health->isOpen($connection)) {
            throw new IntegrationException(__('Paused after repeated failures. It retries automatically in a few minutes.'));
        }

        UrlGuard::assertAllowed($url);

        $tries = Settings::get('integrations.http.retries')->int() + 1;
        $backoff = Settings::get('integrations.http.retry_backoff_ms')->int();
        $request = Http::timeout(Settings::get('integrations.http.timeout_seconds')->int())
            ->acceptJson()
            ->retry($tries, fn (int $attempt): int => $backoff * (2 ** ($attempt - 1)), fn (Throwable $e): bool => $e instanceof ConnectionException
                || ($e instanceof RequestException && ($e->response->serverError() || $e->response->status() === 429)), throw: false);
        if ($configure !== null) {
            $request = $configure($request);
        }

        $payload = match (true) {
            isset($options['json']) => ['json' => $options['json']],
            isset($options['form']) => ['form_params' => $options['form']],
            isset($options['body']) => ['body' => $options['body']],
            default => [],
        };
        if (isset($options['body'], $options['content_type'])) {
            $request = $request->withBody((string) $options['body'], (string) $options['content_type']);
            $payload = [];
        }
        if (isset($options['query'])) {
            $payload['query'] = $options['query'];
        }

        $started = hrtime(true);
        $response = null;
        $error = null;
        try {
            $response = $request->send(strtoupper($method), $url, $payload);
        } catch (ConnectionException $e) {
            $error = $e->getMessage();
        }
        $this->log($connection, $method, $url, $options, $response, $error, (int) ((hrtime(true) - $started) / 1_000_000));

        if ($response === null || $response->serverError() || $response->status() === 429) {
            $message = Masker::secrets($error ?? __('The service answered :status.', ['status' => $response?->status()]), $connection);
            $this->health->failed($connection, $message);
            throw new IntegrationException($message, $response);
        }
        if ($response->clientError()) {
            $this->health->failed($connection, __('The service refused the request (:status): :body', ['status' => $response->status(), 'body' => mb_substr($response->body(), 0, 300)]));

            return $response;
        }
        $this->health->succeeded($connection);

        return $response;
    }

    /** @param array<string, mixed> $options */
    private function log(IntegrationConnection $connection, string $method, string $url, array $options, ?Response $response, ?string $error, int $ms): void
    {
        $json = $response?->json();
        IntegrationLog::query()->create([
            'connection_id' => $connection->id,
            'direction' => 'out',
            'method' => strtoupper($method),
            'url' => Masker::secrets(Masker::url($url), $connection),
            'status_code' => $response?->status(),
            'duration_ms' => $ms,
            'request' => Masker::mask(array_intersect_key($options, array_flip(['json', 'form', 'query']))),
            'response' => is_array($json) ? Masker::mask($json) : ($response instanceof Response ? ['body' => mb_substr($response->body(), 0, 2000)] : null),
            'error' => $error !== null ? Masker::secrets($error, $connection) : null,
            'created_at' => $this->clock->now(),
        ]);
    }

    /**
     * Logs a request the external system sent us.
     *
     * @param  array<array-key, mixed>  $payload
     */
    public function logInbound(IntegrationConnection $connection, string $method, string $url, array $payload, int $status): void
    {
        IntegrationLog::query()->create([
            'connection_id' => $connection->id,
            'direction' => 'in',
            'method' => strtoupper($method),
            'url' => Masker::secrets(Masker::url($url), $connection),
            'status_code' => $status,
            'request' => Masker::mask($payload),
            'created_at' => $this->clock->now(),
        ]);
    }
}
