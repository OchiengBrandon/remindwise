<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Messaging\Drivers\LogDriver;
use App\Domain\Messaging\Drivers\OnfonDriver;
use App\Domain\Messaging\Support\DriverRegistry;
use Illuminate\Support\ServiceProvider;

class MessagingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Drivers are code (spec 06 §1); which one is used and how is the channel_providers row.
        $this->app->tag([OnfonDriver::class, LogDriver::class], DriverRegistry::TAG);
    }
}
