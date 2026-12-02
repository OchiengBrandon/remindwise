<?php

declare(strict_types=1);

namespace Database\Seeders\Core;

use App\Domain\Identity\Permissions\SyncPermissions;
use Illuminate\Database\Seeder;

/**
 * Catalogue rows every installation needs, safe to re-run on each release (`remindwise:seed
 * --mode=core`): it only adds what is missing and never overwrites data people edited.
 * Each module appends its own core seeders here (settings definitions, event catalogue, packs…).
 */
final class CoreSeeder extends Seeder
{
    public function run(SyncPermissions $permissions): void
    {
        $permissions->handle();
    }
}
