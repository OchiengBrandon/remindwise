<?php

declare(strict_types=1);

namespace App\Domain\Email\Drivers;

use App\Domain\Email\Data\EmailSendResult;
use App\Domain\Email\Data\OutboundEmail;
use App\Domain\Messaging\Data\ConnectionTest;
use App\Domain\Messaging\Models\ChannelProvider;

/** SendGrid v3 Mail Send (spec 07 §1): API key. The message id comes back in the X-Message-Id header. */
final readonly class SendGridDriver extends ApiEmailDriver
{
    public function key(): string
    {
        return 'sendgrid';
    }

    public function credentialFields(): array
    {
        return [['key' => 'api_key', 'label' => 'API key', 'secret' => true]];
    }

    public function configFields(): array
    {
        return [
            ['key' => 'base_url', 'label' => 'API URL', 'type' => 'text'],
            ['key' => 'timeout_seconds', 'label' => 'Timeout (seconds)', 'type' => 'number'],
            ['key' => 'spf_include', 'label' => 'SPF include', 'type' => 'text'],
            ['key' => 'dkim_selector', 'label' => 'DKIM selector', 'type' => 'text'],
            ['key' => 'return_path_host', 'label' => 'Return-Path host', 'type' => 'text'],
            ['key' => 'return_path_target', 'label' => 'Return-Path points to', 'type' => 'text'],
        ];
    }

    public function defaultConfig(): array
    {
        return [
            'base_url' => 'https://api.sendgrid.com', 'timeout_seconds' => 15,
            'spf_include' => 'sendgrid.net', 'dkim_selector' => 's1', 'return_path_host' => 'em', 'return_path_target' => 'sendgrid.net',
        ];
    }

    public function send(ChannelProvider $provider, OutboundEmail $email): EmailSendResult
    {
        $people = static fn (array $list): array => array_map(static fn (string $e): array => ['email' => $e], $list);
        $personalization = array_filter([
            'to' => [['email' => $email->to]],
            'cc' => $people($email->cc),
            'bcc' => $people($email->bcc),
            'custom_args' => ['message_ref' => $email->reference],
        ], static fn (array $v): bool => $v !== []);
        $payload = array_filter([
            'personalizations' => [$personalization],
            'from' => array_filter(['email' => $email->fromEmail, 'name' => $email->fromName]),
            'reply_to' => $email->replyTo === null ? null : ['email' => $email->replyTo],
            'subject' => $email->subject,
            'content' => [['type' => 'text/plain', 'value' => $email->text], ['type' => 'text/html', 'value' => $email->html]],
            'headers' => $email->headers === [] ? null : $email->headers,
            'attachments' => array_map(static fn (array $a): array => ['content' => base64_encode($a['content']), 'filename' => $a['name'], 'type' => $a['mime']], $email->attachments),
        ], static fn (mixed $v): bool => $v !== null && $v !== []);

        $response = $this->call(fn () => $this->client($provider)->withToken($this->credential($provider, 'api_key'))->post('/v3/mail/send', $payload));

        return new EmailSendResult((string) ($response->header('X-Message-Id') ?: $email->reference));
    }

    public function test(ChannelProvider $provider): ConnectionTest
    {
        return $this->probe(fn () => $this->client($provider)->withToken($this->credential($provider, 'api_key'))->get('/v3/scopes'), __('Connected to SendGrid.'));
    }
}
