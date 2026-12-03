<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Connectors;

use App\Domain\Integrations\Data\Definition;
use App\Domain\Integrations\Models\IntegrationConnection;

final class TeamsConnector extends StaffAlertConnector
{
    public function definition(): Definition
    {
        return new Definition(
            key: 'teams',
            name: 'Microsoft Teams',
            category: 'productivity',
            description: 'Post staff alerts and workflow messages to a Teams channel.',
            icon: 'teams',
            authType: 'api_key',
            config: $this->commonConfig(),
            credentials: [['key' => 'webhook_url', 'label' => 'Channel webhook URL', 'type' => 'secret', 'required' => true, 'help' => 'In the channel: Workflows → "Post to a channel when a webhook request is received", then copy the URL.']],
            actions: $this->commonActions(),
            docsUrl: 'https://learn.microsoft.com/microsoftteams/platform/webhooks-and-connectors/how-to/add-incoming-webhook',
        );
    }

    public function post(IntegrationConnection $connection, string $title, ?string $body = null, ?string $url = null): void
    {
        $blocks = [['type' => 'TextBlock', 'text' => $title, 'weight' => 'Bolder', 'wrap' => true]];
        if ($body !== null) {
            $blocks[] = ['type' => 'TextBlock', 'text' => $body, 'wrap' => true];
        }
        $card = ['$schema' => 'http://adaptivecards.io/schemas/adaptive-card.json', 'type' => 'AdaptiveCard', 'version' => '1.4', 'body' => $blocks,
            'actions' => $url !== null ? [['type' => 'Action.OpenUrl', 'title' => __('Open'), 'url' => $url]] : []];
        $this->ensureOk($this->http->send($connection, 'POST', (string) $connection->credential('webhook_url'), ['json' => [
            'type' => 'message',
            'attachments' => [['contentType' => 'application/vnd.microsoft.card.adaptive', 'content' => $card]],
        ]]));
    }
}
