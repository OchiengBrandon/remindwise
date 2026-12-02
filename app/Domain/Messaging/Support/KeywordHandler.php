<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Support;

use App\Domain\Records\Models\Person;
use App\Domain\Records\Support\ConsentLedger;
use App\Support\Crypto\BlindIndex;
use App\Support\Facades\Settings;
use App\Support\Phone\PhoneNormalizer;
use Illuminate\Support\Facades\Log;

/**
 * Keyword handling for replies (spec 08 §7): STOP-type words withdraw the categories in
 * `messaging.opt_out.categories`; START-type words grant them again. Matching is on the first word,
 * uppercased, without punctuation.
 */
final readonly class KeywordHandler
{
    public function __construct(private ConsentLedger $consent) {}

    /** @return string|null the action taken (opt_out | opt_in) */
    public function handle(string $from, string $text): ?string
    {
        $phone = PhoneNormalizer::e164($from);
        $word = mb_strtoupper((string) preg_replace('/[^\pL\pN]/u', '', strtok(trim($text), " \n\t") ?: ''));
        if ($phone === null || $word === '') {
            return null;
        }

        $action = match (true) {
            in_array($word, Settings::get('messaging.opt_out.keywords')->list(), true) => 'opt_out',
            in_array($word, Settings::get('messaging.opt_in.keywords')->list(), true) => 'opt_in',
            default => null,
        };
        if ($action === null) {
            return null;
        }

        $people = Person::query()->where('phone_primary_hash', BlindIndex::of($phone))->get();
        foreach ($people as $person) {
            foreach (Settings::get('messaging.opt_out.categories')->list() as $category) {
                $this->consent->record($person, 'sms', $category, $action === 'opt_in', 'sms_keyword', ['keyword' => $word]);
            }
        }
        Log::info('sms keyword', ['action' => $action, 'matched_people' => $people->count()]);

        return $action;
    }
}
