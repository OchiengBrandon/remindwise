<?php

declare(strict_types=1);

namespace App\Domain\Records\Support;

use App\Domain\Records\Models\Consent;
use App\Domain\Records\Models\Person;
use App\Support\Clock\Clock;
use App\Support\Facades\Settings;
use Illuminate\Support\Facades\Auth;

/**
 * Consent per person, channel and category (spec 04 §1): the latest row wins, history is kept.
 * Without any row the category default from `privacy.consent.defaults` applies.
 */
final readonly class ConsentLedger
{
    public function __construct(private Clock $clock) {}

    /** @param array<string, mixed> $evidence */
    public function record(Person $person, string $channel, string $category, bool $granted, string $source, array $evidence = []): Consent
    {
        $user = Auth::guard('web')->user();

        return Consent::query()->create([
            'person_id' => $person->id,
            'channel' => $channel,
            'category' => $category,
            'status' => $granted ? 'granted' : 'withdrawn',
            'source' => $source,
            'evidence' => $evidence === [] ? null : $evidence,
            'recorded_by' => $user?->getAuthIdentifier(),
            'recorded_at' => $this->clock->now(),
        ]);
    }

    public function allows(Person $person, string $channel, string $category): bool
    {
        $latest = Consent::query()->where('person_id', $person->id)->where('channel', $channel)->where('category', $category)
            ->latest('recorded_at')->orderByDesc('id')->value('status');

        if (is_string($latest)) {
            return $latest === 'granted';
        }

        $defaults = Settings::get('privacy.consent.defaults')->array();

        return (bool) ($defaults[$category] ?? false);
    }

    /** @return array<string, bool> category => allowed, for the categories in settings */
    public function summary(Person $person, string $channel): array
    {
        $out = [];
        foreach (array_keys(Settings::get('privacy.consent.defaults')->array()) as $category) {
            $out[(string) $category] = $this->allows($person, $channel, (string) $category);
        }

        return $out;
    }
}
