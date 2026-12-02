<?php

declare(strict_types=1);

namespace App\Domain\Identity\Permissions;

use InvalidArgumentException;

/**
 * Modules register the capabilities they check (spec 01 §3). Which permissions exist is code;
 * which roles hold them is tenant data. `remindwise:permissions-sync` writes the registry to the DB.
 */
final class PermissionRegistry
{
    /** @var array<string, PermissionDefinition> */
    private array $permissions = [];

    /** @var array<string, array<string, string>> group key => locale => label */
    private array $groups = [];

    /** @param array<string, string> $label */
    public function registerGroup(string $key, array $label): self
    {
        $this->groups[$key] = $label;

        return $this;
    }

    public function groupLabel(string $key, string $locale): string
    {
        return $this->groups[$key][$locale] ?? $this->groups[$key]['en'] ?? $key;
    }

    /** @return list<string> group keys in registration order */
    public function groupKeys(): array
    {
        return array_values(array_unique(array_merge(array_keys($this->groups), array_map(
            static fn (PermissionDefinition $definition): string => $definition->group,
            array_values($this->permissions),
        ))));
    }

    /**
     * @param  array<string, string>  $label
     * @param  array<string, string>  $description
     */
    public function register(string $name, string $group, array $label, array $description = []): self
    {
        if (preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/', $name) !== 1) {
            throw new InvalidArgumentException("Permission names are dotted snake_case: [{$name}].");
        }

        if (! isset($label['en'])) {
            throw new InvalidArgumentException("Permission [{$name}] needs an English label.");
        }

        $this->permissions[$name] = new PermissionDefinition($name, $group, $label, $description, count($this->permissions));

        return $this;
    }

    public function has(string $name): bool
    {
        return isset($this->permissions[$name]);
    }

    /** @return array<string, PermissionDefinition> */
    public function all(): array
    {
        return $this->permissions;
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->permissions);
    }

    /** @return array<string, list<PermissionDefinition>> */
    public function grouped(): array
    {
        $groups = [];

        foreach ($this->permissions as $definition) {
            $groups[$definition->group][] = $definition;
        }

        return $groups;
    }
}
