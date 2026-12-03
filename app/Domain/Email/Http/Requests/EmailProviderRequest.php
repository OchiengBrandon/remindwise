<?php

declare(strict_types=1);

namespace App\Domain\Email\Http\Requests;

use App\Domain\Email\Support\EmailDriverRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class EmailProviderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('providers.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $drivers = resolve(EmailDriverRegistry::class);
        $key = (string) $this->input('driver_key');
        $configRules = [];
        if (in_array($key, $drivers->keys(), true)) {
            foreach ($drivers->get($key)->configFields() as $field) {
                $configRules['config.'.$field['key']] = match ($field['type']) {
                    'number' => ['nullable', 'integer', 'min:0', 'max:65535'],
                    'bool' => ['nullable', 'boolean'],
                    'select' => ['nullable', Rule::in($field['options'] ?? [])],
                    default => ['nullable', 'string', 'max:255'],
                };
            }
        }

        return [
            'driver_key' => ['required', Rule::in($drivers->keys())],
            'name' => ['required', 'string', 'max:100'],
            'credentials' => ['nullable', 'array'],
            'credentials.*' => ['nullable', 'string', 'max:2000'],
            'config' => ['nullable', 'array'],
            ...$configRules,
            'is_active' => ['required', 'boolean'],
            'is_default' => ['required', 'boolean'],
        ];
    }

    /** @return array{driver_key: string, name: string, credentials: array<string, string|null>, config: array<string, mixed>, is_active: bool, is_default: bool} */
    public function payload(): array
    {
        $this->validated();
        $credentials = [];
        foreach ((array) $this->input('credentials', []) as $key => $value) {
            $credentials[(string) $key] = is_scalar($value) ? (string) $value : null;
        }
        $config = [];
        foreach ((array) $this->input('config', []) as $key => $value) {
            $config[(string) $key] = $value;
        }

        return [
            'driver_key' => $this->string('driver_key')->toString(),
            'name' => $this->string('name')->toString(),
            'credentials' => $credentials,
            'config' => $config,
            'is_active' => $this->boolean('is_active'),
            'is_default' => $this->boolean('is_default'),
        ];
    }
}
