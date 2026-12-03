<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Connectors;

use App\Domain\Integrations\Contracts\OAuthConnector;
use App\Domain\Integrations\Data\RemoteEvent;
use App\Domain\Integrations\Data\SyncResult;
use App\Domain\Integrations\Data\TestResult;
use App\Domain\Integrations\Exceptions\IntegrationException;
use App\Domain\Integrations\Jobs\PushAppointmentToCalendar;
use App\Domain\Integrations\Models\IntegrationConnection;
use App\Domain\Integrations\Models\IntegrationLink;
use App\Domain\Integrations\Support\CalendarSync;
use App\Domain\Integrations\Support\IntegrationHttp;
use App\Domain\Integrations\Support\OAuthFlow;
use App\Domain\Scheduling\Models\Appointment;
use App\Domain\Scheduling\Support\StatusPipeline;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Support\Clock\Clock;
use App\Support\Facades\Settings;
use App\Support\Runtime\RuntimeMode;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Two-way appointment ⇄ calendar event sync (spec 13 §2.2, §2.3). Google and Microsoft differ only
 * in their API calls; linking, conflict policy and privacy of the event text live here.
 *
 * @phpstan-type CalendarEvent array{summary: string, description: string, start: CarbonImmutable, end: CarbonImmutable, timezone: string, appointment_id: string, tenant_id: string}
 */
abstract class CalendarConnector extends BaseConnector implements OAuthConnector
{
    public const string LINK_TYPE = 'appointment';

    public function __construct(
        protected readonly IntegrationHttp $http,
        protected readonly OAuthFlow $oauth,
        protected readonly CurrentTenant $current,
        protected readonly Clock $clock,
        protected readonly CalendarSync $calendarSync,
        protected readonly RuntimeMode $runtime,
    ) {}

    /**
     * @param  CalendarEvent  $event
     * @return array{id: string, version: string|null}
     */
    abstract protected function insertEvent(IntegrationConnection $connection, array $event): array;

    /**
     * @param  CalendarEvent  $event
     * @return array{id: string, version: string|null}
     */
    abstract protected function updateEvent(IntegrationConnection $connection, string $eventId, array $event): array;

    abstract protected function deleteEvent(IntegrationConnection $connection, string $eventId): void;

    /**
     * Events changed since $since.
     *
     * @return list<RemoteEvent>
     */
    abstract protected function changedEvents(IntegrationConnection $connection, CarbonImmutable $since): array;

    /** @return list<array{id: string, name: string}> */
    abstract protected function calendars(IntegrationConnection $connection): array;

    /**
     * Starts or renews push notifications (vps only); returns what to remember on the connection.
     *
     * @return array<string, mixed>|null
     */
    abstract protected function watch(IntegrationConnection $connection): ?array;

    /**
     * The neutral event payload; each connector maps it to its API shape.
     *
     * @return CalendarEvent
     */
    protected function eventFor(Appointment $appointment, IntegrationConnection $connection): array
    {
        $appointment->loadMissing(['type', 'person']);
        $locale = Settings::get('localisation.locale')->string();
        $type = $appointment->type?->label($locale) ?? __('Appointment');
        $withName = $connection->setting('details', 'minimal') === 'with_name' && $appointment->person !== null;
        $tenant = $this->current->require();

        return [
            'summary' => $withName ? $type.' · '.$appointment->person->display_name : $type,
            'description' => __(':product appointment. Open: :url', [
                'product' => Settings::get('platform.product_name')->string(),
                'url' => route('people.show', ['tenant' => $tenant->slug, 'person' => $appointment->person_id]),
            ]),
            'start' => $appointment->starts_at,
            'end' => $appointment->ends_at,
            'timezone' => $tenant->timezone,
            'appointment_id' => $appointment->id,
            'tenant_id' => $tenant->id,
        ];
    }

    /** @return list<array<string, mixed>> */
    protected function commonConfig(string $defaultCalendar, string $calendarHelp): array
    {
        return [
            ['key' => 'calendar_id', 'label' => 'Calendar', 'type' => 'text', 'default' => $defaultCalendar, 'help' => $calendarHelp],
            ['key' => 'direction', 'label' => 'Sync', 'type' => 'select', 'default' => 'two_way', 'options' => [
                ['value' => 'two_way', 'label' => 'Both ways'],
                ['value' => 'push', 'label' => 'Only send appointments to the calendar'],
            ]],
            ['key' => 'conflict', 'label' => 'When an event is moved or deleted in the calendar', 'type' => 'select', 'default' => 'calendar_wins', 'options' => [
                ['value' => 'calendar_wins', 'label' => 'Move or cancel the appointment too'],
                ['value' => 'remindwise_wins', 'label' => 'Put the event back as booked here'],
            ]],
            ['key' => 'details', 'label' => 'Event title', 'type' => 'select', 'default' => 'minimal', 'options' => [
                ['value' => 'minimal', 'label' => 'Appointment type only (private)'],
                ['value' => 'with_name', 'label' => 'Appointment type and patient name'],
            ], 'help' => 'Patient names leave the system when shown in an outside calendar. Only choose this if your clinic allows it.'],
        ];
    }

    /** @return array<string, array{label: string, input: list<array<string, mixed>>}> */
    protected function commonActions(): array
    {
        return [
            'list_calendars' => ['label' => 'List my calendars', 'input' => []],
            'push_upcoming' => ['label' => 'Send upcoming appointments', 'input' => [['key' => 'days', 'label' => 'Days ahead', 'type' => 'number', 'required' => true, 'default' => 30]]],
            'create_event' => ['label' => 'Create or update the event for an appointment', 'input' => [['key' => 'appointment_id', 'label' => 'Appointment ID', 'type' => 'text', 'required' => true]]],
            'delete_event' => ['label' => 'Delete the event for an appointment', 'input' => [['key' => 'appointment_id', 'label' => 'Appointment ID', 'type' => 'text', 'required' => true]]],
        ];
    }

