<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Integrations\Connectors\GoogleCalendarConnector;
use App\Domain\Integrations\Connectors\HttpConnector;
use App\Domain\Integrations\Connectors\OutlookCalendarConnector;
use App\Domain\Integrations\Connectors\SlackConnector;
use App\Domain\Integrations\Connectors\TeamsConnector;
use App\Domain\Integrations\Connectors\TelegramConnector;
use App\Domain\Integrations\Events\IntegrationFailed;
use App\Domain\Integrations\Listeners\ForwardStaffNotifications;
use App\Domain\Integrations\Listeners\NotifyIntegrationFailure;
use App\Domain\Integrations\Listeners\SendAppointmentToCalendars;
use App\Domain\Integrations\Support\ConnectorRegistry;
use App\Domain\Scheduling\Events\AppointmentChanged;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** Integrations hub (spec 13): connector types are code, registered here; connections are data. */
class IntegrationsServiceProvider extends ServiceProvider
{
    public const string TAG = 'remindwise.integration_connectors';

    /** @var list<class-string> */
    private const array CONNECTORS = [
        GoogleCalendarConnector::class,
        OutlookCalendarConnector::class,
        HttpConnector::class,
        SlackConnector::class,
        TeamsConnector::class,
        TelegramConnector::class,
    ];

    public function register(): void
    {
        $this->app->tag(self::CONNECTORS, self::TAG);
        $this->app->singleton(ConnectorRegistry::class, fn ($app): ConnectorRegistry => new ConnectorRegistry($app->tagged(self::TAG)));
    }

    public function boot(): void
    {
        Event::listen(IntegrationFailed::class, NotifyIntegrationFailure::class);
        Event::listen(NotificationSent::class, ForwardStaffNotifications::class);
        Event::listen(AppointmentChanged::class, SendAppointmentToCalendars::class);
    }
}
