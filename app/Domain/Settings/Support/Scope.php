<?php

declare(strict_types=1);

namespace App\Domain\Settings\Support;

use App\Domain\Settings\Enums\SettingScope;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use InvalidArgumentException;

/** A concrete place a value is stored: platform, or a tenant / branch / user id. */
final readonly class Scope
{
    public function __construct(public SettingScope $type, public ?string $id = null)
    {
        if ($type->needsId() === ($id === null || $id === '')) {
            throw new InvalidArgumentException("Scope [{$type->value}] ".($type->needsId() ? 'needs an id.' : 'takes no id.'));
        }
    }

    public static function platform(): self
    {
        return new self(SettingScope::Platform);
    }

    public static function tenant(Tenant|string $tenant): self
    {
        return new self(SettingScope::Tenant, $tenant instanceof Tenant ? $tenant->id : $tenant);
    }

    public static function branch(Branch|string $branch): self
    {
        return new self(SettingScope::Branch, $branch instanceof Branch ? $branch->id : $branch);
    }

    public static function user(User|string $user): self
    {
        return new self(SettingScope::User, $user instanceof User ? $user->id : $user);
    }

    /** Column value: platform rows store '' so the unique index works everywhere. */
    public function storageId(): string
    {
        return $this->id ?? '';
    }

    public function key(): string
    {
        return $this->type->value.':'.$this->storageId();
    }

    public function equals(self $other): bool
    {
        return $this->type === $other->type && $this->storageId() === $other->storageId();
    }
}
