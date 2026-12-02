<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Support;

use App\Domain\Messaging\Actions\QueueMessage;
use App\Domain\Messaging\Models\SmsTemplate;
use App\Domain\Records\Models\Person;
use App\Domain\Records\Support\ConsentLedger;
use App\Domain\Scheduling\Actions\ChangeAppointmentStatus;
use App\Domain\Scheduling\Models\Appointment;
use App\Domain\Scheduling\Support\StatusPipeline;
use App\Support\Clock\Clock;
use App\Support\Facades\Settings;
use Illuminate\Support\Collection;

/**
 * Keyword handling for replies (spec 08 §7, spec 19 C11 workflow 1). The first word, uppercased and
 * without punctuation, is matched against the keyword lists in settings:
 *  - opt-out / opt-in withdraw or grant the categories in `messaging.opt_out.categories`;
 *  - confirm / decline / reschedule act on the sender's next open appointment and send the
 *    acknowledgement template named in `messaging.reply_ack.templates`.
 */
final readonly class KeywordHandler
{
    public const string OPT_OUT = 'opt_out';

    public const string OPT_IN = 'opt_in';

    public const string CONFIRM = 'confirm';

    public const string DECLINE = 'decline';

    public const string RESCHEDULE = 'reschedule';

    /** Keyword list setting per action, in matching order. */
    private const array LISTS = [
        self::OPT_OUT => 'messaging.opt_out.keywords',
        self::OPT_IN => 'messaging.opt_in.keywords',
        self::CONFIRM => 'messaging.confirm.keywords',
        self::DECLINE => 'messaging.decline.keywords',
        self::RESCHEDULE => 'messaging.reschedule.keywords',
    ];

    public function __construct(
        private ConsentLedger $consent,
        private ChangeAppointmentStatus $status,
        private QueueMessage $queue,
        private Clock $clock,
    ) {}

    public static function keyword(string $text): string
    {
        return mb_strtoupper((string) preg_replace('/[^\pL\pN]/u', '', strtok(trim($text), " \n\t") ?: ''));
    }

    public static function classify(string $text): ?string
    {
        $word = self::keyword($text);
        if ($word === '') {
            return null;
        }
        foreach (self::LISTS as $action => $setting) {
            if (in_array($word, array_map(mb_strtoupper(...), Settings::get($setting)->list()), true)) {
                return $action;
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, Person>  $people  people whose number sent the reply
     * @return array{action: string|null, appointment: Appointment|null}
     */
    public function handle(Collection $people, string $text): array
    {
        $action = self::classify($text);
        if ($action === null || $people->isEmpty()) {
            return ['action' => $action, 'appointment' => null];
        }

        if ($action === self::OPT_OUT || $action === self::OPT_IN) {
            foreach ($people as $person) {
                foreach (Settings::get('messaging.opt_out.categories')->list() as $category) {
                    $this->consent->record($person, 'sms', $category, $action === self::OPT_IN, 'sms_keyword', ['keyword' => self::keyword($text)]);
                }
            }

            return ['action' => $action, 'appointment' => null];
        }

        return ['action' => $action, 'appointment' => $this->answerAppointment($people, $action)];
    }

    /** @param Collection<int, Person> $people */
    private function answerAppointment(Collection $people, string $action): ?Appointment
    {
        $appointment = Appointment::query()->whereIn('person_id', $people->pluck('id'))
            ->whereIn('status', StatusPipeline::keys('open'))
            ->where('starts_at', '>=', $this->clock->now())
            ->oldest('starts_at')->first();
        if ($appointment === null) {
            return null;
        }

        match ($action) {
            self::CONFIRM => $this->confirm($appointment),
            self::DECLINE => $this->decline($appointment),
            default => $appointment->forceFill(['confirmation_status' => 'reschedule_requested'])->save(),
        };

        $template = Settings::get('messaging.reply_ack.templates')->array()[$action] ?? null;
        $person = $people->firstWhere('id', $appointment->person_id);
        if (is_string($template) && $template !== '' && $person instanceof Person && SmsTemplate::query()->where('key', $template)->where('is_active', true)->exists()) {
            $this->queue->handle([
                'person' => $person,
                'template_key' => $template,
                'category' => 'transactional',
                'source_type' => 'keyword',
                'appointment' => $appointment,
                'subject_type' => 'appointment',
                'subject_id' => $appointment->id,
                'idempotency_key' => "ack:{$action}:{$appointment->id}",
            ]);
        }

        return $appointment;
    }

    private function confirm(Appointment $appointment): void
    {
        $confirming = collect(StatusPipeline::keys('open'))->first(fn (string $s): bool => StatusPipeline::flag($s, 'confirms'));
        if ($confirming !== null && $appointment->status === StatusPipeline::initial()) {
            $this->status->handle($appointment, $confirming);

            return;
        }
        $appointment->forceFill(['confirmation_status' => 'confirmed'])->save();
    }

    private function decline(Appointment $appointment): void
    {
        $cancelled = StatusPipeline::firstOf('cancelled');
        if (Settings::get('messaging.decline.action')->string() === 'cancel' && $cancelled !== null) {
            $this->status->handle($appointment, $cancelled, __('Declined by SMS reply'));
        }
        $appointment->forceFill(['confirmation_status' => 'declined'])->save();
    }
}
