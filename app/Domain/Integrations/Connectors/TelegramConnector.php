<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Connectors;

use App\Domain\Integrations\Data\Definition;
use App\Domain\Integrations\Models\IntegrationConnection;

final class TelegramConnector extends StaffAlertConnector
{
    public function definition(): Definition
    {
        return new Definition(
            key: 'telegram',
            name: 'Telegram',
            category: 'productivity',
            description: 'Send staff alerts to a Telegram group through your own bot.',
            icon: 'telegram',
            authType: 'api_key',
            config: [
                ['key' => 'chat_id', 'label' => 'Chat ID', 'type' => 'text', 'required' => true, 'help' => 'Add the bot to the group, send a message, then open api.telegram.org/bot<token>/getUpdates to read the chat id.'],
                ['key' => 'api_base', 'label' => 'API address', 'type' => 'url', 'default' => 'https://api.telegram.org'],
                ...$this->commonConfig(),
            ],
            credentials: [['key' => 'bot_token', 'label' => 'Bot token', 'type' => 'secret', 'required' => true, 'help' => 'From @BotFather.']],
            actions: $this->commonActions(),
            docsUrl: 'https://core.telegram.org/bots/api#sendmessage',
        );
    }

    public function post(IntegrationConnection $connection, string $title, ?string $body = null, ?string $url = null): void
    {
        $base = rtrim((string) $connection->setting('api_base', 'https://api.telegram.org'), '/');
        $text = $title.($body !== null ? "\n".$body : '').($url !== null ? "\n".$url : '');
        $this->ensureOk($this->http->send($connection, 'POST', $base.'/bot'.$connection->credential('bot_token').'/sendMessage', ['json' => [
            'chat_id' => (string) $connection->setting('chat_id'),
            'text' => $text,
            'disable_web_page_preview' => true,
        ]]));
    }
}
