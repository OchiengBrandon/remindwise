<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

use App\Domain\Identity\Contracts\SecuritySettings;
use Illuminate\Validation\Rules\Password;

/** Builds Laravel's Password rule from the security settings (spec 01 §5). */
final readonly class PasswordPolicy
{
    public function __construct(private SecuritySettings $settings) {}

    public function rule(): Password
    {
        $policy = $this->settings->passwordPolicy();
        $rule = Password::min($policy['min_length']);

        if ($policy['require_mixed']) {
            $rule->mixedCase();
        }

        if ($policy['require_numbers']) {
            $rule->numbers();
        }

        if ($policy['require_symbols']) {
            $rule->symbols();
        }

        if ($policy['uncompromised']) {
            $rule->uncompromised();
        }

        return $rule;
    }
}
