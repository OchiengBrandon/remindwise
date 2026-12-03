<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Connectors;

use App\Domain\Integrations\Data\Definition;
use App\Domain\Integrations\Data\RemoteEvent;
use App\Domain\Integrations\Exceptions\IntegrationException;
use App\Domain\Integrations\Jobs\RunIntegrationSync;
use App\Domain\Integrations\Models\IntegrationConnection;
use App\Domain\Integrations\Models\IntegrationLink;
use App\Domain\Scheduling\Models\Appointment;
use App\Support\Facades\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Microsoft 365 / Outlook Calendar through Microsoft Graph (spec 13 §2.3), same contract as Google.
 * Graph's change filter does not report deletions, so linked upcoming events are also checked.
 *
 * @phpstan-import-type CalendarEvent from CalendarConnector
 */
final class OutlookCalendarConnector extends CalendarConnector
{
    private const string API = 'https://graph.microsoft.com/v1.0';

    private const int DELETION_CHECKS_PER_RUN = 50;

    public function definition(): Definition
    {
        return new Definition(
            key: 'outlook_calendar',
            name: 'Microsoft 365 / Outlook Calendar',
            category: 'calendar',
            description: 'Appointments appear in Outlook; moving or deleting an event there updates the appointment.',
            icon: 'calendar',
            authType: 'oauth2',
            config: $this->commonConfig('', 'Leave blank for the main calendar, or paste a calendar ID from "List my calendars".'),
            credentials: [
                ['key' => 'client_id', 'label' => 'Own app (client) ID (optional)', 'type' => 'text', 'help' => 'Leave blank to use the platform\'s Microsoft app.'],
                ['key' => 'client_secret', 'label' => 'Own client secret (optional)', 'type' => 'secret'],
            ],
            triggers: ['calendar.event_changed' => ['label' => 'An event was moved or deleted in Outlook']],
            actions: $this->commonActions(),
            syncJobs: ['pull' => ['label' => 'Read changes from Outlook', 'every_minutes' => 5]],
            docsUrl: 'https://learn.microsoft.com/graph/outlook-calendar-concept-overview',
        );
    }

    public function oauth(IntegrationConnection $connection): array
    {
        $authority = rawurlencode(Settings::get('integrations.microsoft.authority')->string());

        return [
            'authorize_url' => "https://login.microsoftonline.com/{$authority}/oauth2/v2.0/authorize",
            'token_url' => "https://login.microsoftonline.com/{$authority}/oauth2/v2.0/token",
            'scopes' => ['offline_access', 'User.Read', 'Calendars.ReadWrite'],
            'client_id' => $this->clientSetting($connection, 'client_id', 'integrations.microsoft.client_id'),
            'client_secret' => $this->clientSetting($connection, 'client_secret', 'integrations.microsoft.client_secret'),
            'params' => ['response_mode' => 'query', 'prompt' => 'select_account'],
        ];
    }

    /** @param CalendarEvent $event */
    protected function insertEvent(IntegrationConnection $connection, array $event): array
    {
        $body = $this->call($connection, 'POST', $this->events($connection), ['json' => $this->payload($event)])->json();

        return ['id' => (string) $body['id'], 'version' => $body['changeKey'] ?? null];
    }

    /** @param CalendarEvent $event */
    protected function updateEvent(IntegrationConnection $connection, string $eventId, array $event): array
    {
        $body = $this->call($connection, 'PATCH', self::API.'/me/events/'.rawurlencode($eventId), ['json' => $this->payload($event)])->json();

        return ['id' => (string) $body['id'], 'version' => $body['changeKey'] ?? null];
    }

    protected function deleteEvent(IntegrationConnection $connection, string $eventId): void
    {
        $this->call($connection, 'DELETE', self::API.'/me/events/'.rawurlencode($eventId));
    }

    protected function changedEvents(IntegrationConnection $connection, CarbonImmutable $since): array
    {
        $events = [];
        $url = $this->events($connection);
        $query = [
            '$filter' => 'lastModifiedDateTime ge '.$since->utc()->format('Y-m-d\TH:i:s\Z'),
            '$select' => 'id,start,end,isCancelled,changeKey,transactionId',
            '$top' => 100,
        ];
        while ($url !== null) {
            $body = $this->call($connection, 'GET', $url, $query !== [] ? ['query' => $query] : [])->json();
            foreach ($body['value'] ?? [] as $item) {
                $events[] = $this->toRemote($item);
            }
            $url = $body['@odata.nextLink'] ?? null;
            $query = [];
        }

        // Deleted events: check the linked upcoming ones that did not show up as changed.
        $seen = array_map(fn (RemoteEvent $e): string => $e->id, $events);
        $upcoming = Appointment::query()->where('starts_at', '>=', $this->clock->now())->pluck('id');
        $links = IntegrationLink::query()->where('connection_id', $connection->id)->where('local_type', self::LINK_TYPE)
            ->whereIn('local_id', $upcoming)->whereNotIn('remote_id', $seen)
            ->oldest('synced_at')->limit(self::DELETION_CHECKS_PER_RUN)->get();
        foreach ($links as $link) {
            try {
                $this->call($connection, 'GET', self::API.'/me/events/'.rawurlencode($link->remote_id), ['query' => ['$select' => 'id']]);
                $link->forceFill(['synced_at' => $this->clock->now()])->save();
            } catch (IntegrationException $e) {
                if (in_array($e->response?->status(), [404, 410], true)) {
                    $events[] = new RemoteEvent($link->remote_id, $link->local_id, true, null, null, null);
                }
            }
        }

        return $events;
    }

