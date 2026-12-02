<?php

declare(strict_types=1);

namespace App\Domain\Ops\Actions;

use App\Domain\Audit\Support\Audit;
use App\Domain\Ops\Contracts\OpsSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Finishes an FTP-uploaded release (spec 24 §5): runs the release's own remote-deploy.sh (migrate,
 * permissions, core seed, optimize, atomic `current` switch, queue restart) under a lock, so the
 * hook and SSH deploys share one code path.
 */
final readonly class ActivateRelease
{
    public const string LOCK = 'remindwise:deploy';

    public function __construct(private OpsSettings $settings) {}

    /** @return array{ok: bool, release: string, output: list<string>} */
    public function handle(string $release): array
    {
        $root = $this->settings->deployRoot();
        if ($root === null) {
            throw new RuntimeException('This installation is not in a releases/<id> layout; set ops.deploy_root.');
        }

        $path = $root.'/releases/'.$release;
        $script = $path.'/deploy/cpanel/remote-deploy.sh';
        if (! is_file($path.'/artisan') || ! is_file($script)) {
            throw new RuntimeException("Release [{$release}] is incomplete or missing.");
        }

        $lock = Cache::lock(self::LOCK, $this->settings->deployTimeoutSeconds() + 60);
        if (! $lock->get()) {
            throw new RuntimeException('Another deploy is running.');
        }

        try {
            $result = Process::timeout($this->settings->deployTimeoutSeconds())
                ->env(['REMINDWISE_ROOT' => $root, 'PHP_BIN' => $this->settings->phpCliBinary(), 'RELEASE_ID' => $release])
                ->run(['bash', $script, '--dir', $path]);
        } finally {
            $lock->release();
        }

        $output = array_values(array_filter(explode("\n", trim($result->output()."\n".$result->errorOutput())), static fn (string $l): bool => $l !== ''));
        Audit::record($result->successful() ? 'release_activated' : 'release_failed', $result->successful() ? 'Release activated by deploy hook' : 'Deploy hook failed', extra: ['release' => $release, 'exit_code' => $result->exitCode()]);

        return ['ok' => $result->successful(), 'release' => $release, 'output' => $output];
    }
}
