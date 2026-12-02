<?php

declare(strict_types=1);

/*
 * Fails the build when business literals appear in application code (CLAUDE.md §1, Golden Rule 1).
 *
 * Usage: php scripts/forbid-literals.php [--config=path.json] [--root=dir]
 * Exit codes: 0 clean, 1 violations found, 2 configuration error.
 * A reviewed exception is allowed by putting `literal-ok: <reason>` on the same line.
 */

$options = getopt('', ['config::', 'root::']);
$root = rtrim((string) ($options['root'] ?? dirname(__DIR__)), '/');
$configPath = (string) ($options['config'] ?? __DIR__.'/forbid-literals.json');

if (! is_file($configPath)) {
    fwrite(STDERR, "forbid-literals: config not found: {$configPath}\n");
    exit(2);
}

try {
    /** @var array{scan: list<string>, extensions: list<string>, ignore?: list<string>, ignore_suffixes?: list<string>, rules: list<array{id: string, message: string, pattern: string, paths?: list<string>, allow?: list<string>}>} $config */
    $config = json_decode((string) file_get_contents($configPath), true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    fwrite(STDERR, "forbid-literals: invalid JSON in {$configPath}: {$e->getMessage()}\n");
    exit(2);
}

foreach ($config['rules'] as $rule) {
    if (@preg_match($rule['pattern'], '') === false) {
        fwrite(STDERR, "forbid-literals: invalid pattern in rule {$rule['id']}\n");
        exit(2);
    }
}

$startsWithAny = static function (string $relative, array $prefixes): bool {
    foreach ($prefixes as $prefix) {
        if (str_starts_with($relative, rtrim($prefix, '/').'/') || $relative === $prefix || str_starts_with($relative, $prefix)) {
            return true;
        }
    }

    return false;
};

$violations = [];

foreach ($config['scan'] as $dir) {
    $absolute = $root.'/'.$dir;

    if (! is_dir($absolute)) {
        continue;
    }

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($absolute, FilesystemIterator::SKIP_DOTS));

    /** @var SplFileInfo $file */
    foreach ($iterator as $file) {
        $relative = ltrim(substr($file->getPathname(), strlen($root)), '/');

        if (! in_array($file->getExtension(), $config['extensions'], true)) {
            continue;
        }

        if ($startsWithAny($relative, $config['ignore'] ?? [])) {
            continue;
        }

        foreach ($config['ignore_suffixes'] ?? [] as $suffix) {
            if (str_ends_with($relative, $suffix)) {
                continue 2;
            }
        }

        $lines = file($file->getPathname(), FILE_IGNORE_NEW_LINES) ?: [];

        foreach ($config['rules'] as $rule) {
            if (isset($rule['paths']) && ! $startsWithAny($relative, $rule['paths'])) {
                continue;
            }

            if (isset($rule['allow']) && $startsWithAny($relative, $rule['allow'])) {
                continue;
            }

            foreach ($lines as $index => $line) {
                if (str_contains($line, 'literal-ok:')) {
                    continue;
                }

                $trimmed = ltrim($line);

                if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '*') || str_starts_with($trimmed, '/*') || str_starts_with($trimmed, '#')) {
                    continue;
                }

                if (preg_match($rule['pattern'], $line) === 1) {
                    $violations[] = sprintf('%s:%d [%s] %s%s    %s', $relative, $index + 1, $rule['id'], $rule['message'], PHP_EOL, trim($line));
                }
            }
        }
    }
}

if ($violations === []) {
    fwrite(STDOUT, "forbid-literals: clean\n");
    exit(0);
}

fwrite(STDERR, 'forbid-literals: '.count($violations)." violation(s)\n\n".implode(PHP_EOL, $violations).PHP_EOL);
exit(1);
