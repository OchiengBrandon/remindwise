<?php

declare(strict_types=1);

namespace App\Domain\Email\Drivers;

use App\Domain\Email\Data\EmailSendResult;
use App\Domain\Email\Data\OutboundEmail;
use App\Domain\Messaging\Data\ConnectionTest;
use App\Domain\Messaging\Models\ChannelProvider;
use App\Support\Clock\Clock;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\PendingRequest;

/**
 * Amazon SES v2 API (spec 07 §1), signed with AWS Signature V4 so no SDK is needed. Sends the full
 * MIME message (raw content), which keeps custom headers and attachments.
 */
final readonly class SesDriver extends ApiEmailDriver
{
    private const string SERVICE = 'ses';

    public function __construct(Http $http, private Clock $clock)
    {
        parent::__construct($http);
    }

    public function key(): string
    {
        return 'ses';
    }

    public function credentialFields(): array
    {
        return [
            ['key' => 'access_key_id', 'label' => 'Access key ID', 'secret' => true],
            ['key' => 'secret_access_key', 'label' => 'Secret access key', 'secret' => true],
        ];
    }

    public function configFields(): array
    {
        return [
            ['key' => 'region', 'label' => 'Region', 'type' => 'text'],
            ['key' => 'configuration_set', 'label' => 'Configuration set', 'type' => 'text'],
            ['key' => 'endpoint', 'label' => 'API URL', 'type' => 'text'],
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
            'region' => 'eu-west-1', 'configuration_set' => null, 'endpoint' => 'https://email.{region}.amazonaws.com', 'timeout_seconds' => 15,
            'spf_include' => 'amazonses.com', 'dkim_selector' => null, 'return_path_host' => null, 'return_path_target' => null,
        ];
    }

    protected function config(ChannelProvider $provider, string $key): mixed
    {
        if ($key === 'base_url') {
            return str_replace('{region}', (string) parent::config($provider, 'region'), (string) parent::config($provider, 'endpoint'));
        }

        return parent::config($provider, $key);
    }

    public function send(ChannelProvider $provider, OutboundEmail $email): EmailSendResult
    {
        $body = (string) json_encode(array_filter([
            'FromEmailAddress' => self::address($email->fromEmail, $email->fromName),
            'Destination' => array_filter(['ToAddresses' => [$email->to], 'CcAddresses' => $email->cc, 'BccAddresses' => $email->bcc]),
            'Content' => ['Raw' => ['Data' => base64_encode($email->toSymfony()->toString())]],
            'ConfigurationSetName' => $this->config($provider, 'configuration_set'),
            'EmailTags' => [['Name' => 'message_ref', 'Value' => $email->reference]],
        ], static fn (mixed $v): bool => $v !== null && $v !== []), JSON_UNESCAPED_SLASHES);
        $path = '/v2/email/outbound-emails';

        $response = $this->call(fn () => $this->signed($provider, 'POST', $path, $body)->withBody($body, 'application/json')->post($path));

        return new EmailSendResult((string) $response->json('MessageId'));
    }

    public function test(ChannelProvider $provider): ConnectionTest
    {
        $path = '/v2/email/account';

        return $this->probe(fn () => $this->signed($provider, 'GET', $path, '')->get($path), __('Connected to Amazon SES.'));
    }

    /** Adds the AWS Signature V4 headers for one request. */
    private function signed(ChannelProvider $provider, string $method, string $path, string $body): PendingRequest
    {
        $region = (string) $this->config($provider, 'region');
        $host = (string) parse_url((string) $this->config($provider, 'base_url'), PHP_URL_HOST);
        $now = $this->clock->now();
        $amzDate = $now->format('Ymd\THis\Z');
        $date = $now->format('Ymd');
        $hasBody = $method !== 'GET';

        $headers = $hasBody ? ['content-type' => 'application/json', 'host' => $host, 'x-amz-date' => $amzDate] : ['host' => $host, 'x-amz-date' => $amzDate];
        $signedHeaders = implode(';', array_keys($headers));
        $canonical = implode("\n", [
            $method, $path, '',
            implode('', array_map(static fn (string $k, string $v): string => "{$k}:{$v}\n", array_keys($headers), $headers)),
            $signedHeaders, hash('sha256', $body),
        ]);
        $scope = "{$date}/{$region}/".self::SERVICE.'/aws4_request';
        $toSign = implode("\n", ['AWS4-HMAC-SHA256', $amzDate, $scope, hash('sha256', $canonical)]);

        $key = hash_hmac('sha256', $date, 'AWS4'.$this->credential($provider, 'secret_access_key'), true);
        foreach ([$region, self::SERVICE, 'aws4_request'] as $part) {
            $key = hash_hmac('sha256', $part, $key, true);
        }
        $signature = hash_hmac('sha256', $toSign, $key);

        return $this->client($provider)->withHeaders([
            'X-Amz-Date' => $amzDate,
            'Authorization' => sprintf('AWS4-HMAC-SHA256 Credential=%s/%s, SignedHeaders=%s, Signature=%s', $this->credential($provider, 'access_key_id'), $scope, $signedHeaders, $signature),
        ]);
    }
}
