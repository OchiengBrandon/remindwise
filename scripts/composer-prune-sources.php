<?php

declare(strict_types=1);

/*
 * After a `--prefer-source` install, remove the paths each package marks `export-ignore`
 * in its .gitattributes, so vendor/ matches the dist archives used in CI and production.
 */
$vendor = __DIR__.'/../vendor';

foreach (glob($vendor.'/*/*/.gitattributes') ?: [] as $attributes) {
    $packageDir = dirname($attributes);

    foreach (file($attributes, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        if (preg_match('~^(/\S+)\s+export-ignore~', trim($line), $m) !== 1) {
            continue;
        }

        $path = $packageDir.$m[1];

        if (str_contains($m[1], '*') || ! file_exists($path)) {
            continue;
        }

        exec('rm -rf '.escapeshellarg($path));
    }
}
