<?php

declare(strict_types=1);

use App\Domain\Audit\Models\Activity;
use App\Domain\Platform\Enums\PlatformRole;
use App\Domain\Platform\Models\PlatformUser;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function failedJobRow(string $queue = 'default'): string
{
    $uuid = (string) Str::uuid();
    DB::table('failed_jobs')->insert([
        'uuid' => $uuid, 'connection' => 'database', 'queue' => $queue,
        'payload' => json_encode(['uuid' => $uuid, 'displayName' => 'App\\Jobs\\Probe', 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'maxTries' => null, 'data' => ['commandName' => 'App\\Jobs\\Probe', 'command' => 'O:8:"stdClass":0:{}']]),
        'exception' => 'Exception: failed', 'failed_at' => now()->toDateTimeString(),
    ]);

    return $uuid;
}

function operator(PlatformRole $role): PlatformUser
{
    return PlatformUser::factory()->role($role)->create();
}

describe('/health', function (): void {
    it('rejects anonymous and tenant users', function (): void {
        $this->getJson('/health')->assertUnauthorized();
        $this->actingAs(User::factory()->create(), 'web')->getJson('/health')->assertUnauthorized();
    });

    it('accepts the bearer token and reports 503 while a check fails', function (): void {
        config(['remindwise.ops.health_token' => 'secret-token-123']);
        $this->getJson('/health', ['Authorization' => 'Bearer wrong'])->assertUnauthorized();

        $this->getJson('/health', ['Authorization' => 'Bearer secret-token-123'])
            ->assertStatus(503)
            ->assertJsonPath('status', 'failing')
            ->assertJsonPath('checks.2.key', 'scheduler');

        $this->artisan('remindwise:heartbeat');
        $response = $this->getJson('/health', ['Authorization' => 'Bearer secret-token-123'])->assertOk();
        expect($response->json('checks.*.key'))->toBe(['database', 'cache', 'scheduler', 'queues', 'failed_jobs', 'storage']);
    });

    it('falls back to the deploy hook token', function (): void {
        config(['remindwise.ops.health_token' => null, 'remindwise.deploy_hook_token' => 'deploy-xyz']);
        $this->artisan('remindwise:heartbeat');
        $this->getJson('/health', ['Authorization' => 'Bearer deploy-xyz'])->assertOk();
    });

    it('serves signed-in operators', function (): void {
        $this->artisan('remindwise:heartbeat');
        $this->actingAs(operator(PlatformRole::Readonly), 'platform')->getJson('/health')->assertOk()->assertJsonPath('checks.0.status', 'ok');
    });
})->beforeEach(function (): void {
    // A fresh checkout has no public/storage link; that is a warning, never a failure.
    config(['remindwise.ops.disk_free_warning_percent' => 0]);
});

describe('System Health screen', function (): void {
    it('renders the report and failed jobs for any health viewer', function (): void {
        failedJobRow('sms');
        $this->actingAs(operator(PlatformRole::Readonly), 'platform')
            ->get('/platform/system')
            ->assertInertia(fn ($page) => $page->component('platform/system/index')
                ->has('report.checks', 6)
                ->where('failed_jobs.total', 1)
                ->where('failed_jobs.data.0.queue', 'sms')
                ->where('can_manage', false));
    });

    it('filters failed jobs by queue and search', function (): void {
        failedJobRow('sms');
        failedJobRow('email');
        $op = operator(PlatformRole::Owner);

        $this->actingAs($op, 'platform')->get('/platform/system?queue=email')
            ->assertInertia(fn ($page) => $page->where('failed_jobs.total', 1)->where('filters.queue', 'email'));
        $this->actingAs($op, 'platform')->get('/platform/system?search=nomatch')
            ->assertInertia(fn ($page) => $page->where('failed_jobs.total', 0));
        $this->actingAs($op, 'platform')->get('/platform/system?queue=bogus')->assertSessionHasErrors('queue');
    });

    it('blocks tenant users and operators without health access', function (): void {
        $this->actingAs(User::factory()->create(), 'web')->get('/platform/system')->assertRedirect('/platform/login');
        $this->actingAs(operator(PlatformRole::Readonly), 'platform')->post('/platform/system/failed-jobs/retry-all')->assertForbidden();
        $this->actingAs(operator(PlatformRole::Billing), 'platform')->delete('/platform/system/failed-jobs')->assertForbidden();
    });

    it('retries one failed job and audits it', function (): void {
        $uuid = failedJobRow();
        $this->actingAs($op = operator(PlatformRole::Support), 'platform')
            ->post("/platform/system/failed-jobs/{$uuid}/retry")
            ->assertRedirect();

        expect(DB::table('failed_jobs')->count())->toBe(0)
            ->and(DB::table('jobs')->count())->toBe(1)
            ->and(Activity::query()->where('event', 'failed_job_retried')->value('causer_id'))->toBe($op->id);
    });

    it('deletes, retries all and flushes', function (): void {
        $a = failedJobRow();
        failedJobRow();
        failedJobRow();
        $op = operator(PlatformRole::Owner);

        $this->actingAs($op, 'platform')->delete("/platform/system/failed-jobs/{$a}")->assertRedirect();
        expect(DB::table('failed_jobs')->count())->toBe(2);

        $this->actingAs($op, 'platform')->post('/platform/system/failed-jobs/retry-all')->assertRedirect();
        expect(DB::table('failed_jobs')->count())->toBe(0)->and(DB::table('jobs')->count())->toBe(2);

        failedJobRow();
        $this->actingAs($op, 'platform')->delete('/platform/system/failed-jobs')->assertRedirect();
        expect(DB::table('failed_jobs')->count())->toBe(0)
            ->and(Activity::query()->whereIn('event', ['failed_job_deleted', 'failed_jobs_retried', 'failed_jobs_flushed'])->count())->toBe(3);
    });

    it('404s for unknown failed jobs', function (): void {
        $this->actingAs(operator(PlatformRole::Owner), 'platform')
            ->post('/platform/system/failed-jobs/'.Str::uuid().'/retry')->assertNotFound();
    });
})->beforeEach(fn () => config(['queue.default' => 'database']));

it('schedules the heartbeat and the shared-mode worker', function (): void {
    $commands = collect(resolve(Schedule::class)->events())->map(fn (Event $e): string => (string) $e->command);

    expect($commands->contains(fn (string $c): bool => str_contains($c, 'remindwise:heartbeat')))->toBeTrue()
        ->and($commands->contains(fn (string $c): bool => str_contains($c, 'queue:work') && str_contains($c, 'critical,workflows,sms,email,default,integrations,imports,reports')))->toBeTrue()
        ->and(collect(resolve(Schedule::class)->events())->every(fn (Event $e): bool => $e->withoutOverlapping))->toBeTrue();
});
