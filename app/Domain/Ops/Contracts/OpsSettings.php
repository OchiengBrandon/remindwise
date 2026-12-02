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

    /** @return list<string> IPs/CIDRs allowed to call the deploy hook; empty allows any. */
    public function deployHookIps(): array;

    /** CLI PHP binary used to run artisan in a new release. */
    public function phpCliBinary(): string;

    /** Directory holding releases/, shared/ and current, or null when not deployed that way. */
    public function deployRoot(): ?string;

    public function deployTimeoutSeconds(): int;

    public function storageCacheSeconds(): int;

    /** Bearer token for machine access to /health; null disables token access. */
    public function healthToken(): ?string;
}
