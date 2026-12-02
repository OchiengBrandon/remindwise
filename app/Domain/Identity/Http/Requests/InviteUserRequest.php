<?php

declare(strict_types=1);

namespace App\Domain\Identity\Http\Requests;

use App\Domain\Tenancy\Support\CurrentTenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class InviteUserRequest extends FormRequest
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
            'email' => ['required', 'email:rfc', 'max:255'],
            'title' => ['nullable', 'string', 'max:100'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'distinct', Rule::exists('roles', 'name')->where('tenant_id', $tenantId)],
            'all_branches' => ['required', 'boolean'],
            'branch_ids' => ['exclude_if:all_branches,true', 'required', 'array', 'min:1'],
            'branch_ids.*' => ['string', 'distinct', Rule::exists('branches', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at')],
        ];
    }

    /** @return list<string>|null */
    public function branchIds(): ?array
    {
        if ($this->boolean('all_branches')) {
            return null;
        }

        /** @var list<string> $ids */
        $ids = array_values($this->validated('branch_ids', []));

        return $ids;
    }

    /** @return list<string> */
    public function roleNames(): array
    {
        /** @var list<string> $roles */
        $roles = array_values($this->validated('roles'));

        return $roles;
    }
}
