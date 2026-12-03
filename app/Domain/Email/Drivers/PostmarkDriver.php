<?php

declare(strict_types=1);

namespace App\Domain\Email\Drivers;

use App\Domain\Email\Data\EmailSendResult;
use App\Domain\Email\Data\OutboundEmail;
use App\Domain\Messaging\Data\ConnectionTest;
use App\Domain\Messaging\Models\ChannelProvider;

/** Postmark API (spec 07 §1): server token, message stream. */
final readonly class PostmarkDriver extends ApiEmailDriver
{
    public function key(): string
    {
        return 'postmark';
    }

    public function credentialFields(): array
    {
        return [['key' => 'server_token', 'label' => 'Server token', 'secret' => true]];
    }

    public function configFields(): array
    {
        return [
            ['key' => 'message_stream', 'label' => 'Message stream', 'type' => 'text'],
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
            'message_stream' => 'outbound', 'base_url' => 'https://api.postmarkapp.com', 'timeout_seconds' => 15,
            'spf_include' => 'spf.mtasv.net', 'dkim_selector' => null, 'return_path_host' => 'pm-bounces', 'return_path_target' => 'pm.mtasv.net',
        ];
    }

    public function send(ChannelProvider $provider, OutboundEmail $email): EmailSendResult
    {
        $payload = array_filter([
            'From' => self::address($email->fromEmail, $email->fromName),
            'To' => $email->to,
            'Cc' => $email->cc === [] ? null : implode(',', $email->cc),
            'Bcc' => $email->bcc === [] ? null : implode(',', $email->bcc),
            'ReplyTo' => $email->replyTo,
            'Subject' => $email->subject,
            'HtmlBody' => $email->html,
            'TextBody' => $email->text,
            'MessageStream' => (string) $this->config($provider, 'message_stream'),
            'Metadata' => ['message_ref' => $email->reference],
            'Headers' => array_map(static fn (string $n, string $v): array => ['Name' => $n, 'Value' => $v], array_keys($email->headers), $email->headers),
            'Attachments' => array_map(static fn (array $a): array => ['Name' => $a['name'], 'Content' => base64_encode($a['content']), 'ContentType' => $a['mime']], $email->attachments),
        ], static fn (mixed $v): bool => $v !== null && $v !== []);

        $response = $this->call(fn () => $this->client($provider)->withHeaders(['X-Postmark-Server-Token' => $this->credential($provider, 'server_token')])->post('/email', $payload));

        return new EmailSendResult((string) $response->json('MessageID'));
    }

    public function test(ChannelProvider $provider): ConnectionTest
    {
        return $this->probe(fn () => $this->client($provider)->withHeaders(['X-Postmark-Server-Token' => $this->credential($provider, 'server_token')])->get('/server'), __('Connected to Postmark.'));
    }
}
