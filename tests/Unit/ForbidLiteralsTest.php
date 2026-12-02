<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * @param  array<string, string>  $files
 * @return array{0: int, 1: string}
 */
function runForbidLiterals(array $files): array
{
    $root = sys_get_temp_dir().'/forbid-literals-'.bin2hex(random_bytes(4));

    foreach ($files as $path => $contents) {
        File::ensureDirectoryExists(dirname($root.'/'.$path));
        File::put($root.'/'.$path, $contents);
    }

    $result = Process::path(base_path())->run([
        PHP_BINARY, 'scripts/forbid-literals.php', '--root='.$root, '--config='.base_path('scripts/forbid-literals.json'),
    ]);

    File::deleteDirectory($root);

    return [$result->exitCode() ?? -1, $result->output().$result->errorOutput()];
}

it('passes clean code', function (): void {
    [$code, $output] = runForbidLiterals([
        'app/Domain/Records/Thing.php' => "<?php\n\$label = Term::get('person');\n",
    ]);

    expect($code)->toBe(0)->and($output)->toContain('clean');
});

it('flags domain words, product name, keywords and clock literals', function (string $line, string $rule): void {
    [$code, $output] = runForbidLiterals(['app/Domain/X/Bad.php' => "<?php\n{$line}\n"]);

    expect($code)->toBe(1)->and($output)->toContain("[{$rule}]");
})->with([
    ["\$t = 'Patient';", 'domain-terms'],
    ["\$t = 'Spectacles ready';", 'domain-terms'],
    ["\$n = 'Welcome to Remindwise';", 'product-name'],
    ["if (\$w === 'STOP') {}", 'keyword-literals'],
    ["\$start = '08:00';", 'clock-literals'],
    ["if (\$driver === 'onfon') {}", 'provider-conditionals'],
    ['public $tries = 3;', 'retry-magic'],
]);

it('flags SMS magic numbers only inside messaging code', function (): void {
    [$inside] = runForbidLiterals(['app/Domain/Channels/Seg.php' => "<?php\nreturn min(\$len, 160);\n"]);
    [$outside] = runForbidLiterals(['app/Domain/Other/Seg.php' => "<?php\nreturn min(\$len, 160);\n"]);

    expect($inside)->toBe(1)->and($outside)->toBe(0);
});

it('allows provider branching inside the driver directory', function (): void {
    [$code] = runForbidLiterals(['app/Domain/Channels/Drivers/Onfon/OnfonDriver.php' => "<?php\nif (\$k === 'onfon') {}\n"]);

    expect($code)->toBe(0);
});

it('honours the literal-ok escape hatch and ignores comments and tests', function (): void {
    [$code] = runForbidLiterals([
        'app/Domain/X/Ok.php' => "<?php\n\$t = 'Patient'; // literal-ok: fixture name\n// 'Patient' in a comment\n",
        'resources/js/x.test.tsx' => "const a = 'Patient';\n",
    ]);

    expect($code)->toBe(0);
});
