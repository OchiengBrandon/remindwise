<?php

declare(strict_types=1);

namespace App\Domain\Scheduling\Http\Requests;

use App\Domain\Tenancy\Support\CurrentTenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class AppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('appointments.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $tenant = resolve(CurrentTenant::class)->id();

        return [
            'person_id' => ['required', 'string', Rule::exists('people', 'id')->where('tenant_id', $tenant)->whereNull('deleted_at')],
            'appointment_type_id' => ['nullable', 'string', Rule::exists('appointment_types', 'id')->where('tenant_id', $tenant)],
            'primary_user_id' => ['nullable', 'string', Rule::exists('tenant_user', 'user_id')->where('tenant_id', $tenant)],
            'branch_id' => ['nullable', 'string', Rule::exists('branches', 'id')->where('tenant_id', $tenant)],
            'starts_at' => ['required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:600'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
