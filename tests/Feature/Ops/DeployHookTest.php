<?php

declare(strict_types=1);

use App\Domain\Audit\Models\Activity;
use App\Domain\Ops\Actions\ActivateRelease;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    $this->root = sys_get_temp_dir().'/rw-deploy-'.uniqid();
    File::ensureDirectoryExists($this->root.'/releases/20261202-abc/deploy/cpanel');
    File::put($this->root.'/releases/20261202-abc/artisan', '<?php');
    File::put($this->root.'/releases/20261202-abc/deploy/cpanel/remote-deploy.sh', '#!/bin/bash');
    config([
        'remindwise.deploy_hook_token' => 'hook-secret',
        'remindwise.ops.deploy_root' => $this->root,
        'remindwise.ops.php_cli_binary' => '/opt/php/bin/php',
        'cache.default' => 'array',
    ]);
});

afterEach(fn () => File::deleteDirectory($this->root));

function hook(string $token = 'hook-secret', array $body = ['release' => '20261202-abc']): TestResponse
{
    return test()->postJson('/_ops/deploy', $body, ['Authorization' => 'Bearer '.$token]);
}

it('is disabled without a deploy token', function (): void {
    config(['remindwise.deploy_hook_token' => null]);
    hook()->assertNotFound();
    $this->postJson('/_ops/opcache-reset')->assertNotFound();
});

it('rejects wrong tokens and addresses outside the allowlist', function (): void {
    hook('nope')->assertUnauthorized();

    config(['remindwise.ops.deploy_hook_ips' => ['203.0.113.0/24']]);
    hook()->assertForbidden();

    Process::fake();
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);
    hook()->assertOk();
});

it('validates the release id and requires a complete release', function (): void {
    hook(body: ['release' => '../etc'])->assertJsonValidationErrors('release');
    hook(body: ['release' => 'missing-one'])->assertStatus(422)->assertJsonPath('ok', false);
});

it('activates the release with its own deploy script', function (): void {
    Process::fake(['*' => Process::result(output: "[00:00:01] current -> x\n[00:00:02] done")]);

    hook()->assertOk()->assertJson(['ok' => true, 'release' => '20261202-abc', 'output' => ['[00:00:01] current -> x', '[00:00:02] done']]);

    Process::assertRan(fn (PendingProcess $process): bool => $process->command === ['bash', $this->root.'/releases/20261202-abc/deploy/cpanel/remote-deploy.sh', '--dir', $this->root.'/releases/20261202-abc']
        && $process->environment === ['REMINDWISE_ROOT' => $this->root, 'PHP_BIN' => '/opt/php/bin/php', 'RELEASE_ID' => '20261202-abc']);
    expect(Activity::query()->where('event', 'release_activated')->exists())->toBeTrue();
});

it('reports a failed activation', function (): void {
    Process::fake(['*' => Process::result(errorOutput: 'ERROR: migrate failed', exitCode: 1)]);

    hook()->assertStatus(500)->assertJson(['ok' => false, 'output' => ['ERROR: migrate failed']]);
    expect(Activity::query()->where('event', 'release_failed')->exists())->toBeTrue();
});

it('refuses to run two deploys at once', function (): void {
    Process::fake();
    $lock = Cache::lock(ActivateRelease::LOCK, 60);
    $lock->get();

    hook()->assertStatus(422)->assertJsonPath('output.0', 'Another deploy is running.');
    $lock->release();
    Process::assertNothingRan();
});

it('rolls back from the current release', function (): void {
    $this->postJson('/_ops/rollback', [], ['Authorization' => 'Bearer hook-secret'])->assertStatus(422);

    symlink($this->root.'/releases/20261202-abc', $this->root.'/current');
    Process::fake(['*' => Process::result(output: 'rolled back to 20261201-old')]);

    $this->postJson('/_ops/rollback', [], ['Authorization' => 'Bearer hook-secret'])->assertOk()->assertJsonPath('ok', true);
    Process::assertRan(fn (PendingProcess $p): bool => $p->command === ['bash', $this->root.'/releases/20261202-abc/deploy/cpanel/remote-deploy.sh', '--rollback']);
    expect(Activity::query()->where('event', 'release_rolled_back')->exists())->toBeTrue();
});

it('resets OPcache through the web process', function (): void {
    $this->postJson('/_ops/opcache-reset', [], ['Authorization' => 'Bearer hook-secret'])->assertOk()->assertJsonStructure(['reset']);
});

it('serves public files when the storage symlink is missing', function (): void {
    Storage::fake('public');
    Storage::disk('public')->putFileAs('logos', UploadedFile::fake()->image('brand.png'), 'brand.png');

    $this->get('/storage/logos/brand.png')
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('Cache-Control', 'max-age=86400, public');
    $this->get('/storage/logos/none.png')->assertNotFound();
    $this->get('/storage/../.env')->assertNotFound();
});
