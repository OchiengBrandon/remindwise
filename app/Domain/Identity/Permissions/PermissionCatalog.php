<?php

declare(strict_types=1);

namespace App\Domain\Identity\Permissions;

use App\Domain\Identity\Models\PermissionLabel;

/** Grouped, localised permission catalogue for the permission matrix UI. */
final readonly class PermissionCatalog
{
    public function __construct(private PermissionRegistry $registry) {}

    /**
     * @return list<array{key: string, label: string, permissions: list<array{name: string, label: string, description: string|null}>}>
     */
    public function grouped(string $locale): array
    {
        $labels = PermissionLabel::query()->get()->keyBy('permission_name');
        $grouped = $this->registry->grouped();
        $result = [];

        foreach ($this->registry->groupKeys() as $group) {
            $permissions = [];

            foreach ($grouped[$group] ?? [] as $definition) {
                $label = $labels->get($definition->name);
                $description = $label?->description[$locale] ?? $label?->description['en'] ?? $definition->description[$locale] ?? $definition->description['en'] ?? null;

                $permissions[] = [
                    'name' => $definition->name,
                    'label' => $label?->labelFor($locale) ?? $definition->label[$locale] ?? $definition->label['en'],
                    'description' => $description,
                ];
            }

            if ($permissions !== []) {
                $result[] = ['key' => $group, 'label' => $this->registry->groupLabel($group, $locale), 'permissions' => $permissions];
            }
        }

        return $result;
    }
}
