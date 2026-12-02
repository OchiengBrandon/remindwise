<?php

declare(strict_types=1);

namespace App\Domain\Platform\Http\Requests;

use DateTimeZone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class CreateTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware platform.can:platform.tenants.manage
    }

    protected function prepareForValidation(): void
    {
        $slug = $this->input('slug');
        $this->merge(['slug' => Str::slug(is_string($slug) && $slug !== '' ? $slug : (string) $this->input('name'))]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $reserved = config()->array('remindwise.tenancy.reserved_slugs');

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'min:3', 'max:60', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('tenants', 'slug'), Rule::notIn($reserved)],
            'business_type_key' => ['required', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]*$/'],
            'timezone' => ['required', 'string', Rule::in(DateTimeZone::listIdentifiers())],
            'plan_id' => ['nullable', 'string', Rule::exists('plans', 'id')->where('is_active', true)],
            'trial_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'owner_email' => ['required', 'email:rfc', 'max:255'],
        ];
    }
}
