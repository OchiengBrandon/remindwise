<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Support;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Validates and normalises values against a connector's field list (see Data\Definition). */
final class FieldSchema
{
    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, mixed>  $values
     * @param  list<string>  $alreadySet  secret keys already stored (may be left blank)
     * @return array<string, mixed>
     */
    public static function validate(array $fields, array $values, string $prefix, array $alreadySet = []): array
    {
        $rules = [];
        foreach ($fields as $field) {
            $key = (string) $field['key'];
            $required = ($field['required'] ?? false) && ! in_array($key, $alreadySet, true);
            $rules[$prefix.'.'.$key] = [$required ? 'required' : 'nullable', ...match ($field['type']) {
                'bool' => ['boolean'],
                'number' => ['numeric'],
                'url' => ['string', 'url:https,http', 'max:2048'],
                'select' => [Rule::in(array_column($field['options'] ?? [], 'value'))],
                'textarea' => ['string', 'max:20000'],
                default => ['string', 'max:2048'],
            }];
        }
        $names = [];
        foreach ($fields as $field) {
            $names[$prefix.'.'.$field['key']] = __((string) $field['label']);
        }
        $validated = (array) (Validator::make([$prefix => $values], $rules, [], $names)->validate()[$prefix] ?? []);

        $clean = [];
        foreach ($fields as $field) {
            $key = (string) $field['key'];
            $value = $validated[$key] ?? ($field['default'] ?? null);
            $clean[$key] = match ($field['type']) {
                'bool' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
                'number' => $value === null ? null : $value + 0,
                default => $value === null ? null : trim((string) $value),
            };
        }

        return $clean;
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @return array<string, mixed>
     */
    public static function defaults(array $fields): array
    {
        $out = [];
        foreach ($fields as $field) {
            $out[(string) $field['key']] = $field['default'] ?? ($field['type'] === 'bool' ? false : null);
        }

        return $out;
    }
}
