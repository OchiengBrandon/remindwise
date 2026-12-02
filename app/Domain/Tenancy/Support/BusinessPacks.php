<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Support;

use App\Domain\Tenancy\Models\Tenant;
use Database\Seeders\Packs\EyeClinicPack;

/** Business packs available in this release, keyed by business type (spec 19). Packs are seed data. */
final class BusinessPacks
{
    /** @var array<string, class-string<EyeClinicPack>> */
    private const array PACKS = [EyeClinicPack::KEY => EyeClinicPack::class];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::PACKS);
    }

    public static function apply(Tenant $tenant, ?string $key = null): bool
    {
        $class = self::PACKS[$key ?? $tenant->business_type_key] ?? null;
        if ($class === null) {
            return false;
        }
        resolve($class)->apply($tenant);

        return true;
    }
}
