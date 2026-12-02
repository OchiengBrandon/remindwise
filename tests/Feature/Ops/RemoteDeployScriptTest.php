<?php

declare(strict_types=1);

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/*
| Runs deploy/cpanel/remote-deploy.sh for real against a temporary layout, with a fake `php` that
| records every artisan call (spec 24 §4 and §9 rollback).
*/

beforeEach(function (): void {
    $this->dir = sys_get_temp_dir().'/rw-script-'.uniqid();
    File::ensureDirectoryExists($this->dir.'/root/shared');
    File::ensureDirectoryExists($this->dir.'/src/bootstrap');
    File::ensureDirectoryExists($this->dir.'/bin');
    File::put($this->dir.'/root/shared/.env', "APP_URL=\n");
    File::put($this->dir.'/src/artisan', '<?php');
    File::put($this->dir.'/bin/php', "#!/usr/bin/env bash\necho \"\$(basename \"\$PWD\") \$*\" >> \"\$FAKE_LOG\"\nif [[ \"\$2\" == migrate:status && -n \"\${FAKE_PENDING:-}\" ]]; then exit 3; fi\nexit 0\n");
    chmod($this->dir.'/bin/php', 0755);
    Process::path($this->dir)->run(['bash', '-c', 'tar -czf r.tgz -C src . && sha256sum r.tgz > r.tgz.sha256'])->throw();
});

afterEach(fn () => File::deleteDirectory($this->dir));

function runDeploy(string $dir, array $args, array $env = []): ProcessResult
{
    return Process::path($dir)->env([
        'FAKE_LOG' => $dir.'/log', 'PHP_BIN' => $dir.'/bin/php', 'REMINDWISE_ROOT' => $dir.'/root', ...$env,
    ])->run(['bash', base_path('deploy/cpanel/remote-deploy.sh'), ...$args]);
}

function currentRelease(string $dir): string
{
    return basename((string) readlink($dir.'/root/current'));
}

it('deploys, migrates without downtime when nothing is pending, and links shared files', function (): void {
    $result = runDeploy($this->dir, [$this->dir.'/r.tgz'], ['RELEASE_ID' => '001']);

    expect($result->successful())->toBeTrue($result->errorOutput())
        ->and(currentRelease($this->dir))->toBe('001')
        ->and(readlink($this->dir.'/root/releases/001/.env'))->toBe($this->dir.'/root/shared/.env')
        ->and(is_dir($this->dir.'/root/shared/storage/framework/views'))->toBeTrue();

    $log = File::get($this->dir.'/log');
    expect($log)->toContain("001 artisan migrate --force\n")
        ->not->toContain('--isolated')
        ->toContain('001 artisan remindwise:seed --mode=core --only-missing')
        ->toContain('current artisan queue:restart')
        ->not->toContain('artisan down');
});

it('uses maintenance mode only while migrations are pending', function (): void {
    runDeploy($this->dir, [$this->dir.'/r.tgz'], ['RELEASE_ID' => '001']);
    File::delete($this->dir.'/log');

    runDeploy($this->dir, [$this->dir.'/r.tgz'], ['RELEASE_ID' => '002', 'FAKE_PENDING' => '1']);

    expect(File::get($this->dir.'/log'))->toContain('current artisan down')->toContain('current artisan up')
        ->toContain('002 artisan migrate --force --isolated')
        ->and(currentRelease($this->dir))->toBe('002');
});

it('rolls back to the previous release and keeps the last five', function (): void {
    foreach (['001', '002', '003', '004', '005', '006'] as $id) {
        runDeploy($this->dir, [$this->dir.'/r.tgz'], ['RELEASE_ID' => $id]);
    }

    expect(File::directories($this->dir.'/root/releases'))->toHaveCount(5)
        ->and(is_dir($this->dir.'/root/releases/001'))->toBeFalse();

    $started = microtime(true);
    expect(runDeploy($this->dir, ['--rollback'])->successful())->toBeTrue()
        ->and(currentRelease($this->dir))->toBe('005')
        ->and(microtime(true) - $started)->toBeLessThan(30);
});

it('refuses an archive whose checksum does not match', function (): void {
    File::put($this->dir.'/r.tgz.sha256', str_repeat('0', 64)."  r.tgz\n");

    $result = runDeploy($this->dir, [$this->dir.'/r.tgz']);
    expect($result->failed())->toBeTrue()->and($result->errorOutput())->toContain('checksum mismatch')
        ->and(is_dir($this->dir.'/root/releases'))->toBeFalse();
});

it('activates an extracted directory for cPanel Git deploys', function (): void {
    $result = runDeploy($this->dir, ['--dir', $this->dir.'/src'], ['RELEASE_ID' => 'git-1']);

    expect($result->successful())->toBeTrue()->and(currentRelease($this->dir))->toBe('git-1');
});

it('needs the shared .env', function (): void {
    File::delete($this->dir.'/root/shared/.env');

    expect(runDeploy($this->dir, [$this->dir.'/r.tgz'])->errorOutput())->toContain('shared/.env is missing');
});
