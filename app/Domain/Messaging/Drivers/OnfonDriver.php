<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Drivers;

use App\Domain\Messaging\Contracts\SmsDriver;
use App\Domain\Messaging\Data\ConnectionTest;
use App\Domain\Messaging\Data\OutboundSms;
use App\Domain\Messaging\Data\SendResult;
use App\Domain\Messaging\Models\ChannelProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Onfon Media REST driver (spec 06 §4). Base URL, paths and the DLR status map are provider config
 * (editable), because Onfon's docs differ between versions. Credentials: AccessKey header, ApiKey,
 * ClientId. Numbers are sent as 2547XXXXXXXX.
 */
final readonly class OnfonDriver implements SmsDriver
{
    public function __construct(private Http $http) {}

    public function key(): string
    {
        return 'onfon';
    }

    public function credentialFields(): array
    {
        return [
            ['key' => 'api_key', 'label' => 'ApiKey', 'secret' => true],
            ['key' => 'client_id', 'label' => 'ClientId', 'secret' => true],
            ['key' => 'access_key', 'label' => 'AccessKey', 'secret' => true],
        ];
    }

    public function defaultConfig(): array
    {
        return [
            'base_url' => 'https://api.onfonmedia.co.ke/v1/sms',
            'paths' => ['send' => '/SendBulkSMS', 'balance' => '/Balance'],
            'timeout_seconds' => 20,
            // "callback": wait for delivery reports pushed to the DLR URL; "none": the account cannot
            // push them, so a message Onfon accepts counts as sent.
            'dlr_mode' => 'callback',
            // Body field that carries the DLR URL on each send, for accounts that accept one per request.
            'callback_url_field' => '',
            // Onfon accounts accept at most 20 numbers per request (message_parameters limit).
            'batch_size' => 20,
            // Reads the account's limit out of a "too many messages" refusal so the batch size adapts.
            'batch_limit_pattern' => '/max(?:imum)?\\s+number\\s+of\\s+messages\\D*(\\d+)/i',
            'status_map' => [
                'DELIVRD' => 'delivered', 'DELIVERED' => 'delivered', 'DELIVEREDTOTERMINAL' => 'delivered',
                'UNDELIV' => 'failed', 'UNDELIVERABLE' => 'failed', 'FAILED' => 'failed', 'ABSENT' => 'failed',
                'EXPIRED' => 'expired', 'REJECTD' => 'rejected', 'REJECTED' => 'rejected', 'DND' => 'rejected',
                'ACCEPTD' => 'sent', 'ENROUTE' => 'sent', 'SUBMITTED' => 'sent',
            ],
        ];
    }

    public function send(ChannelProvider $provider, string $senderId, array $batch): SendResult
    {
        $creds = $provider->credentials ?? [];
        $payload = [
            'SenderId' => $senderId,
            'IsUnicode' => collect($batch)->contains(fn ($m): bool => $m->unicode),
            'IsFlash' => false,
            'MessageParameters' => array_map(fn (OutboundSms $m): array => ['Number' => ltrim($m->to, '+'), 'Text' => $m->text], $batch),
            'ApiKey' => $creds['api_key'] ?? '',
            'ClientId' => $creds['client_id'] ?? '',
        ];
        $callbackField = (string) (($provider->config ?? [])['callback_url_field'] ?? '');
        if ($callbackField !== '' && $provider->waitsForDeliveryReports()) {
            $payload[$callbackField] = $provider->deliveryReportUrl();
        }

        try {
            $response = $this->request($provider)->post($this->url($provider, 'send'), $payload);
        } catch (ConnectionException $e) {
            return $this->allFailed($batch, 'transport', $e->getMessage(), true);
        }

        $body = $response->json();
        $limit = is_array($body) ? $this->batchLimit($provider, $body) : null;
        if ($limit !== null && $limit < count($batch)) {
            return new SendResult([], $this->allFailed($batch, 'batch_limit', __('The provider accepts at most :count messages per request.', ['count' => $limit]), true)->failed, $limit);
        }

        if (! $response->successful() || ! is_array($body)) {
            return $this->allFailed($batch, 'http_'.$response->status(), mb_substr($response->body(), 0, 300), $response->serverError());
        }

        $code = (int) ($body['ErrorCode'] ?? -1);
        if ($code !== 0) {
            return $this->allFailed($batch, 'onfon_'.$code, (string) ($body['ErrorDescription'] ?? 'Rejected'), false);
        }

        // Data[] carries one entry per number; match on the number (Onfon echoes it back).
        $ids = [];
        foreach ((array) ($body['Data'] ?? []) as $row) {
            if (is_array($row)) {
                $ids[ltrim((string) ($row['MobileNumber'] ?? ''), '+')][] = $row;
            }
        }

        $accepted = [];
        $failed = [];
        foreach ($batch as $sms) {
            $row = array_shift($ids[ltrim($sms->to, '+')]);
            $rowCode = is_array($row) ? (int) ($row['MessageErrorCode'] ?? 0) : 0;
            if ($rowCode !== 0) {
                $failed[$sms->messageId] = ['code' => 'onfon_'.$rowCode, 'message' => (string) ($row['MessageErrorDescription'] ?? ''), 'retryable' => false];
            } else {
                $accepted[$sms->messageId] = is_array($row) && isset($row['MessageId']) ? (string) $row['MessageId'] : null;
            }
        }

        return new SendResult($accepted, $failed);
    }

    public function test(ChannelProvider $provider): ConnectionTest
    {
        $creds = $provider->credentials ?? [];
        $started = hrtime(true);

        try {
            $response = $this->request($provider)->get($this->url($provider, 'balance'), ['ApiKey' => $creds['api_key'] ?? '', 'ClientId' => $creds['client_id'] ?? '']);
        } catch (Throwable $e) {
            return new ConnectionTest(false, $e->getMessage());
        }
        $latency = (int) ((hrtime(true) - $started) / 1e6);
        $body = $response->json();

        if (! $response->successful() || ! is_array($body) || (int) ($body['ErrorCode'] ?? -1) !== 0) {
            $error = is_array($body) ? (string) ($body['ErrorDescription'] ?? $response->status()) : (string) $response->status();

            return new ConnectionTest(false, __('Onfon refused the request: :error', ['error' => $error]), null, $latency);
        }

        $credits = (string) (($body['Data'][0]['Credits'] ?? '') ?: '');

        return new ConnectionTest(true, __('Connected.'), self::parseCredits($credits), $latency);
    }

    public function parseDeliveryReports(ChannelProvider $provider, array $input): array
    {
        // Field names can be overridden per provider (`dlr.id_field`, `dlr.status_field`) if the portal sends others.
        $fields = (array) (($provider->config ?? [])['dlr'] ?? []);
        $pick = static function (array $names) use ($input): mixed {
            foreach ($names as $name) {
                if (is_string($name) && $name !== '' && isset($input[$name]) && $input[$name] !== '') {
                    return $input[$name];
                }
            }

            return null;
        };
        $id = $pick([$fields['id_field'] ?? null, 'messageId', 'MessageId', 'message_id', 'msgId', 'id']);
        if (! is_scalar($id) || (string) $id === '') {
            return [];
        }
        $id = (string) $id;

        $raw = strtoupper(trim((string) $pick([$fields['status_field'] ?? null, 'status', 'Status', 'deliveryStatus', 'DeliveryStatus', 'dlrStatus'])));
        $map = array_change_key_case((array) (($provider->config ?? [])['status_map'] ?? $this->defaultConfig()['status_map']), CASE_UPPER);
        $status = $map[$raw] ?? 'unknown';
        if ($status === 'unknown') {
            Log::warning('onfon dlr status not mapped', ['raw' => $raw]);
        }

        return [[
            'provider_message_id' => $id,
            'status' => (string) $status,
            'raw' => $raw,
            'error' => isset($input['errorCode']) && (string) $input['errorCode'] !== '000' && (string) $input['errorCode'] !== '0' ? (string) $input['errorCode'] : null,
            'at' => isset($input['doneDate']) ? (string) $input['doneDate'] : null,
        ]];
    }

    /**
     * The per-request message limit named in a refusal (top-level or per-number description).
     *
     * @param  array<mixed>  $body
     */
    private function batchLimit(ChannelProvider $provider, array $body): ?int
    {
        $pattern = (string) (($provider->config ?? [])['batch_limit_pattern'] ?? $this->defaultConfig()['batch_limit_pattern']);
        $texts = [(string) ($body['ErrorDescription'] ?? '')];
        foreach ((array) ($body['Data'] ?? []) as $row) {
            if (is_array($row)) {
                $texts[] = (string) ($row['MessageErrorDescription'] ?? '');
            }
        }

        foreach ($texts as $text) {
            if ($text !== '' && @preg_match($pattern, $text, $m) === 1 && isset($m[1]) && (int) $m[1] > 0) {
                return (int) $m[1];
            }
        }

        return null;
    }

    /** "KSh7578560.8000" → "7578560.80" (tolerant: strips any non-numeric prefix). */
    public static function parseCredits(string $credits): ?string
    {
        if (preg_match('/-?\d+(?:[.,]\d+)?/', str_replace(',', '', $credits), $m) !== 1) {
            return null;
        }

        return number_format((float) $m[0], 2, '.', '');
    }

    private function request(ChannelProvider $provider): PendingRequest
    {
        $creds = $provider->credentials ?? [];
        $config = $provider->config ?? [];

        return $this->http->acceptJson()->asJson()
            ->timeout((int) ($config['timeout_seconds'] ?? 20))
            ->withHeaders(array_filter(['AccessKey' => $creds['access_key'] ?? null]));
    }

    private function url(ChannelProvider $provider, string $path): string
    {
        $config = $provider->config ?? [];
        $defaults = $this->defaultConfig();

        return rtrim((string) ($config['base_url'] ?? $defaults['base_url']), '/').($config['paths'][$path] ?? $defaults['paths'][$path]);
    }

    /** @param list<OutboundSms> $batch */
    private function allFailed(array $batch, string $code, string $message, bool $retryable): SendResult
    {
        $failed = [];
        foreach ($batch as $sms) {
            $failed[$sms->messageId] = ['code' => $code, 'message' => $message, 'retryable' => $retryable];
        }

        return new SendResult([], $failed);
    }
}
