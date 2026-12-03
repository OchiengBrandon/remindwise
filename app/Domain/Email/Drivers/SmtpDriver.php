<?php

declare(strict_types=1);

namespace App\Domain\Email\Drivers;

use App\Domain\Email\Contracts\EmailDriver;
use App\Domain\Email\Data\EmailSendResult;
use App\Domain\Email\Data\OutboundEmail;
use App\Domain\Email\Support\EmailSendFailed;
use App\Domain\Email\Support\EmailTransportFactory;
use App\Domain\Messaging\Data\ConnectionTest;
use App\Domain\Messaging\Models\ChannelProvider;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * Any SMTP server (spec 07 §1): host, port, encryption, username, password, timeout, local domain.
 * The transport is built from this workspace's row for every send, never shared between workspaces.
 */
final readonly class SmtpDriver implements EmailDriver
{
    public function __construct(private EmailTransportFactory $transports) {}

    public function key(): string
    {
        return 'smtp';
    }

    public function credentialFields(): array
    {
        return [
            ['key' => 'username', 'label' => 'Username', 'secret' => false],
            ['key' => 'password', 'label' => 'Password', 'secret' => true],
        ];
    }

    public function configFields(): array
    {
        return [
            ['key' => 'host', 'label' => 'Host', 'type' => 'text'],
            ['key' => 'port', 'label' => 'Port', 'type' => 'number'],
            ['key' => 'encryption', 'label' => 'Encryption', 'type' => 'select', 'options' => ['tls', 'ssl', 'none']],
            ['key' => 'timeout_seconds', 'label' => 'Timeout (seconds)', 'type' => 'number'],
            ['key' => 'local_domain', 'label' => 'Local domain (HELO)', 'type' => 'text'],
            ['key' => 'spf_include', 'label' => 'SPF include', 'type' => 'text'],
            ['key' => 'dkim_selector', 'label' => 'DKIM selector', 'type' => 'text'],
            ['key' => 'return_path_host', 'label' => 'Return-Path host', 'type' => 'text'],
            ['key' => 'return_path_target', 'label' => 'Return-Path points to', 'type' => 'text'],
        ];
    }

    public function defaultConfig(): array
    {
        return [
            'host' => null, 'port' => 587, 'encryption' => 'tls', 'timeout_seconds' => 15, 'local_domain' => null,
            'spf_include' => null, 'dkim_selector' => null, 'return_path_host' => null, 'return_path_target' => null,
        ];
    }

    public function send(ChannelProvider $provider, OutboundEmail $email): EmailSendResult
    {
        try {
            $sent = $this->transport($provider)->send($email->toSymfony());
        } catch (TransportExceptionInterface $e) {
            // 5xx SMTP replies are permanent; everything else (timeouts, 4xx, connection) can be retried.
            $permanent = preg_match('/\b5\d\d\b/', $e->getMessage()) === 1;
            throw new EmailSendFailed('smtp', mb_substr($e->getMessage(), 0, 300), ! $permanent);
        }

        return new EmailSendResult($sent?->getMessageId() ?? $email->reference, $sent?->getMessageId());
    }

    public function test(ChannelProvider $provider): ConnectionTest
    {
        $started = hrtime(true);
        try {
            $transport = $this->transport($provider);
            if ($transport instanceof EsmtpTransport) {
                $transport->start();
                $transport->stop();
            }
        } catch (TransportExceptionInterface $e) {
            return new ConnectionTest(false, $e->getMessage(), null, (int) ((hrtime(true) - $started) / 1_000_000));
        }

        return new ConnectionTest(true, __('Signed in to the mail server.'), null, (int) ((hrtime(true) - $started) / 1_000_000));
    }

    private function transport(ChannelProvider $provider): TransportInterface
    {
        $config = [...$this->defaultConfig(), ...($provider->config ?? [])];
        $credentials = $provider->credentials ?? [];
        $encryption = (string) $config['encryption'];

        return $this->transports->make(array_filter([
            'transport' => 'smtp',
            'scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp',
            'host' => (string) $config['host'],
            'port' => (int) $config['port'],
            'username' => $credentials['username'] ?? null,
            'password' => $credentials['password'] ?? null,
            'timeout' => (int) $config['timeout_seconds'],
            'local_domain' => $config['local_domain'],
            'auto_tls' => $encryption !== 'none',
        ], static fn (mixed $v): bool => $v !== null && $v !== ''));
    }
}
