<?php

declare(strict_types=1);

namespace Tests;

use Database\Seeders\Core\CoreSettingsSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /** Every installation has the core settings catalogue; feature tests start from it too. */
    protected bool $seed = true;

    protected string $seeder = CoreSettingsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        // Page responses must not depend on a built Vite manifest.
        $this->withoutVite();
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
