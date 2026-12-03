<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Email\Drivers\LogDriver as EmailLogDriver;
use App\Domain\Email\Drivers\MailgunDriver;
use App\Domain\Email\Drivers\PostmarkDriver;
use App\Domain\Email\Drivers\ResendDriver;
use App\Domain\Email\Drivers\SendGridDriver;
use App\Domain\Email\Drivers\SesDriver;
use App\Domain\Email\Drivers\SmtpDriver;
use App\Domain\Email\Support\EmailDriverRegistry;
use App\Domain\Messaging\Drivers\LogDriver;
use App\Domain\Messaging\Drivers\OnfonDriver;
use App\Domain\Messaging\Listeners\PlanReminders;
use App\Domain\Messaging\Support\DriverRegistry;
use App\Domain\Messaging\Support\OutboxKick;
use App\Domain\Orders\Events\OrderStageChanged;
use App\Domain\Scheduling\Events\AppointmentChanged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class MessagingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(OutboxKick::class);
        // Drivers are code (spec 06 §1); which one is used and how is the channel_providers row.
        $this->app->tag([OnfonDriver::class, LogDriver::class], DriverRegistry::TAG);
        $this->app->tag([SmtpDriver::class, PostmarkDriver::class, MailgunDriver::class, ResendDriver::class, SendGridDriver::class, SesDriver::class, EmailLogDriver::class], EmailDriverRegistry::TAG);
    }

    public function boot(): void
    {
        Event::listen(AppointmentChanged::class, [PlanReminders::class, 'appointment']);
        Event::listen(OrderStageChanged::class, [PlanReminders::class, 'order']);
    }
}
