<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\Role;
use Illuminate\Support\Facades\DB;

final class SaveRole
{
    /** @param array{name: string, description?: string|null, permissions: list<string>} $data */
    public function handle(?Role $role, array $data): Role
    {
        return DB::transaction(function () use ($role, $data): Role {
            $role ??= new Role(['guard_name' => 'web']);
            $role->name = $data['name'];
            $role->description = $data['description'] ?? null;
            $role->save();
            $role->syncPermissions($data['permissions']);

            return $role;
        });
    }
}
