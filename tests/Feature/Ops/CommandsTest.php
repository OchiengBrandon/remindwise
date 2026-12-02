<?php

declare(strict_types=1);

use App\Domain\Ops\Contracts\OutboundEndpoints;
use App\Domain\Ops\Doctor\DoctorReport;
use App\Domain\Ops\Doctor\RequirementChecks;
use App\Domain\Ops\Support\CronLine;
use App\Domain\Platform\Enums\PlatformRole;
use App\Domain\Platform\Models\PlatformUser;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;

describe('remindwise:doctor', function (): void {
    it('fails when the scheduler has never run and prints the cron line', function (): void {
        $this->artisan('remindwise:doctor')
            ->expectsOutputToContain('The scheduler has never run')
            ->expectsOutputToContain('artisan schedule:run')
            ->assertFailed();
    });

    it('passes once the scheduler is alive', function (): void {
        config(['remindwise.requirements.memory_limit_mb' => 1, 'remindwise.requirements.upload_max_filesize_mb' => 1]);
        $this->artisan('remindwise:heartbeat');
        $this->artisan('remindwise:doctor')->assertSuccessful();
    });

    it('emits JSON with fixes', function (): void {
        $this->artisan('remindwise:doctor --json')->assertFailed();
        $report = resolve(DoctorReport::class)->run();
        $scheduler = collect($report['rows'])->firstWhere('key', 'scheduler');

        expect($report['status'])->toBe('failing')
            ->and($scheduler['fix'])->toContain('cron')
            ->and(collect($report['rows'])->pluck('key')->all())->toContain('php', 'extensions', 'ini', 'app_key', 'timezone', 'writable', 'app_url', 'database_version', 'runtime', 'outbound', 'database', 'queues');
    });

    it('checks registered provider endpoints over HTTPS', function (): void {
        app()->tag([FakeEndpoints::class], DoctorReport::ENDPOINTS_TAG);
        Http::fake([
            'ok.example.test/*' => Http::response('', 405),
            'down.example.test/*' => fn (): never => throw new ConnectionException('timeout'),
        ]);

        $outbound = collect(resolve(DoctorReport::class)->run()['rows'])->firstWhere('key', 'outbound');
        expect($outbound['status'])->toBe('failing')
            ->and($outbound['summary'])->toContain('Down API')
            ->and($outbound['summary'])->not->toContain('Up API');
    });
});

final class FakeEndpoints implements OutboundEndpoints
{
    public function endpoints(): array
    {
        return ['Up API' => 'https://ok.example.test/ping', 'Down API' => 'https://down.example.test/ping'];
    }
}

describe('requirement checks', function (): void {
    it('compares PHP versions and extensions', function (): void {
        $checks = resolve(RequirementChecks::class);
        expect($checks->phpVersion('8.2.10')->status->value)->toBe('failing')
            ->and($checks->phpVersion('8.4.1')->status->value)->toBe('ok');

        $all = ['bcmath', 'ctype', 'curl', 'dom', 'fileinfo', 'imagick', 'intl', 'json', 'mbstring', 'openssl', 'pdo_mysql', 'sodium', 'tokenizer', 'xml', 'zip', 'exif'];
        expect($checks->extensions($all)->status->value)->toBe('ok');

        $missing = $checks->extensions(array_values(array_diff($all, ['intl', 'imagick'])));
        expect($missing->status->value)->toBe('failing')->and($missing->meta['missing'])->toBe(['gd | imagick', 'intl']);
    });

    it('reads php.ini limits', function (): void {
        $checks = resolve(RequirementChecks::class);
        expect($checks->ini(['memory_limit' => '-1', 'upload_max_filesize' => '64M', 'max_execution_time' => '0'])->status->value)->toBe('ok')
            ->and($checks->ini(['memory_limit' => '128M', 'upload_max_filesize' => '2M', 'max_execution_time' => '30'])->summary)
            ->toContain('memory_limit')->toContain('upload_max_filesize')->toContain('max_execution_time')
            ->and(RequirementChecks::bytes('1G'))->toBe(1024 ** 3)
            ->and(RequirementChecks::bytes('512K'))->toBe(512 * 1024);
    });

    it('flags missing key, non-UTC time and plain HTTP in production', function (): void {
        $checks = resolve(RequirementChecks::class);
        config(['app.key' => '', 'app.timezone' => 'Africa/Nairobi', 'app.url' => 'http://app.example.com']);
        app()->detectEnvironment(fn (): string => 'production');

        expect($checks->appKey()->status->value)->toBe('failing')
            ->and($checks->timezone()->status->value)->toBe('failing')
            ->and($checks->appUrl()->status->value)->toBe('failing')
            ->and($checks->databaseVersion()->status->value)->toBe('ok');
    });
});

it('builds the cron line through the symlinked release path', function (): void {
    $link = sys_get_temp_dir().'/rw-current-'.uniqid();
    symlink(base_path(), $link);

    expect(CronLine::make($link, '/opt/php'))->toBe("* * * * * cd {$link} && /opt/php artisan schedule:run >> /dev/null 2>&1")
        ->and(CronLine::appPath('/somewhere/else'))->toBe(base_path());

    File::delete($link);
});

describe('remindwise:seed', function (): void {
    it('seeds core and keeps stale rows with --only-missing', function (): void {
        Permission::query()->create(['name' => 'legacy.permission', 'guard_name' => 'web']);

        $this->artisan('remindwise:seed --mode=core --only-missing')->assertSuccessful();
        expect(Permission::query()->where('name', 'legacy.permission')->exists())->toBeTrue()
            ->and(Permission::query()->count())->toBeGreaterThan(1);

        $this->artisan('remindwise:seed --mode=core')->assertSuccessful();
        expect(Permission::query()->where('name', 'legacy.permission')->exists())->toBeFalse();
    });

    it('rejects unknown modes', function (): void {
        $this->artisan('remindwise:seed --mode=nope')->expectsOutputToContain('Available: core')->assertExitCode(2);
    });
});

describe('remindwise:install', function (): void {
    it('creates the first platform owner and prints the cron line', function (): void {
        $this->artisan('remindwise:install', ['--owner-name' => 'Root', '--owner-email' => 'Root@Example.com', '--owner-password' => 'Sup3rSecret!pass', '--no-interaction' => true])
            ->expectsOutputToContain('schedule:run')
            ->assertSuccessful();

        $owner = PlatformUser::query()->sole();
        expect($owner->email)->toBe('root@example.com')->and($owner->role)->toBe(PlatformRole::Owner)
            ->and(Permission::query()->count())->toBeGreaterThan(0);

        $this->artisan('remindwise:install', ['--no-interaction' => true])->expectsOutputToContain('already exists')->assertSuccessful();
        expect(PlatformUser::query()->count())->toBe(1);
    });

    it('refuses weak or missing owner details', function (): void {
        $this->artisan('remindwise:install', ['--no-interaction' => true])->assertFailed();
        $this->artisan('remindwise:install', ['--owner-name' => 'Root', '--owner-email' => 'not-an-email', '--owner-password' => 'short', '--no-interaction' => true])
            ->expectsOutputToContain('email')
            ->assertFailed();
        expect(PlatformUser::query()->count())->toBe(0);
    });

    it('asks for owner details interactively', function (): void {
        $this->artisan('remindwise:install')
            ->expectsQuestion('Platform owner name', 'Root')
            ->expectsQuestion('Platform owner email', 'root@example.com')
            ->expectsQuestion('Platform owner password', 'Sup3rSecret!pass')
            ->assertSuccessful();
        expect(PlatformUser::query()->where('email', 'root@example.com')->exists())->toBeTrue();
    });
});
