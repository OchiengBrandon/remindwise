<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\Role;

final readonly class CloneRole
{
    public function __construct(private SaveRole $save) {}

    public function handle(Role $source, string $copySuffix): Role
    {
        $name = $source->name.' '.$copySuffix;
        $candidate = $name;
        $n = 2;

        while (Role::query()->where('name', $candidate)->where('guard_name', $source->guard_name)->exists()) {
            $candidate = $name.' '.$n++;
        }

        return $this->save->handle(null, [
            'name' => $candidate,
            'description' => $source->description,
            'permissions' => array_values($source->permissions()->pluck('name')->all()),
        ]);
    }
}