    protected function calendars(IntegrationConnection $connection): array
    {
        $items = $this->call($connection, 'GET', self::API.'/me/calendars', ['query' => ['$select' => 'id,name,canEdit']])->json('value') ?? [];

        return array_values(array_map(fn (array $c): array => ['id' => (string) $c['id'], 'name' => (string) $c['name']], array_filter($items, fn (array $c): bool => (bool) ($c['canEdit'] ?? true))));
    }

    /** @return array<string, mixed>|null */
    protected function watch(IntegrationConnection $connection): ?array
    {
        $current = $connection->setting('watch');
        $expires = $this->clock->now()->addMinutes(4000);
        if (is_array($current) && ($current['expires'] ?? 0) > $this->clock->now()->addDay()->getTimestamp()) {
            return null;
        }
        if (is_array($current) && isset($current['id'])) {
            try {
                $this->call($connection, 'PATCH', self::API.'/subscriptions/'.rawurlencode((string) $current['id']), ['json' => ['expirationDateTime' => $expires->toIso8601ZuluString()]]);

                return [...$current, 'expires' => $expires->getTimestamp()];
            } catch (IntegrationException) {
                // Expired or removed: create a new one below.
            }
        }
        $body = $this->call($connection, 'POST', self::API.'/subscriptions', ['json' => [
            'changeType' => 'created,updated,deleted',
            'notificationUrl' => route('webhooks.integrations', ['connection' => $connection->id, 'secret' => $connection->webhook_secret]),
            'resource' => 'me/events',
            'expirationDateTime' => $expires->toIso8601ZuluString(),
            'clientState' => hash_hmac('sha256', $connection->id, $connection->webhook_secret),
        ]])->json();

        return ['id' => $body['id'] ?? null, 'expires' => $expires->getTimestamp()];
    }

    /** Graph validates the URL with `validationToken`, then posts change notifications. */
    public function handleWebhook(Request $request, IntegrationConnection $connection): Response
    {
        if ($request->filled('validationToken')) {
            return response($request->string('validationToken')->toString(), 200, ['Content-Type' => 'text/plain']);
        }
        $state = hash_hmac('sha256', $connection->id, $connection->webhook_secret);
        $valid = collect((array) $request->input('value', []))->contains(fn (mixed $n): bool => is_array($n) && hash_equals($state, (string) ($n['clientState'] ?? '')));
        if (! $valid) {
            return response()->noContent(403);
        }
        dispatch(new RunIntegrationSync($connection->id, 'pull'));

        return response()->noContent(202);
    }

    private function events(IntegrationConnection $connection): string
    {
        $calendar = (string) $connection->setting('calendar_id', '');

        return $calendar === '' ? self::API.'/me/calendar/events' : self::API.'/me/calendars/'.rawurlencode($calendar).'/events';
    }

    /**
     * @param  CalendarEvent  $event
     * @return array<string, mixed>
     */
    private function payload(array $event): array
    {
        return [
            'subject' => $event['summary'],
            'body' => ['contentType' => 'text', 'content' => $event['description']],
            'start' => ['dateTime' => $event['start']->setTimezone($event['timezone'])->format('Y-m-d\TH:i:s'), 'timeZone' => $event['timezone']],
            'end' => ['dateTime' => $event['end']->setTimezone($event['timezone'])->format('Y-m-d\TH:i:s'), 'timeZone' => $event['timezone']],
            'transactionId' => $event['tenant_id'].':'.$event['appointment_id'],
        ];
    }

    /** @param array<string, mixed> $item */
    private function toRemote(array $item): RemoteEvent
    {
        $transaction = (string) ($item['transactionId'] ?? '');
        $parse = fn (?array $t): ?CarbonImmutable => isset($t['dateTime']) ? CarbonImmutable::parse((string) $t['dateTime'], (string) ($t['timeZone'] ?? 'UTC'))->utc() : null;

        return new RemoteEvent(
            id: (string) $item['id'],
            appointmentId: str_contains($transaction, ':') ? explode(':', $transaction, 2)[1] : null,
            cancelled: (bool) ($item['isCancelled'] ?? false),
            startsAt: $parse($item['start'] ?? null),
            endsAt: $parse($item['end'] ?? null),
            version: $item['changeKey'] ?? null,
        );
    }
}