    public function test(IntegrationConnection $connection): TestResult
    {
        $calendars = $this->calendars($connection);

        return new TestResult(true, __('Connected. :count calendars found.', ['count' => count($calendars)]));
    }

    public function execute(string $action, array $input, IntegrationConnection $connection): array
    {
        return match ($action) {
            'list_calendars' => ['calendars' => $this->calendars($connection)],
            'push_upcoming' => ['queued' => $this->pushUpcoming($connection, max(1, min(365, (int) ($input['days'] ?? 30))))],
            'create_event' => $this->push($connection, $this->appointment((string) ($input['appointment_id'] ?? ''))),
            'delete_event' => ['deleted' => $this->remove($connection, $this->appointment((string) ($input['appointment_id'] ?? ''))->id)],
            default => $this->unknownAction($action),
        };
    }

    /**
     * Creates, updates or deletes the event of one appointment.
     *
     * @return array{event_id: string|null, action: string}
     */
    public function push(IntegrationConnection $connection, Appointment $appointment): array
    {
        if ($appointment->trashed() || StatusPipeline::stageOf($appointment->status) === 'cancelled') {
            return ['event_id' => null, 'action' => $this->remove($connection, $appointment->id) ? 'deleted' : 'none'];
        }
        $event = $this->eventFor($appointment, $connection);
        $link = IntegrationLink::query()->where('connection_id', $connection->id)->where('local_type', self::LINK_TYPE)->where('local_id', $appointment->id)->first();
        if ($link !== null) {
            try {
                $saved = $this->updateEvent($connection, $link->remote_id, $event);
                $link->forceFill(['remote_version' => $saved['version'], 'synced_at' => $this->clock->now()])->save();

                return ['event_id' => $saved['id'], 'action' => 'updated'];
            } catch (IntegrationException $e) {
                if (! in_array($e->response?->status(), [404, 410], true)) {
                    throw $e;
                }
                $link->delete();
            }
        }
        $saved = $this->insertEvent($connection, $event);
        IntegrationLink::query()->create([
            'connection_id' => $connection->id,
            'local_type' => self::LINK_TYPE,
            'local_id' => $appointment->id,
            'remote_id' => $saved['id'],
            'remote_version' => $saved['version'],
            'synced_at' => $this->clock->now(),
        ]);

        return ['event_id' => $saved['id'], 'action' => 'created'];
    }

    public function remove(IntegrationConnection $connection, string $appointmentId): bool
    {
        $link = IntegrationLink::query()->where('connection_id', $connection->id)->where('local_type', self::LINK_TYPE)->where('local_id', $appointmentId)->first();
        if ($link === null) {
            return false;
        }
        try {
            $this->deleteEvent($connection, $link->remote_id);
        } catch (IntegrationException $e) {
            if (! in_array($e->response?->status(), [404, 410], true)) {
                throw $e;
            }
        }
        $link->delete();

        return true;
    }

    public function sync(string $jobKey, IntegrationConnection $connection, ?array $cursor): SyncResult
    {
        if ($jobKey !== 'pull') {
            return parent::sync($jobKey, $connection, $cursor);
        }
        if ($this->runtime === RuntimeMode::Vps) {
            $watch = $this->watch($connection);
            if ($watch !== null) {
                $connection->forceFill(['config' => [...($connection->config ?? []), 'watch' => $watch]])->save();
            }
        }
        if ($connection->setting('direction', 'two_way') !== 'two_way') {
            return new SyncResult(['skipped' => 1], $cursor);
        }
        $now = $this->clock->now();
        $since = isset($cursor['since']) ? CarbonImmutable::parse((string) $cursor['since']) : $now->subDay();
        $stats = $this->calendarSync->apply($connection, $this, $this->changedEvents($connection, $since));

        // Small overlap so edits made during this run are not missed next time.
        return new SyncResult($stats, ['since' => $now->subMinutes(2)->toIso8601String()]);
    }

    protected function pushUpcoming(IntegrationConnection $connection, int $days): int
    {
        $ids = Appointment::query()->whereIn('status', StatusPipeline::keys('open'))
            ->whereBetween('starts_at', [$this->clock->now(), $this->clock->now()->addDays($days)])
            ->pluck('id');
        foreach ($ids as $id) {
            dispatch(new PushAppointmentToCalendar($connection->id, (string) $id));
        }

        return $ids->count();
    }

    protected function appointment(string $id): Appointment
    {
        return Appointment::query()->withTrashed()->whereKey($id)->first() ?? throw new IntegrationException(__('No appointment with that ID.'));
    }

    /**
     * Authenticated call; non-2xx answers raise so the caller can react to 404/410.
     *
     * @param  array<string, mixed>  $options
     */
    protected function call(IntegrationConnection $connection, string $method, string $url, array $options = []): Response
    {
        $token = $this->oauth->accessToken($connection);
        $response = $this->http->send($connection, $method, $url, $options, fn (PendingRequest $r): PendingRequest => $r->withToken($token));
        if ($response->status() === 401) {
            $this->oauth->refresh($connection);
            $token = $this->oauth->accessToken($connection);
            $response = $this->http->send($connection, $method, $url, $options, fn (PendingRequest $r): PendingRequest => $r->withToken($token));
        }
        if (! $response->successful()) {
            throw new IntegrationException(__('The calendar refused the request (:status).', ['status' => $response->status()]), $response);
        }

        return $response;
    }

    protected function clientSetting(IntegrationConnection $connection, string $credential, string $setting): ?string
    {
        return $connection->credential($credential) ?? Settings::get($setting)->stringOrNull();
    }
}
