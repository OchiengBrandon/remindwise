<?php

declare(strict_types=1);

namespace App\Domain\Ops\Contracts;

/**
 * Operational thresholds (`ops.*` platform settings). Bound to the Settings service by module 02;
 * the config implementation is the install-time fallback.
 */
interface OpsSettings
{
    public function heartbeatStaleMinutes(): int;

    public function queueLagWarningSeconds(): int;

    public function queueLagFailingSeconds(): int;

    public function failedJobsWindowHours(): int;

    public function failedJobsWarning(): int;

    public function failedJobsFailing(): int;

    public function failedJobsRetentionHours(): int;

    public function batchesRetentionHours(): int;

    public function diskFreeWarningPercent(): int;

    public function sharedWorkerMaxTime(): int;

    public function sharedWorkerTries(): int;

    /** Bearer token for machine access to /health; null disables token access. */
    public function healthToken(): ?string;
}
