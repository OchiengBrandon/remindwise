<?php

declare(strict_types=1);

namespace App\Domain\Ops\Contracts;

/**
 * Hosts the platform must reach over HTTPS (SMS aggregators, payment and integration APIs).
 * Modules tag implementations with DoctorReport::ENDPOINTS_TAG; hosts come from their catalogue
 * rows (provider definitions, integration configs), never from code.
 */
interface OutboundEndpoints
{
    /** @return array<string, string> label => https URL */
    public function endpoints(): array;
}
