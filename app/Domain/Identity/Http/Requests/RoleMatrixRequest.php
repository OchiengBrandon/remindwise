<?php

declare(strict_types=1);

namespace App\Domain\Identity\Http\Requests;

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Permissions\PermissionRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Bulk update of the permission matrix: roles.{roleId} => list of permission names. */
final class RoleMatrixRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Role::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'roles' => ['required', 'array'],
            'roles.*' => ['present', 'array'],
            'roles.*.*' => ['string', Rule::in(resolve(PermissionRegistry::class)->names())],
        ];
    }
}
