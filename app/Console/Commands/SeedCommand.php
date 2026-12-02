<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Tenancy\Models\Tenant;
use Database\Seeders\Core\CoreSeeder;
use Database\Seeders\Packs\EyeClinicPack;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Release-time catalogue seeding (spec 24 §4 step 5). `core` adds the rows a release needs and never
 * overwrites what people edited; `--only-missing` also keeps rows the catalogue no longer lists.
 */
#[Signature('remindwise:seed {--mode=core : Seed set to run} {--only-missing : Only add missing rows; never remove anything}')]
#[Description('Seed the platform catalogue (safe to run on every deploy)')]
final class SeedCommand extends Command
{
    /** Seed sets this release provides. Demo data (`full`) is added by M16. */
    private const array MODES = ['core' => CoreSeeder::class];

    public function handle(): int
    {
        $mode = (string) $this->option('mode');

        if (! array_key_exists($mode, self::MODES)) {
            $this->components->error(sprintf('Unknown mode [%s]. Available: %s.', $mode, implode(', ', array_keys(self::MODES))));

            return self::INVALID;
        }

        $seeder = $this->laravel->make(self::MODES[$mode]);
        $seeder->setContainer($this->laravel)->setCommand($this);
        $seeder->onlyMissing((bool) $this->option('only-missing'));
        $seeder->__invoke();

        // Templates added by newer pack versions reach workspaces created earlier (add-only).
        Tenant::query()->where('business_type_key', EyeClinicPack::KEY)->each(fn (Tenant $tenant) => resolve(EyeClinicPack::class)->addMissingTemplates($tenant));

        $this->components->info(sprintf('Seeded [%s]%s.', $mode, $this->option('only-missing') ? ' (only missing rows)' : ''));

        return self::SUCCESS;
    }
}
