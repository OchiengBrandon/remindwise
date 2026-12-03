<?php

declare(strict_types=1);

namespace App\Domain\Email\Drivers;

use App\Domain\Email\Data\EmailSendResult;
use App\Domain\Email\Data\OutboundEmail;
use App\Domain\Messaging\Data\ConnectionTest;
use App\Domain\Messaging\Models\ChannelProvider;

/** Resend API (spec 07 §1): API key. */
final readonly class ResendDriver extends ApiEmailDriver
{
    public function key(): string
    {
        return 'resend';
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
            'base_url' => 'https://api.resend.com', 'timeout_seconds' => 15,
            'spf_include' => 'amazonses.com', 'dkim_selector' => 'resend', 'return_path_host' => 'send', 'return_path_target' => null,
        ];
    }

    public function send(ChannelProvider $provider, OutboundEmail $email): EmailSendResult
    {
        $payload = array_filter([
            'from' => self::address($email->fromEmail, $email->fromName),
            'to' => [$email->to],
            'cc' => $email->cc,
            'bcc' => $email->bcc,
            'reply_to' => $email->replyTo,
            'subject' => $email->subject,
            'html' => $email->html,
            'text' => $email->text,
            'headers' => $email->headers === [] ? null : $email->headers,
            'tags' => [['name' => 'message_ref', 'value' => $email->reference]],
            'attachments' => array_map(static fn (array $a): array => ['filename' => $a['name'], 'content' => base64_encode($a['content']), 'content_type' => $a['mime']], $email->attachments),
        ], static fn (mixed $v): bool => $v !== null && $v !== []);

        $response = $this->call(fn () => $this->client($provider)->withToken($this->credential($provider, 'api_key'))
            ->withHeaders(['Idempotency-Key' => $email->reference])->post('/emails', $payload));

        return new EmailSendResult((string) $response->json('id'));
    }

    public function test(ChannelProvider $provider): ConnectionTest
    {
        return $this->probe(fn () => $this->client($provider)->withToken($this->credential($provider, 'api_key'))->get('/domains'), __('Connected to Resend.'));
    }
}
