<?php

declare(strict_types=1);

namespace App\Domain\Email\Drivers;

use App\Domain\Email\Contracts\EmailDriver;
use App\Domain\Email\Support\EmailSendFailed;
use App\Domain\Messaging\Data\ConnectionTest;
use App\Domain\Messaging\Models\ChannelProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/** Shared plumbing for HTTP API providers: base URL and timeout from the provider config, error mapping. */
abstract readonly class ApiEmailDriver implements EmailDriver
{
    public function __construct(protected Http $http) {}

    protected function config(ChannelProvider $provider, string $key): mixed
    {
        return ($provider->config ?? [])[$key] ?? $this->defaultConfig()[$key] ?? null;
    }

    protected function credential(ChannelProvider $provider, string $key): string
    {
        return (string) (($provider->credentials ?? [])[$key] ?? '');
    }

    protected function client(ChannelProvider $provider): PendingRequest
    {
        return $this->http->baseUrl(rtrim((string) $this->config($provider, 'base_url'), '/'))
            ->timeout(max(1, (int) $this->config($provider, 'timeout_seconds')))
            ->acceptJson();
    }

    /**
     * Runs a request and turns transport and HTTP errors into EmailSendFailed.
     *
     * @param  callable(): Response  $request
     */
    protected function call(callable $request): Response
    {
        try {
            $response = $request();
        } catch (ConnectionException $e) {
            throw new EmailSendFailed('connection', $e->getMessage(), true);
        }
        if ($response->failed()) {
            $status = $response->status();
            throw new EmailSendFailed('http_'.$status, mb_substr($response->body(), 0, 300), $status === 429 || $status >= 500);
        }

        return $response;
    }

    /** Test helper: times a request and reports success or the provider's error. */
    protected function probe(callable $request, string $ok): ConnectionTest
    {
        $started = hrtime(true);
        try {
            $this->call($request);
        } catch (EmailSendFailed $e) {
            return new ConnectionTest(false, trim($e->errorCode.' '.$e->getMessage()), null, (int) ((hrtime(true) - $started) / 1_000_000));
        }

        return new ConnectionTest(true, $ok, null, (int) ((hrtime(true) - $started) / 1_000_000));
    }

    /** "Name <email>" for APIs that take one string. */
    protected static function address(string $email, ?string $name): string
    {
        return $name === null || $name === '' ? $email : sprintf('"%s" <%s>', str_replace('"', '', $name), $email);
    }
}
