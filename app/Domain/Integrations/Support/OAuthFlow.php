<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Support;

use App\Domain\Integrations\Contracts\OAuthConnector;
use App\Domain\Integrations\Exceptions\IntegrationException;
use App\Domain\Integrations\Models\IntegrationConnection;
use App\Support\Clock\Clock;
use App\Support\Facades\Settings;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Str;

/**
 * OAuth2 authorisation code flow with state and PKCE (spec 13 §3), token storage (encrypted on the
 * connection) and refresh before expiry.
 */
final readonly class OAuthFlow
{
    private const string SESSION = 'integrations.oauth.';

    // The registry is resolved on use: connectors depend on this class, so it cannot depend on them.
    public function __construct(private Container $container, private IntegrationHttp $http, private Clock $clock) {}

    public function redirectUri(string $definitionKey): string
    {
        return route('integrations.oauth.callback', ['definition' => $definitionKey]);
    }

    /** The provider's consent URL; remembers state + PKCE verifier in the session. */
    public function start(IntegrationConnection $connection, Session $session, string $returnUrl): string
    {
        $oauth = $this->connector($connection)->oauth($connection);
        if (($oauth['client_id'] ?? null) === null || $oauth['client_id'] === '') {
            throw new IntegrationException(__('Sign-in for this service is not set up yet. A platform administrator must add its OAuth client ID and secret.'));
        }
        $state = Str::random(40);
        $verifier = Str::random(96);
        $session->put(self::SESSION.$state, ['connection' => $connection->id, 'tenant' => $connection->tenant_id, 'verifier' => $verifier, 'return' => $returnUrl]);

        return $oauth['authorize_url'].'?'.http_build_query([
            'client_id' => $oauth['client_id'],
            'redirect_uri' => $this->redirectUri($connection->definition_key),
            'response_type' => 'code',
            'scope' => implode(' ', $oauth['scopes']),
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            ...($oauth['params'] ?? []),
        ]);
    }

    /**
     * Takes (and forgets) the pending sign-in for $state.
     *
     * @return array{connection: string, tenant: string, verifier: string, return: string}|null
     */
    public function pull(Session $session, string $state): ?array
    {
        $pending = $state === '' ? null : $session->pull(self::SESSION.$state);
        if (! is_array($pending)) {
            return null;
        }

        return [
            'connection' => (string) ($pending['connection'] ?? ''),
            'tenant' => (string) ($pending['tenant'] ?? ''),
            'verifier' => (string) ($pending['verifier'] ?? ''),
            'return' => (string) ($pending['return'] ?? '/'),
        ];
    }

    /** Exchanges the authorisation code; the connection must be resolved inside its tenant. */
    public function complete(IntegrationConnection $connection, string $code, string $verifier): void
    {
        $oauth = $this->connector($connection)->oauth($connection);
        $response = $this->http->send($connection, 'POST', $oauth['token_url'], ['form' => [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->redirectUri($connection->definition_key),
            'client_id' => (string) $oauth['client_id'],
            'client_secret' => (string) $oauth['client_secret'],
            'code_verifier' => $verifier,
        ]]);
        $this->store($connection, $response->json() ?? [], $response->successful());
    }

    /** A usable access token, refreshed first when it is about to expire. */
    public function accessToken(IntegrationConnection $connection): string
    {
        $tokens = $connection->oauth_tokens ?? [];
        $margin = Settings::get('integrations.oauth.refresh_before_minutes')->int() * 60;
        if (($tokens['expires_at'] ?? 0) - $margin <= $this->clock->now()->getTimestamp()) {
            $this->refresh($connection);
            $tokens = $connection->oauth_tokens ?? [];
        }

        return (string) ($tokens['access_token'] ?? throw new IntegrationException(__('Not signed in. Connect the account again.')));
    }

    public function needsRefresh(IntegrationConnection $connection): bool
    {
        $expires = ($connection->oauth_tokens ?? [])['expires_at'] ?? null;

        return $expires !== null && $expires - Settings::get('integrations.oauth.refresh_before_minutes')->int() * 60 <= $this->clock->now()->getTimestamp();
    }

    public function refresh(IntegrationConnection $connection): void
    {
        $refresh = ($connection->oauth_tokens ?? [])['refresh_token'] ?? null;
        if ($refresh === null) {
            $connection->forceFill(['status' => IntegrationConnection::PENDING_AUTH])->save();
            throw new IntegrationException(__('Not signed in. Connect the account again.'));
        }
        $oauth = $this->connector($connection)->oauth($connection);
        $response = $this->http->send($connection, 'POST', $oauth['token_url'], ['form' => [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refresh,
            'client_id' => (string) $oauth['client_id'],
            'client_secret' => (string) $oauth['client_secret'],
        ]]);
        $this->store($connection, $response->json() ?? [], $response->successful());
    }

    /** @param array<string, mixed> $body */
    private function store(IntegrationConnection $connection, array $body, bool $ok): void
    {
        if (! $ok || ! isset($body['access_token'])) {
            $connection->forceFill(['status' => IntegrationConnection::PENDING_AUTH])->save();
            throw new IntegrationException(__('The service refused the sign-in: :reason', ['reason' => (string) ($body['error_description'] ?? $body['error'] ?? __('unknown reason'))]));
        }
        $previous = $connection->oauth_tokens ?? [];
        $connection->forceFill([
            'oauth_tokens' => [
                'access_token' => (string) $body['access_token'],
                // Providers send a refresh token only on first consent; keep the earlier one.
                'refresh_token' => (string) ($body['refresh_token'] ?? $previous['refresh_token'] ?? ''),
                'expires_at' => $this->clock->now()->getTimestamp() + (int) ($body['expires_in'] ?? 3600),
                'scopes' => (string) ($body['scope'] ?? $previous['scopes'] ?? ''),
            ],
            'status' => IntegrationConnection::CONNECTED,
        ])->save();
    }

    private function connector(IntegrationConnection $connection): OAuthConnector
    {
        $connector = $this->container->make(ConnectorRegistry::class)->get($connection->definition_key);
        if (! $connector instanceof OAuthConnector) {
            throw new IntegrationException(__('This integration does not use sign-in.'));
        }

        return $connector;
    }
}
