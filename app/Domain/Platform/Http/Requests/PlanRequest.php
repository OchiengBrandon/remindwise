<?php

declare(strict_types=1);

namespace App\Domain\Platform\Http\Requests;

use App\Domain\Platform\Models\Plan;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Laravel\Pennant\Feature;

final class PlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware platform.can:platform.plans.manage
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $plan = $this->route('plan');

        return [
            'key' => ['required', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_-]*$/', Rule::unique('plans', 'key')->ignore($plan instanceof Plan ? $plan->getKey() : null)],
            'name' => ['required', 'array'],
            'name.en' => ['required', 'string', 'max:100'],
            'name.sw' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'array'],
            'description.en' => ['nullable', 'string', 'max:500'],
            'description.sw' => ['nullable', 'string', 'max:500'],
            'limits' => ['required', 'array'],
            'limits.users' => ['nullable', 'integer', 'min:0'],
            'limits.branches' => ['nullable', 'integer', 'min:0'],
            'limits.patients' => ['nullable', 'integer', 'min:0'],
            'limits.monthly_sms_included' => ['nullable', 'integer', 'min:0'],
            'limits.email_included' => ['nullable', 'integer', 'min:0'],
            'limits.workflows' => ['nullable', 'integer', 'min:0'],
            'limits.api_access' => ['required', 'boolean'],
            'limits.integrations' => ['present', 'array'],
            'limits.integrations.*' => ['string', 'max:60'],
            'limits.features' => ['sometimes', 'array', function (string $attribute, mixed $value, Closure $fail): void {
                $unknown = array_diff(array_keys((array) $value), Feature::defined());
                if ($unknown !== []) {
                    $fail(__('Unknown features: :list', ['list' => implode(', ', $unknown)]));
                }
            }],
            'limits.features.*' => ['boolean'],
            'price_minor' => ['required', 'integer', 'min:0'],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'billing_period' => ['required', Rule::in(['monthly', 'quarterly', 'yearly'])],
            'is_public' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0'],
        ];
    }
}
