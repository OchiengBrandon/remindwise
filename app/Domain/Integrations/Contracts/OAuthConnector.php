<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Contracts;

use App\Domain\Integrations\Models\IntegrationConnection;

/** A connector signed in through OAuth2 authorisation code + PKCE (spec 13 §3). */
interface OAuthConnector extends IntegrationConnector
{
    /**
     * @return array{authorize_url: string, token_url: string, scopes: list<string>, client_id: string|null, client_secret: string|null, params?: array<string, string>}
     */
    public function oauth(IntegrationConnection $connection): array;
}
