<?php

declare(strict_types=1);

namespace App\Domain\Ops\Doctor;

use App\Domain\Ops\Support\HealthResult;
use Illuminate\Database\DatabaseManager;
use Throwable;

/**
 * Server requirement probes for `remindwise:doctor` (spec 24 §1). Each returns a HealthResult whose
 * meta carries a `fix` hint when something is wrong. Values come from `remindwise.requirements`.
 */
final readonly class RequirementChecks
{
    public function __construct(private DatabaseManager $db) {}

    public function phpVersion(string $version = PHP_VERSION): HealthResult
    {
        $min = config()->string('remindwise.requirements.php');

        return version_compare($version, $min, '>=')
            ? HealthResult::ok(__('PHP :version', ['version' => $version]), ['binary' => PHP_BINARY])
            : HealthResult::failing(__('PHP :version is older than :min.', ['version' => $version, 'min' => $min]), [
                'fix' => __('Select PHP :min or newer (cPanel → MultiPHP Manager).', ['min' => $min]),
            ]);
    }

    /** @param list<string>|null $loaded */
    public function extensions(?array $loaded = null): HealthResult
    {
        $loaded = array_map(strtolower(...), $loaded ?? get_loaded_extensions());
        $missing = [];

        foreach (config()->array('remindwise.requirements.extensions') as $alternatives) {
            $alternatives = array_map(strval(...), (array) $alternatives);
            if (array_intersect($alternatives, $loaded) === []) {
                $missing[] = implode(' | ', $alternatives);
            }
        }

        return $missing === []
            ? HealthResult::ok(__('All required extensions are loaded.'))
            : HealthResult::failing(__('Missing extensions: :list', ['list' => implode(', ', $missing)]), [
                'missing' => $missing,
                'fix' => __('Enable them in cPanel → Select PHP Version → Extensions, or install the php-* packages.'),
            ]);
    }

    /** @param array<string, string|false>|null $ini */
    public function ini(?array $ini = null): HealthResult
    {
        $read = static fn (string $key): string => (string) ($ini !== null ? ($ini[$key] ?? '') : ini_get($key));
        $problems = [];

        $memory = self::bytes($read('memory_limit'));
        $minMemory = config()->integer('remindwise.requirements.memory_limit_mb') * 1024 * 1024;
        if ($memory !== -1 && $memory < $minMemory) {
            $problems[] = 'memory_limit ≥ '.config()->integer('remindwise.requirements.memory_limit_mb').'M';
        }

        $upload = self::bytes($read('upload_max_filesize'));
        if ($upload !== -1 && $upload < config()->integer('remindwise.requirements.upload_max_filesize_mb') * 1024 * 1024) {
            $problems[] = 'upload_max_filesize ≥ '.config()->integer('remindwise.requirements.upload_max_filesize_mb').'M';
        }

        $execution = (int) $read('max_execution_time');
        if ($execution !== 0 && $execution < config()->integer('remindwise.requirements.max_execution_seconds')) {
            $problems[] = 'max_execution_time ≥ '.config()->integer('remindwise.requirements.max_execution_seconds');
        }

        return $problems === []
            ? HealthResult::ok(__('PHP limits are sufficient.'))
            : HealthResult::warning(__('Raise: :list', ['list' => implode(', ', $problems)]), [
                'fix' => __('Edit the values in cPanel → MultiPHP INI Editor (or php.ini).'),
            ]);
    }

    public function appKey(): HealthResult
    {
        $key = config('app.key');

        return is_string($key) && $key !== ''
            ? HealthResult::ok(__('Application key is set.'))
            : HealthResult::failing(__('APP_KEY is empty.'), ['fix' => 'php artisan key:generate']);
    }

    public function timezone(): HealthResult
    {
        $tz = config()->string('app.timezone');

        return $tz === 'UTC'
            ? HealthResult::ok(__('Application time is UTC.'))
            : HealthResult::failing(__('app.timezone is :tz; stored times must be UTC.', ['tz' => $tz]), [
                'fix' => __('Remove any timezone override from config/app.php. Business timezones are workspace settings.'),
            ]);
    }

    public function writable(): HealthResult
    {
        $blocked = array_values(array_filter(
            array_map(strval(...), config()->array('remindwise.requirements.writable')),
            static fn (string $dir): bool => ! is_dir(base_path($dir)) || ! is_writable(base_path($dir)),
        ));

        return $blocked === []
            ? HealthResult::ok(__('Storage and cache directories are writable.'))
            : HealthResult::failing(__('Not writable: :list', ['list' => implode(', ', $blocked)]), [
                'fix' => 'chmod -R 775 storage bootstrap/cache',
            ]);
    }

    public function appUrl(): HealthResult
    {
        $url = config()->string('app.url');
        $https = str_starts_with($url, 'https://');

        if ($https || ! app()->isProduction()) {
            return HealthResult::ok(__('APP_URL is :url', ['url' => $url]));
        }

        return HealthResult::failing(__('APP_URL must use HTTPS in production.'), [
            'fix' => __('Enable AutoSSL (cPanel → SSL/TLS Status) and set APP_URL to https://…'),
        ]);
    }

    public function databaseVersion(): HealthResult
    {
        try {
            $connection = $this->db->connection();
            $version = $connection->getServerVersion();
            $driver = $connection->getDriverName();
        } catch (Throwable $e) {
            return HealthResult::failing(__('The database is unreachable.'), ['error' => $e->getMessage(), 'fix' => __('Check DB_* values in .env.')]);
        }

        $engine = $driver === 'mysql' && stripos($version, 'mariadb') !== false ? 'mariadb' : $driver;
        preg_match('/\d+\.\d+(\.\d+)?/', $version, $m);
        $min = config()->array('remindwise.requirements.databases')[$engine] ?? null;

        if (! is_string($min)) {
            return HealthResult::failing(__('Unsupported database engine :engine.', ['engine' => $engine]), [
                'fix' => __('Use MySQL 8, MariaDB 10.6+ or PostgreSQL 16.'),
            ]);
        }

        return version_compare($m[0] ?? '0', $min, '>=')
            ? HealthResult::ok(__(':engine :version', ['engine' => $engine, 'version' => $m[0] ?? $version]))
            : HealthResult::failing(__(':engine :version is older than :min.', ['engine' => $engine, 'version' => $m[0] ?? $version, 'min' => $min]), [
                'fix' => __('Upgrade the database server.'),
            ]);
    }

    /** Parses php.ini shorthand (128M, 1G, -1) into bytes; -1 means unlimited. */
    public static function bytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return -1;
        }

        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
