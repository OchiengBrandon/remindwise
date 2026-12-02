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

        $result = $this->run($root, $script, ['--dir', $path], $release);
        Audit::record($result['ok'] ? 'release_activated' : 'release_failed', $result['ok'] ? 'Release activated by deploy hook' : 'Deploy hook failed', extra: ['release' => $release]);

        return ['ok' => $result['ok'], 'release' => $release, 'output' => $result['output']];
    }

    /**
     * Points `current` back at the previous release (spec 24 §3 step 7 for hosts without SSH).
     *
     * @return array{ok: bool, release: string, output: list<string>}
     */
    public function rollback(): array
    {
        $root = $this->settings->deployRoot();
        $current = $root === null ? false : realpath($root.'/current');
        if ($root === null || $current === false || ! is_file($current.'/deploy/cpanel/remote-deploy.sh')) {
            throw new RuntimeException('No current release to roll back from.');
        }

        $result = $this->run($root, $current.'/deploy/cpanel/remote-deploy.sh', ['--rollback'], basename($current));
        Audit::record($result['ok'] ? 'release_rolled_back' : 'release_rollback_failed', $result['ok'] ? 'Release rolled back by deploy hook' : 'Rollback failed', extra: ['from' => basename($current)]);

        return ['ok' => $result['ok'], 'release' => basename((string) realpath($root.'/current')), 'output' => $result['output']];
    }

    /**
     * @param  list<string>  $args
     * @return array{ok: bool, output: list<string>}
     */
    private function run(string $root, string $script, array $args, string $release): array
    {
        $lock = Cache::lock(self::LOCK, $this->settings->deployTimeoutSeconds() + 60);
        if (! $lock->get()) {
            throw new RuntimeException('Another deploy is running.');
        }

        try {
            $result = Process::timeout($this->settings->deployTimeoutSeconds())
                ->env(['REMINDWISE_ROOT' => $root, 'PHP_BIN' => $this->settings->phpCliBinary(), 'RELEASE_ID' => $release])
                ->run(['bash', $script, ...$args]);
        } finally {
            $lock->release();
        }

        $output = array_values(array_filter(explode("\n", trim($result->output()."\n".$result->errorOutput())), static fn (string $l): bool => $l !== ''));

        return ['ok' => $result->successful(), 'output' => $output];
    }
}
