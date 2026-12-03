<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Connectors;

use App\Domain\Integrations\Data\Definition;
use App\Domain\Integrations\Data\TestResult;
use App\Domain\Integrations\Exceptions\IntegrationException;
use App\Domain\Integrations\Models\IntegrationConnection;
use App\Domain\Integrations\Support\IntegrationHttp;
use App\Support\Clock\Clock;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Generic REST connection (spec 13 §2.9): base URL, auth and headers stored once, so automations
 * refer to the connection and secrets never sit in workflow JSON.
 */
final class HttpConnector extends BaseConnector
{
    private const array METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];

    public function __construct(private readonly IntegrationHttp $http, private readonly Clock $clock) {}

    public function definition(): Definition
    {
        $methods = array_map(fn (string $m): array => ['value' => $m, 'label' => $m], self::METHODS);

        return new Definition(
            key: 'http',
            name: 'HTTP connection (REST API)',
            category: 'webhooks',
            description: 'Call any REST API (your EMR, POS or website) with stored authentication.',
            icon: 'globe',
            authType: 'custom',
            config: [
                ['key' => 'base_url', 'label' => 'Base URL', 'type' => 'url', 'required' => true],
                ['key' => 'auth', 'label' => 'Authentication', 'type' => 'select', 'required' => true, 'default' => 'none', 'options' => [
                    ['value' => 'none', 'label' => 'None'],
                    ['value' => 'api_key', 'label' => 'API key in a header'],
                    ['value' => 'bearer', 'label' => 'Bearer token'],
                    ['value' => 'basic', 'label' => 'Username and password'],
                    ['value' => 'client_credentials', 'label' => 'OAuth2 client credentials'],
                ]],
                ['key' => 'api_key_header', 'label' => 'API key header name', 'type' => 'text', 'default' => 'X-Api-Key'],
                ['key' => 'token_url', 'label' => 'Token URL (client credentials)', 'type' => 'url'],
                ['key' => 'scope', 'label' => 'Scope (client credentials)', 'type' => 'text'],
                ['key' => 'headers', 'label' => 'Extra headers (one "Name: value" per line)', 'type' => 'textarea'],
                ['key' => 'test_path', 'label' => 'Path used by "Test connection"', 'type' => 'text', 'default' => '/'],
            ],
            credentials: [
                ['key' => 'api_key', 'label' => 'API key', 'type' => 'secret'],
                ['key' => 'token', 'label' => 'Bearer token', 'type' => 'secret'],
                ['key' => 'username', 'label' => 'Username', 'type' => 'text'],
                ['key' => 'password', 'label' => 'Password', 'type' => 'secret'],
                ['key' => 'client_id', 'label' => 'Client ID', 'type' => 'text'],
                ['key' => 'client_secret', 'label' => 'Client secret', 'type' => 'secret'],
            ],
            actions: ['request' => ['label' => 'Send a request', 'input' => [
                ['key' => 'method', 'label' => 'Method', 'type' => 'select', 'required' => true, 'default' => 'GET', 'options' => $methods],
                ['key' => 'path', 'label' => 'Path', 'type' => 'text', 'required' => true, 'help' => 'Added to the base URL, e.g. /patients?updated_since=2026-01-01'],
                ['key' => 'body', 'label' => 'JSON body', 'type' => 'textarea'],
            ]]],
        );
    }

    public function test(IntegrationConnection $connection): TestResult
    {
        $response = $this->request($connection, 'GET', (string) $connection->setting('test_path', '/'));

        return new TestResult($response->successful(), $response->successful()
            ? __('Connected (:status).', ['status' => $response->status()])
            : __('The service answered :status.', ['status' => $response->status()]));
    }

    public function execute(string $action, array $input, IntegrationConnection $connection): array
    {
        if ($action !== 'request') {
            $this->unknownAction($action);
        }
        $method = strtoupper($this->input($input, 'method'));
        if (! in_array($method, self::METHODS, true)) {
            throw new IntegrationException(__('Unknown method :method.', ['method' => $method]));
        }
        $body = null;
        if (is_string($input['body'] ?? null) && trim($input['body']) !== '') {
            $body = json_decode($input['body'], true);
            if (! is_array($body)) {
                throw new IntegrationException(__('The body is not valid JSON.'));
            }
        }
        $response = $this->request($connection, $method, $this->input($input, 'path'), $body);

        return ['status' => $response->status(), 'body' => $response->json() ?? $response->body()];
    }

    /** @param array<string, mixed>|null $json */
    public function request(IntegrationConnection $connection, string $method, string $path, ?array $json = null): Response
    {
        $url = rtrim((string) $connection->setting('base_url'), '/').'/'.ltrim($path, '/');

        return $this->http->send($connection, $method, $url, $json !== null ? ['json' => $json] : [], fn (PendingRequest $r): PendingRequest => $this->authenticate($r, $connection));
    }

    private function authenticate(PendingRequest $request, IntegrationConnection $connection): PendingRequest
    {
        $headers = [];
        foreach (preg_split('/\R/', (string) $connection->setting('headers', '')) ?: [] as $line) {
            if (str_contains($line, ':')) {
                [$name, $value] = array_map(trim(...), explode(':', $line, 2));
                $headers[$name] = $value;
            }
        }
        $request = $request->withHeaders($headers);

        return match ($connection->setting('auth', 'none')) {
            'api_key' => $request->withHeaders([(string) $connection->setting('api_key_header', 'X-Api-Key') => (string) $connection->credential('api_key')]),
            'bearer' => $request->withToken((string) $connection->credential('token')),
            'basic' => $request->withBasicAuth((string) $connection->credential('username'), (string) $connection->credential('password')),
            'client_credentials' => $request->withToken($this->clientCredentialsToken($connection)),
            default => $request,
        };
    }

    private function clientCredentialsToken(IntegrationConnection $connection): string
    {
        $tokens = $connection->oauth_tokens ?? [];
        if (isset($tokens['access_token']) && ($tokens['expires_at'] ?? 0) > $this->clock->now()->getTimestamp() + 60) {
            return $tokens['access_token'];
        }
        $response = $this->http->send($connection, 'POST', (string) $connection->setting('token_url'), ['form' => array_filter([
            'grant_type' => 'client_credentials',
            'client_id' => $connection->credential('client_id'),
            'client_secret' => $connection->credential('client_secret'),
            'scope' => $connection->setting('scope'),
        ])]);
        $token = $response->json('access_token');
        if (! is_string($token)) {
            throw new IntegrationException(__('The token URL did not return an access token.'));
        }
        $connection->forceFill(['oauth_tokens' => ['access_token' => $token, 'expires_at' => $this->clock->now()->getTimestamp() + (int) $response->json('expires_in', 3600)]])->save();

        return $token;
    }
}
