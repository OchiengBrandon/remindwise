<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Data;

use Carbon\CarbonImmutable;

/** A calendar event as read back from Google or Microsoft, reduced to what the sync needs. */
final readonly class RemoteEvent
{
    public function __construct(
        public string $id,
        public ?string $appointmentId,
        public bool $cancelled,
        public ?CarbonImmutable $startsAt,
        public ?CarbonImmutable $endsAt,
        public ?string $version,
    ) {}
}
