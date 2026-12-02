<?php

declare(strict_types=1);

namespace App\Domain\Ops\Doctor;

use App\Domain\Ops\Contracts\OutboundEndpoints;
use App\Domain\Ops\Support\HealthReport;
use App\Domain\Ops\Support\HealthResult;
use App\Domain\Ops\Support\HealthStatus;
use App\Support\Runtime\RuntimeMode;
use Illuminate\Container\Attributes\Tag;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * Everything `remindwise:doctor` verifies (spec 24 §1): server requirements, runtime services,
 * outbound HTTPS to registered provider endpoints, plus every System Health check.
 */
final readonly class DoctorReport
{
    public const string ENDPOINTS_TAG = 'remindwise.outbound_endpoints';

    /** @param iterable<OutboundEndpoints> $endpoints */
    public function __construct(
        private RequirementChecks $requirements,
        private HealthReport $health,
        private Http $http,
        #[Tag(self::ENDPOINTS_TAG)] private iterable $endpoints,
    ) {}

    /**
     * @return array{status: string, rows: list<array{key: string, label: string, status: string, summary: string, fix: string|null}>}
     */
    public function run(): array
    {
        $rows = [];
        $add = static function (string $key, string $label, HealthResult $result) use (&$rows): void {
            $fix = $result->meta['fix'] ?? null;
            $rows[] = [
                'key' => $key,
                'label' => $label,
                'status' => $result->status->value,
                'summary' => $result->summary,
                'fix' => is_string($fix) ? $fix : null,
            ];
        };

        $add('php', __('PHP version'), $this->requirements->phpVersion());
        $add('extensions', __('PHP extensions'), $this->requirements->extensions());
        $add('ini', __('PHP limits'), $this->requirements->ini());
        $add('app_key', __('Application key'), $this->requirements->appKey());
        $add('timezone', __('Timezone'), $this->requirements->timezone());
        $add('writable', __('Writable directories'), $this->requirements->writable());
        $add('app_url', __('Application URL'), $this->requirements->appUrl());
        $add('database_version', __('Database version'), $this->requirements->databaseVersion());
        $add('runtime', __('Runtime services'), $this->runtimeServices());
        $add('outbound', __('Outbound HTTPS'), $this->outbound());

        foreach ($this->health->run()['checks'] as $check) {
            $fix = match ($check['key']) {
                'scheduler' => __('Add the cron line printed below (cPanel → Cron Jobs).'),
                'storage' => 'php artisan storage:link',
                'failed_jobs' => __('Review them in Platform → System health.'),
                default => null,
            };
            $add($check['key'], $check['label'], new HealthResult(HealthStatus::from($check['status']), $check['summary'], $check['status'] === 'ok' ? [] : ['fix' => $fix]));
        }

        return [
            'status' => HealthStatus::worst(array_map(static fn (array $r): HealthStatus => HealthStatus::from($r['status']), $rows))->value,
            'rows' => $rows,
        ];
    }

    private function runtimeServices(): HealthResult
    {
        $mode = RuntimeMode::current();

        if ($mode === RuntimeMode::Vps) {
            try {
                Redis::connection()->ping();
            } catch (Throwable $e) {
                return HealthResult::failing(__('Redis is unreachable.'), ['error' => $e->getMessage(), 'fix' => __('Start Redis or check REDIS_* in .env.')]);
            }

            return HealthResult::ok(__('vps mode: Redis reachable.'));
        }

        $drivers = ['queue' => config()->string('queue.default'), 'cache' => config()->string('cache.default'), 'session' => config()->string('session.driver')];
        $wrong = array_keys(array_filter($drivers, static fn (string $driver): bool => $driver !== 'database'));

        return $wrong === []
            ? HealthResult::ok(__('shared mode: database queue, cache and sessions.'))
            : HealthResult::warning(__('shared mode expects the database driver for: :list', ['list' => implode(', ', $wrong)]), [
                'fix' => __('Set QUEUE_CONNECTION, CACHE_STORE and SESSION_DRIVER to database in .env.'),
            ]);
    }

    private function outbound(): HealthResult
    {
        $targets = [];
        foreach ($this->endpoints as $provider) {
            $targets += $provider->endpoints();
        }

        if ($targets === []) {
            return HealthResult::ok(__('No provider endpoints are configured yet.'));
        }

        $failed = [];
        foreach ($targets as $label => $url) {
            try {
                $this->http->timeout(10)->connectTimeout(5)->head($url);
            } catch (Throwable) {
                $failed[] = $label;
            }
        }

        return $failed === []
            ? HealthResult::ok(__(':count provider endpoints reachable.', ['count' => count($targets)]))
            : HealthResult::failing(__('Cannot reach: :list', ['list' => implode(', ', $failed)]), [
                'fix' => __('Ask the host to allow outbound HTTPS (port 443) to these services.'),
            ]);
    }
}
