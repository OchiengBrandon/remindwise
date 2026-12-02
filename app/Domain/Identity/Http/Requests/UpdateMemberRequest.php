<?php

declare(strict_types=1);

namespace App\Domain\Identity\Http\Requests;

use App\Domain\Tenancy\Support\CurrentTenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('users.manage') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $tenantId = resolve(CurrentTenant::class)->id();

        return [
            'title' => ['nullable', 'string', 'max:100'],
            'roles' => ['present', 'array'],
            'roles.*' => ['string', 'distinct', Rule::exists('roles', 'name')->where('tenant_id', $tenantId)],
            'all_branches' => ['required', 'boolean'],
            'branch_ids' => ['exclude_if:all_branches,true', 'required', 'array', 'min:1'],
            'branch_ids.*' => ['string', 'distinct', Rule::exists('branches', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at')],
        ];
    }
}
