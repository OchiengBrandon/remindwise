<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Enums;

/** Engine lifecycle state of a tenant (spec 01 §3). Labels are translated in lang files. */
enum TenantStatus: string
{
    case Onboarding = 'onboarding';
    case Active = 'active';
    case Suspended = 'suspended';
    case Closed = 'closed';

    /** Tenant users may sign in and work. */
    public function allowsAccess(): bool
    {
        return $this === self::Onboarding || $this === self::Active;
    }

    /** Outbound messaging and automations run only for active tenants. */
    public function allowsMessaging(): bool
    {
        return $this === self::Active;
    }

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Onboarding => [self::Active, self::Suspended, self::Closed],
            self::Active => [self::Suspended, self::Closed],
            self::Suspended => [self::Active, self::Closed],
            self::Closed => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }
}
