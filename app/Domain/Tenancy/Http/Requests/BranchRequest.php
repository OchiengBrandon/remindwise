<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Http\Requests;

use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Support\CurrentTenant;
use DateTimeZone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class BranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $branch = $this->route('branch');

        return [
            'code' => [
                'required', 'string', 'max:30', 'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('branches', 'code')
                    ->where('tenant_id', resolve(CurrentTenant::class)->id())
                    ->ignore($branch instanceof Branch ? $branch->getKey() : null),
            ],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ()-]{7,20}$/'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'address_line' => ['nullable', 'string', 'max:255'],
            'town' => ['nullable', 'string', 'max:120'],
            'county' => ['nullable', 'string', 'max:120'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'map_url' => ['nullable', 'url:https', 'max:500'],
            'timezone' => ['nullable', 'string', Rule::in(DateTimeZone::listIdentifiers())],
            'is_default' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['code.regex' => __('Use letters, numbers, dashes or underscores only.')];
    }
}
