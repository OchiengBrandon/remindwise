<?php

declare(strict_types=1);

/*
 * Seeds Composer's dist cache for packages that only publish a GitHub zipball (no git source),
 * by cloning the repository through git and archiving the locked commit. Used only by
 * scripts/composer-install.sh when the network blocks GitHub archive downloads.
 */
$lockFile = $argv[1] ?? 'composer.lock';
$lock = json_decode((string) file_get_contents($lockFile), true, 512, JSON_THROW_ON_ERROR);
$cacheDir = rtrim((string) (getenv('COMPOSER_CACHE_DIR') ?: getenv('HOME').'/.cache/composer'), '/').'/files';

foreach (array_merge($lock['packages'] ?? [], $lock['packages-dev'] ?? []) as $package) {
    if (isset($package['source']) || ! isset($package['dist']['url'])) {
        continue;
    }

    $url = $package['dist']['url'];

    if (preg_match('~api\.github\.com/repos/([^/]+/[^/]+)/zipball/([0-9a-f]{40})~', $url, $m) !== 1) {
        continue;
    }

    $target = $cacheDir.'/'.$package['name'].'/'.sha1($url).'.zip';

    if (is_file($target)) {
        continue;
    }

    $work = sys_get_temp_dir().'/rw-seed-'.str_replace('/', '-', $package['name']);
    $commands = [
        'rm -rf '.escapeshellarg($work),
        'git clone -q --filter=blob:none '.escapeshellarg("https://github.com/{$m[1]}.git").' '.escapeshellarg($work),
        'git -C '.escapeshellarg($work).' checkout -q '.escapeshellarg($m[2]),
        'mkdir -p '.escapeshellarg(dirname($target)),
        'git -C '.escapeshellarg($work).' archive --format=zip --prefix=package/ -o '.escapeshellarg($target).' '.escapeshellarg($m[2]),
    ];

    passthru(implode(' && ', $commands), $code);

    if ($code !== 0) {
        fwrite(STDERR, "Could not seed {$package['name']}\n");
        exit(1);
    }

    fwrite(STDOUT, "Seeded dist cache for {$package['name']}\n");
}
