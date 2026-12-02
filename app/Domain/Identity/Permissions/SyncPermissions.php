<?php

declare(strict_types=1);

namespace App\Domain\Identity\Permissions;

use App\Domain\Identity\Models\PermissionLabel;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Writes registered permissions + labels to the DB. Idempotent; never overwrites labels an
 * operator customised; removes permissions no longer registered (and their grants) unless
 * `$prune` is false (add-only runs).
 */
final readonly class SyncPermissions
{
    public function __construct(
        private PermissionRegistry $registry,
        private PermissionRegistrar $registrar,
    ) {}

    /** @return array{created: int, removed: int, labels: int} */
    public function handle(string $guard = 'web', bool $prune = true): array
    {
        $created = 0;
        $labels = 0;

        $removed = DB::transaction(function () use ($guard, $prune, &$created, &$labels): int {
            foreach ($this->registry->all() as $definition) {
                $permission = Permission::query()->firstOrCreate(['name' => $definition->name, 'guard_name' => $guard]);
                $created += $permission->wasRecentlyCreated ? 1 : 0;

                $label = PermissionLabel::query()->firstOrNew(['permission_name' => $definition->name]);
                $label->group = $definition->group;
                $label->sort_order = $definition->sortOrder;

                if (! $label->exists || ! $label->is_customised) {
                    $label->label = $definition->label;
                    $label->description = $definition->description === [] ? null : $definition->description;
                }

                if ($label->isDirty()) {
                    $label->save();
                    $labels++;
                }
            }

            if (! $prune) {
                return 0;
            }

            $stale = Permission::query()->where('guard_name', $guard)->whereNotIn('name', $this->registry->names())->get();

            foreach ($stale as $permission) {
                PermissionLabel::query()->where('permission_name', $permission->name)->delete();
                $permission->delete();
            }

            return $stale->count();
        });

        $this->registrar->forgetCachedPermissions();

        return ['created' => $created, 'removed' => $removed, 'labels' => $labels];
    }
}
