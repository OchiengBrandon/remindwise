<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Connectors;

use App\Domain\Integrations\Data\Definition;
use App\Domain\Integrations\Data\RemoteEvent;
use App\Domain\Integrations\Jobs\RunIntegrationSync;
use App\Domain\Integrations\Models\IntegrationConnection;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Google Calendar (spec 13 §2.2): events carry `extendedProperties.private.remindwise_id`.
 *
 * @phpstan-import-type CalendarEvent from CalendarConnector
 */
final class GoogleCalendarConnector extends CalendarConnector
{
    private const string API = 'https://www.googleapis.com/calendar/v3';

    public function definition(): Definition
    {
        return new Definition(
            key: 'google_calendar',
            name: 'Google Calendar',
            category: 'calendar',
            description: 'Appointments appear in Google Calendar; moving or deleting an event there updates the appointment.',
            icon: 'calendar',
            authType: 'oauth2',
            config: $this->commonConfig('primary', 'Use "primary" for the main calendar, or a calendar ID from "List my calendars".'),
            credentials: [
                ['key' => 'client_id', 'label' => 'Own OAuth client ID (optional)', 'type' => 'text', 'help' => 'Leave blank to use the platform\'s Google app.'],
                ['key' => 'client_secret', 'label' => 'Own OAuth client secret (optional)', 'type' => 'secret'],
            ],
            triggers: ['calendar.event_changed' => ['label' => 'An event was moved or deleted in Google Calendar']],
            actions: $this->commonActions(),
            syncJobs: ['pull' => ['label' => 'Read changes from Google Calendar', 'every_minutes' => 5]],
            docsUrl: 'https://developers.google.com/calendar/api/guides/overview',
        );
    }

    public function oauth(IntegrationConnection $connection): array
    {
        return [
            'authorize_url' => 'https://accounts.google.com/o/oauth2/v2/auth',
            'token_url' => 'https://oauth2.googleapis.com/token',
            'scopes' => ['https://www.googleapis.com/auth/calendar.events', 'https://www.googleapis.com/auth/calendar.calendarlist.readonly'],
            'client_id' => $this->clientSetting($connection, 'client_id', 'integrations.google.client_id'),
            'client_secret' => $this->clientSetting($connection, 'client_secret', 'integrations.google.client_secret'),
            'params' => ['access_type' => 'offline', 'prompt' => 'consent', 'include_granted_scopes' => 'true'],
        ];
    }

    /** @param CalendarEvent $event */
    protected function insertEvent(IntegrationConnection $connection, array $event): array
    {
        $body = $this->call($connection, 'POST', $this->events($connection), ['json' => $this->payload($event)])->json();

        return ['id' => (string) $body['id'], 'version' => $body['etag'] ?? null];
    }

    /** @param CalendarEvent $event */
    protected function updateEvent(IntegrationConnection $connection, string $eventId, array $event): array
    {
        $body = $this->call($connection, 'PATCH', $this->events($connection).'/'.rawurlencode($eventId), ['json' => $this->payload($event)])->json();

        return ['id' => (string) $body['id'], 'version' => $body['etag'] ?? null];
    }

    protected function deleteEvent(IntegrationConnection $connection, string $eventId): void
    {
        $this->call($connection, 'DELETE', $this->events($connection).'/'.rawurlencode($eventId));
    }

    protected function changedEvents(IntegrationConnection $connection, CarbonImmutable $since): array
    {
        $events = [];
        $page = null;
        do {
            $body = $this->call($connection, 'GET', $this->events($connection), ['query' => array_filter([
                'updatedMin' => $since->toRfc3339String(),
                'showDeleted' => 'true',
                'singleEvents' => 'true',
                'maxResults' => 250,
                'privateExtendedProperty' => 'remindwise_tenant='.$connection->tenant_id,
                'pageToken' => $page,
            ])])->json();
            foreach ($body['items'] ?? [] as $item) {
                $events[] = new RemoteEvent(
                    id: (string) $item['id'],
                    appointmentId: $item['extendedProperties']['private']['remindwise_id'] ?? null,
                    cancelled: ($item['status'] ?? '') === 'cancelled',
                    startsAt: isset($item['start']['dateTime']) ? CarbonImmutable::parse($item['start']['dateTime'])->utc() : null,
                    endsAt: isset($item['end']['dateTime']) ? CarbonImmutable::parse($item['end']['dateTime'])->utc() : null,
                    version: $item['etag'] ?? null,
                );
            }
            $page = $body['nextPageToken'] ?? null;
        } while ($page !== null);

        return $events;
    }

    protected function calendars(IntegrationConnection $connection): array
    {
        $items = $this->call($connection, 'GET', self::API.'/users/me/calendarList', ['query' => ['minAccessRole' => 'writer']])->json('items') ?? [];

        return array_values(array_map(fn (array $c): array => ['id' => (string) $c['id'], 'name' => (string) ($c['summaryOverride'] ?? $c['summary'] ?? $c['id'])], $items));
    }

    /** @return array<string, mixed>|null */
    protected function watch(IntegrationConnection $connection): ?array
    {
        $current = $connection->setting('watch');
        if (is_array($current) && ($current['expires'] ?? 0) > $this->clock->now()->addDay()->getTimestamp()) {
            return null;
        }
        $body = $this->call($connection, 'POST', $this->events($connection).'/watch', ['json' => [
            'id' => (string) Str::uuid(),
            'type' => 'web_hook',
            'address' => route('webhooks.integrations', ['connection' => $connection->id, 'secret' => $connection->webhook_secret]),
            'token' => hash_hmac('sha256', $connection->id, $connection->webhook_secret),
        ]])->json();

        return ['id' => $body['id'] ?? null, 'resource_id' => $body['resourceId'] ?? null, 'expires' => (int) (((int) ($body['expiration'] ?? 0)) / 1000)];
    }

    /** Push notification from Google: only a "something changed" ping, so a pull is queued. */
    public function handleWebhook(Request $request, IntegrationConnection $connection): Response
    {
        if (! hash_equals(hash_hmac('sha256', $connection->id, $connection->webhook_secret), (string) $request->header('X-Goog-Channel-Token'))) {
            return response()->noContent(403);
        }
        if ($request->header('X-Goog-Resource-State') !== 'sync') {
            dispatch(new RunIntegrationSync($connection->id, 'pull'));
        }

        return response()->noContent();
    }

    private function events(IntegrationConnection $connection): string
    {
        return self::API.'/calendars/'.rawurlencode((string) ($connection->setting('calendar_id') ?: 'primary')).'/events';
    }

    /**
     * @param  CalendarEvent  $event
     * @return array<string, mixed>
     */
    private function payload(array $event): array
    {
        return [
            'summary' => $event['summary'],
            'description' => $event['description'],
            'start' => ['dateTime' => $event['start']->setTimezone($event['timezone'])->toRfc3339String(), 'timeZone' => $event['timezone']],
            'end' => ['dateTime' => $event['end']->setTimezone($event['timezone'])->toRfc3339String(), 'timeZone' => $event['timezone']],
            'extendedProperties' => ['private' => ['remindwise_id' => $event['appointment_id'], 'remindwise_tenant' => $event['tenant_id']]],
        ];
    }
}
