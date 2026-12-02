<?php

declare(strict_types=1);

namespace Database\Seeders;

use Database\Seeders\Core\CoreSeeder;
use Database\Seeders\Demo\DemoSeeder;
use Database\Seeders\Demo\DevelopmentSeeder;
use Illuminate\Database\Seeder;

final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CoreSeeder::class);

        if (app()->environment(['local', 'testing'])) {
            $this->call([DevelopmentSeeder::class, DemoSeeder::class]);
        }
    }
}
