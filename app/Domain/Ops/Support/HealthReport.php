<?php

declare(strict_types=1);

namespace App\Domain\Ops\Support;

use App\Domain\Ops\Contracts\HealthCheck;
use App\Support\Clock\Clock;
use Illuminate\Container\Attributes\Tag;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs every registered health check with per-check exception isolation and timing.
 */
final readonly class HealthReport
{
    public const string TAG = 'remindwise.health_checks';

    /** @param iterable<HealthCheck> $checks */
    public function __construct(
        #[Tag(self::TAG)] private iterable $checks,
        private Clock $clock,
    ) {}

    /**
     * @return array{status: string, checked_at: string, checks: list<array{key: string, label: string, status: string, summary: string, meta: array<string, mixed>, duration_ms: float}>}
     */
    public function run(): array
    {
        $rows = [];
        foreach ($this->checks as $check) {
            $started = hrtime(true);
            try {
                $result = $check->run();
            } catch (Throwable $e) {
                Log::error('health check crashed', ['check' => $check->key(), 'exception' => $e->getMessage()]);
                $result = HealthResult::failing(__('The check could not run.'), ['error' => $e->getMessage()]);
            }

            $rows[] = [
                'key' => $check->key(),
                'label' => $check->label(),
                'status' => $result->status->value,
                'summary' => $result->summary,
                'meta' => $result->meta,
                'duration_ms' => round((hrtime(true) - $started) / 1e6, 1),
            ];
        }

        return [
            'status' => HealthStatus::worst(array_map(static fn (array $r): HealthStatus => HealthStatus::from($r['status']), $rows))->value,
            'checked_at' => $this->clock->now()->toIso8601String(),
            'checks' => $rows,
        ];
    }
}
