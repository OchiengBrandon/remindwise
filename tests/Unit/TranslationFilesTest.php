<?php

declare(strict_types=1);

it('keeps English and Swahili UI strings in sync', function (): void {
    $en = json_decode((string) file_get_contents(lang_path('en.json')), true, flags: JSON_THROW_ON_ERROR);
    $sw = json_decode((string) file_get_contents(lang_path('sw.json')), true, flags: JSON_THROW_ON_ERROR);

    expect(array_keys($sw))->toEqualCanonicalizing(array_keys($en))
        ->and(array_filter($sw, static fn (mixed $value): bool => ! is_string($value) || trim($value) === ''))->toBe([]);
});
