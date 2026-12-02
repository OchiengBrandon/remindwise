<?php

declare(strict_types=1);

namespace App\Domain\Identity\Contracts;

/**
 * Security policy values (spec 02 §6 `security.*`). Bound to the Settings service by module 02;
 * the config implementation is the install-time fallback.
 */
interface SecuritySettings
{
    public function loginMaxAttempts(): int;

    public function loginDecaySeconds(): int;

    /** @return array{min_length: int, require_mixed: bool, require_numbers: bool, require_symbols: bool, uncompromised: bool} */
    public function passwordPolicy(): array;

    public function sessionLifetimeMinutes(): int;

    public function invitationTtlHours(): int;

    /** @return list<string> role names that must have 2FA enabled */
    public function requireTwoFactorRoles(): array;
}
