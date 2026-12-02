<?php

declare(strict_types=1);

namespace App\Domain\Identity\Permissions;

/** A capability the code checks, with default (en/sw) labels for the permission matrix. */
final readonly class PermissionDefinition
{
    /**
     * @param  array<string, string>  $label  locale => text
     * @param  array<string, string>  $description  locale => text
     */
    public function __construct(
        public string $name,
        public string $group,
        public array $label,
        public array $description = [],
        public int $sortOrder = 0,
    ) {}
}
