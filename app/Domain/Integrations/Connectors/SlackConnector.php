<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Connectors;

use App\Domain\Integrations\Data\Definition;
use App\Domain\Integrations\Models\IntegrationConnection;

final class SlackConnector extends StaffAlertConnector
{
    public function definition(): Definition
    {
        return new Definition(
            key: 'slack',
            name: 'Slack',
            category: 'productivity',
            description: 'Post staff alerts and workflow messages to a Slack channel.',
            icon: 'slack',
            authType: 'api_key',
            config: $this->commonConfig(),
            credentials: [['key' => 'webhook_url', 'label' => 'Incoming webhook URL', 'type' => 'secret', 'required' => true, 'help' => 'Slack → Apps → Incoming Webhooks → Add to channel, then copy the URL.']],
            actions: $this->commonActions(),
            docsUrl: 'https://api.slack.com/messaging/webhooks',
        );
    }

    public function post(IntegrationConnection $connection, string $title, ?string $body = null, ?string $url = null): void
    {
        $text = '*'.$title.'*'.($body !== null ? "\n".$body : '').($url !== null ? "\n<".$url.'>' : '');
        $this->ensureOk($this->http->send($connection, 'POST', (string) $connection->credential('webhook_url'), ['json' => ['text' => $text]]));
    }
}
