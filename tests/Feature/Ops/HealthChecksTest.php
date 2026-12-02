<?php

declare(strict_types=1);

use App\Domain\Ops\Checks\FailedJobsCheck;
use App\Domain\Ops\Checks\QueueCheck;
use App\Domain\Ops\Checks\SchedulerCheck;
use App\Domain\Ops\Contracts\HealthCheck;
use App\Domain\Ops\Models\SystemHeartbeat;
use App\Domain\Ops\Support\FailedJobs;
use App\Domain\Ops\Support\HealthReport;
use App\Domain\Ops\Support\HealthResult;
use App\Domain\Tenancy\Jobs\TenantQueuedJob;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class OpsProbeJob extends TenantQueuedJob {}

function insertFailedJob(string $queue = 'default', ?string $failedAt = null, array $payload = []): string
{
    $uuid = (string) Str::uuid();
    DB::table('failed_jobs')->insert([
        'uuid' => $uuid,
        'connection' => 'database',
        'queue' => $queue,
        'payload' => json_encode(['uuid' => $uuid, 'displayName' => 'App\\Jobs\\SendThing', 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'data' => ['commandName' => 'App\\Jobs\\SendThing', 'command' => 'x'], ...$payload]),
        'exception' => "RuntimeException: provider timed out\n#0 trace",
        'failed_at' => $failedAt ?? now()->toDateTimeString(),
    ]);

    return $uuid;
}

it('records the scheduler heartbeat', function (): void {
    $this->travelTo('2026-12-02 08:00:00');
    $this->artisan('remindwise:heartbeat')->assertSuccessful();

    $beat = SystemHeartbeat::query()->findOrFail(SystemHeartbeat::SCHEDULER);
    expect($beat->beat_at->toDateTimeString())->toBe('2026-12-02 08:00:00')
        ->and($beat->meta)->toHaveKeys(['host', 'runtime_mode', 'php']);
});

it('grades the scheduler by heartbeat age', function (): void {
    $check = resolve(SchedulerCheck::class);
    expect($check->run()->status->value)->toBe('failing');

    $this->travelTo('2026-12-02 08:00:00');
    $this->artisan('remindwise:heartbeat');
    $this->travelTo('2026-12-02 08:02:00');
    expect($check->run()->status->value)->toBe('ok');

    config(['remindwise.ops.heartbeat_stale_minutes' => 3]);
    $this->travelTo('2026-12-02 08:05:00');
    expect($check->run())->status->value->toBe('failing')
        ->and($check->run()->meta['age_seconds'])->toBe(300);
});

it('grades queues by the oldest pending job', function (): void {
    config(['queue.default' => 'database', 'remindwise.ops.queue_lag_warning_seconds' => 120, 'remindwise.ops.queue_lag_failing_seconds' => 600]);
    $check = resolve(QueueCheck::class);

    expect($check->run()->status->value)->toBe('ok');

    $this->travelTo('2026-12-02 08:00:00');
    Bus::dispatch((new OpsProbeJob)->onQueue('sms'));

    $this->travelTo('2026-12-02 08:03:00');
    $result = $check->run();
    $sms = collect($result->meta['queues'])->firstWhere('queue', 'sms');
    expect($result->status->value)->toBe('warning')
        ->and($sms)->toMatchArray(['size' => 1, 'lag_seconds' => 180, 'status' => 'warning']);

    $this->travelTo('2026-12-02 08:11:00');
    expect($check->run()->status->value)->toBe('failing');
});

it('grades failed jobs inside the window', function (): void {
    config(['remindwise.ops.failed_jobs_warning' => 1, 'remindwise.ops.failed_jobs_failing' => 3, 'remindwise.ops.failed_jobs_window_hours' => 24]);
    $check = resolve(FailedJobsCheck::class);
    insertFailedJob(failedAt: now()->subDays(3)->toDateTimeString());
    expect($check->run()->status->value)->toBe('ok');

    insertFailedJob();
    expect($check->run()->status->value)->toBe('warning');

    insertFailedJob();
    insertFailedJob();
    expect($check->run())->status->value->toBe('failing')
        ->and($check->run()->meta)->toMatchArray(['recent' => 3, 'total' => 4]);
});

it('reads the tenant of a failed job from its context', function (): void {
    config(['queue.default' => 'database']);
    $tenant = Tenant::factory()->create();
    resolve(CurrentTenant::class)->runAs($tenant, fn (): mixed => Bus::dispatch(new OpsProbeJob));
    $payload = json_decode((string) DB::table('jobs')->value('payload'), true);
    insertFailedJob(payload: ['illuminate:log:context' => $payload['illuminate:log:context']]);

    $row = resolve(FailedJobs::class)->paginate(null, null, 10)->items()[0];
    expect($row['tenant_id'])->toBe($tenant->id)
        ->and($row['job'])->toBe('App\\Jobs\\SendThing')
        ->and($row['exception'])->toBe('RuntimeException: provider timed out');
});

it('isolates a crashing check and reports the worst status', function (): void {
    $this->artisan('remindwise:heartbeat');
    app()->tag([CrashingCheck::class], HealthReport::TAG);

    $report = resolve(HealthReport::class)->run();
    $crash = collect($report['checks'])->firstWhere('key', 'crash');

    expect($report['status'])->toBe('failing')
        ->and($crash['status'])->toBe('failing')
        ->and($crash['meta']['error'])->toBe('boom')
        ->and(collect($report['checks'])->firstWhere('key', 'database')['status'])->toBe('ok');
});

final class CrashingCheck implements HealthCheck
{
    public function key(): string
    {
        return 'crash';
    }

    public function label(): string
    {
        return 'Crash';
    }

    public function run(): HealthResult
    {
        throw new RuntimeException('boom');
    }
}
