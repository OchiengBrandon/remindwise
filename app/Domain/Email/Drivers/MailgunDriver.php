<?php

declare(strict_types=1);

namespace App\Domain\Email\Drivers;

use App\Domain\Email\Data\EmailSendResult;
use App\Domain\Email\Data\OutboundEmail;
use App\Domain\Messaging\Data\ConnectionTest;
use App\Domain\Messaging\Models\ChannelProvider;

/** Mailgun API (spec 07 §1): domain, API key, region (US or EU endpoint). */
final readonly class MailgunDriver extends ApiEmailDriver
{
    public function key(): string
    {
        return 'mailgun';
    }

    public function credentialFields(): array
    {
        return [['key' => 'api_key', 'label' => 'API key', 'secret' => true]];
    }

    public function configFields(): array
    {
        return [
            ['key' => 'domain', 'label' => 'Sending domain', 'type' => 'text'],
            ['key' => 'region', 'label' => 'Region', 'type' => 'select', 'options' => ['us', 'eu']],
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
            'domain' => null, 'region' => 'us', 'timeout_seconds' => 15,
            'endpoints' => ['us' => 'https://api.mailgun.net', 'eu' => 'https://api.eu.mailgun.net'],
            'spf_include' => 'mailgun.org', 'dkim_selector' => 'mx', 'return_path_host' => 'email', 'return_path_target' => 'mailgun.org',
        ];
    }

    protected function config(ChannelProvider $provider, string $key): mixed
    {
        if ($key === 'base_url') {
            $endpoints = (array) parent::config($provider, 'endpoints');

            return $endpoints[(string) parent::config($provider, 'region')] ?? reset($endpoints);
        }

        return parent::config($provider, $key);
    }

    public function send(ChannelProvider $provider, OutboundEmail $email): EmailSendResult
    {
        $request = $this->client($provider)->withBasicAuth('api', $this->credential($provider, 'api_key'))->asMultipart();
        foreach ($email->attachments as $file) {
            $request = $request->attach('attachment', $file['content'], $file['name'], ['Content-Type' => $file['mime']]);
        }
        $fields = [
            'from' => self::address($email->fromEmail, $email->fromName),
            'to' => $email->to,
            'subject' => $email->subject,
            'html' => $email->html,
            'text' => $email->text,
            'v:message_ref' => $email->reference,
        ];
        if ($email->cc !== []) {
            $fields['cc'] = implode(',', $email->cc);
        }
        if ($email->bcc !== []) {
            $fields['bcc'] = implode(',', $email->bcc);
        }
        if ($email->replyTo !== null) {
            $fields['h:Reply-To'] = $email->replyTo;
        }
        foreach ($email->headers as $name => $value) {
            $fields['h:'.$name] = $value;
        }
        $domain = rawurlencode((string) $this->config($provider, 'domain'));
        $response = $this->call(fn () => $request->post("/v3/{$domain}/messages", $fields));

        return new EmailSendResult(trim((string) $response->json('id'), '<>'));
    }

    public function test(ChannelProvider $provider): ConnectionTest
    {
        $domain = rawurlencode((string) $this->config($provider, 'domain'));

        return $this->probe(fn () => $this->client($provider)->withBasicAuth('api', $this->credential($provider, 'api_key'))->get("/v3/domains/{$domain}"), __('Connected to Mailgun.'));
    }
}
