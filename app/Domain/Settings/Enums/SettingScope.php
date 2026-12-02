<?php

declare(strict_types=1);

namespace App\Domain\Settings\Enums;

/** Resolution levels, most specific first (spec 02 §1). Engine state, not business data. */
enum SettingScope: string
{
    case User = 'user';
    case Branch = 'branch';
    case Tenant = 'tenant';
    case Platform = 'platform';

    /**
     * Lookup order for a resolved value; the definition default comes after the last one.
     *
     * @return list<self>
     */
    public static function chain(): array
    {
        return [self::User, self::Branch, self::Tenant, self::Platform];
    }

    public function needsId(): bool
    {
        return $this !== self::Platform;
    }
}
