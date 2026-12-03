<?php

declare(strict_types=1);

namespace Database\Seeders\Core;

use App\Domain\Identity\Permissions\SyncPermissions;
use App\Domain\Integrations\Support\ConnectorRegistry;
use Illuminate\Database\Seeder;

/**
 * Catalogue rows every installation needs, safe to re-run on each release (`remindwise:seed
 * --mode=core`): it only adds what is missing and never overwrites data people edited.
 * Each module appends its own core seeders here (settings definitions, event catalogue, packs…).
 */
final class CoreSeeder extends Seeder
{
    /** Add-only: leave rows that a newer catalogue no longer lists (e.g. a rollback window). */
    private bool $onlyMissing = false;

    public function onlyMissing(bool $onlyMissing = true): self
    {
        $this->onlyMissing = $onlyMissing;

        return $this;
    }

    public function run(SyncPermissions $permissions, ConnectorRegistry $integrations): void
    {
        $permissions->handle(prune: ! $this->onlyMissing);
        $this->call(CoreSettingsSeeder::class);
        // Integration catalogue rows mirror the connector code; always refreshed.
        $integrations->sync();
    }
}
