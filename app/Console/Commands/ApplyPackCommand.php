<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\BusinessPacks;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Applies a business pack to a workspace (add-only; existing edits are kept). */
#[Signature('remindwise:pack {tenant : Workspace slug} {--pack= : Pack key (defaults to the workspace business type)}')]
#[Description('Apply a business pack (wording, lists, types, templates, reminders) to a workspace')]
final class ApplyPackCommand extends Command
{
    public function handle(): int
    {
        $tenant = Tenant::query()->where('slug', (string) $this->argument('tenant'))->first();
        if ($tenant === null) {
            $this->components->error('Workspace not found.');

            return self::FAILURE;
        }

        $key = (string) ($this->option('pack') ?: $tenant->business_type_key);
        if (! BusinessPacks::apply($tenant, $key)) {
            $this->components->warn("No pack for [{$key}]; available: ".implode(', ', BusinessPacks::keys()).'.');

            return self::INVALID;
        }

        $this->components->info("Pack [{$key}] applied to {$tenant->name}.");

        return self::SUCCESS;
    }
}
