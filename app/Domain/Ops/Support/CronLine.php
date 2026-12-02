<?php

declare(strict_types=1);

namespace App\Domain\Ops\Support;

/** The single scheduler cron entry for this installation (spec 20 §1, spec 24 §6). */
final class CronLine
{
    public static function make(?string $workingDirectory = null, string $php = PHP_BINARY): string
    {
        return sprintf('* * * * * cd %s && %s artisan schedule:run >> /dev/null 2>&1', self::appPath($workingDirectory), $php);
    }

    /**
     * Prefer the directory the command was started from when it is the same checkout through a
     * symlink (e.g. ~/remindwise/current), so the cron line survives future releases.
     */
    public static function appPath(?string $workingDirectory = null): string
    {
        $cwd = $workingDirectory ?? (getenv('PWD') ?: null);
        $base = base_path();

        if (is_string($cwd) && $cwd !== $base && realpath($cwd) !== false && realpath($cwd) === realpath($base)) {
            return $cwd;
        }

        return $base;
    }
}
