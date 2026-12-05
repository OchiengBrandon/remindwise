<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Actions;

use App\Domain\Messaging\Models\SmsTemplate;
use App\Domain\Messaging\Support\Audience;
use App\Domain\Messaging\Support\MessageContext;
use App\Domain\Messaging\Support\OutboxKick;
use App\Domain\Messaging\Support\SegmentCalculator;
use App\Domain\Messaging\Support\TemplateRenderer;
use App\Domain\Records\Models\Person;
use App\Domain\Records\Support\ConsentLedger;
use App\Support\Phone\PhoneNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Quick Send / bulk send (spec 08 §4–5): people from an audience plus typed numbers, a template or
 * free text, now or later. `review()` gives the breakdown shown before sending.
 */
final readonly class SendBulk
{
    /** source_type of a send that repeats an earlier one for the people who never got it. */
    public const string RESEND_SOURCE = 'resend';

    public function __construct(private QueueMessage $queue, private ConsentLedger $consent) {}

    /**
     * @param  array{audience: string, person_ids: list<string>, numbers: list<string>, category: string, body: string|null, template_key: string|null}  $input
     * @return array{people: int, numbers: int, will_send: int, skipped: array<string, int>, segments: int, sample: string}
     */
    public function review(array $input): array
    {
        $people = Audience::query($input['audience'], $input['person_ids'])->get();
        $skipped = ['opted_out' => 0, 'invalid_address' => 0, 'duplicate' => 0];
        $seen = [];
        $segments = 0;
        $will = 0;
        $sample = '';

        foreach ($people as $person) {
            $phone = PhoneNormalizer::e164($person->phone_primary);
            $reason = match (true) {
                $phone === null => 'invalid_address',
                isset($seen[$phone]) => 'duplicate',
                ! $this->consent->allows($person, 'sms', $input['category']) => 'opted_out',
                default => null,
            };
            if ($reason !== null) {
                $skipped[$reason]++;

                continue;
            }
            $seen[$phone] = true;
            $text = $this->preview($input, $person);
            $sample = $sample === '' ? $text : $sample;
            $segments += SegmentCalculator::analyse($text)['segments'];
            $will++;
        }

        foreach ($input['numbers'] as $raw) {
            $phone = PhoneNormalizer::e164($raw);
            if ($phone === null) {
                $skipped['invalid_address']++;
            } elseif (isset($seen[$phone])) {
                $skipped['duplicate']++;
            } else {
                $seen[$phone] = true;
                $text = $this->preview($input, null);
                $sample = $sample === '' ? $text : $sample;
                $segments += SegmentCalculator::analyse($text)['segments'];
                $will++;
            }
        }

        return ['people' => $people->count(), 'numbers' => count($input['numbers']), 'will_send' => $will, 'skipped' => $skipped, 'segments' => $segments, 'sample' => $sample];
    }

    /**
     * `resend_of`: the send this one repeats for people who never got it (they then count as reached
     * for that send in the "Not received" check).
     *
     * @param  array{audience: string, person_ids: list<string>, numbers: list<string>, category: string, body: string|null, template_key: string|null, scheduled_for: CarbonImmutable|null, resend_of?: string|null}  $input
     * @return array{batch_id: string, queued: int}
     */
    public function send(array $input): array
    {
        $batch = (string) Str::ulid();
        $count = 0;
        $seen = [];
        $resendOf = $input['resend_of'] ?? null;
        $common = ['category' => $input['category'], 'source_type' => $resendOf === null ? 'manual' : self::RESEND_SOURCE, 'source_id' => $resendOf ?? $batch, 'batch_id' => $batch, 'body' => $input['body'], 'template_key' => $input['template_key'], 'scheduled_for' => $input['scheduled_for'], 'defer_dispatch' => true];

        Audience::query($input['audience'], $input['person_ids'])->chunkById(200, function ($people) use ($common, $batch, &$count, &$seen): void {
            foreach ($people as $person) {
                $phone = PhoneNormalizer::e164($person->phone_primary);
                if ($phone === null || isset($seen[$phone])) {
                    continue;
                }
                $seen[$phone] = true;
                $this->queue->handle([...$common, 'person' => $person, 'idempotency_key' => "manual:{$batch}:{$person->id}"]);
                $count++;
            }
        });

        foreach ($input['numbers'] as $raw) {
            $phone = PhoneNormalizer::e164($raw);
            if ($phone === null || isset($seen[$phone])) {
                continue;
            }
            $seen[$phone] = true;
            $this->queue->handle([...$common, 'to' => $phone, 'idempotency_key' => "manual:{$batch}:{$phone}"]);
            $count++;
        }

        resolve(OutboxKick::class)->now('sms');

        return ['batch_id' => $batch, 'queued' => $count];
    }

    /** @param array{body: string|null, template_key: string|null} $input */
    private function preview(array $input, ?Person $person): string
    {
        $body = $input['body'];
        if ($body === null && $input['template_key'] !== null) {
            $body = SmsTemplate::query()->where('key', $input['template_key'])
                ->orderByRaw('case when language = ? then 0 else 1 end', [$person?->preferred_language ?: ''])->value('body');
        }

        return TemplateRenderer::render((string) $body, MessageContext::build($person));
    }
}
