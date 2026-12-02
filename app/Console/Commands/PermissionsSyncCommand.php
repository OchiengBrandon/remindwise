<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Identity\Permissions\SyncPermissions;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('remindwise:permissions-sync')]
#[Description('Write code-registered permissions and their labels to the database')]
final class PermissionsSyncCommand extends Command
{
    public function handle(SyncPermissions $sync): int
    {
        $result = $sync->handle();

        $this->components->info(sprintf(
            'Permissions synced: %d created, %d removed, %d labels written.',
            $result['created'],
            $result['removed'],
            $result['labels'],
        ));

        return self::SUCCESS;
    }
}
