<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

use App\Domain\Identity\Contracts\SecuritySettings;

final class ConfigSecuritySettings implements SecuritySettings
{
    public function loginMaxAttempts(): int
    {
        return config()->integer('remindwise.security.login_max_attempts');
    }

    public function loginDecaySeconds(): int
    {
        return config()->integer('remindwise.security.login_decay_seconds');
    }

    public function passwordPolicy(): array
    {
        return [
            'min_length' => config()->integer('remindwise.security.password.min_length'),
            'require_mixed' => config()->boolean('remindwise.security.password.require_mixed'),
            'require_numbers' => config()->boolean('remindwise.security.password.require_numbers'),
            'require_symbols' => config()->boolean('remindwise.security.password.require_symbols'),
            'uncompromised' => config()->boolean('remindwise.security.password.uncompromised'),
        ];
    }

    public function sessionLifetimeMinutes(): int
    {
        return config()->integer('remindwise.security.session_lifetime_minutes');
    }

    public function invitationTtlHours(): int
    {
        return config()->integer('remindwise.security.invitation_ttl_hours');
    }

    public function requireTwoFactorRoles(): array
    {
        return array_values(array_filter(config()->array('remindwise.security.require_2fa_roles'), is_string(...)));
    }
}
