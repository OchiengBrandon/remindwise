<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Actions;

use App\Domain\Email\Models\EmailIdentity;
use App\Domain\Email\Support\EmailAddress;
use App\Domain\Email\Support\EmailContent;
use App\Domain\Email\Support\IdentityPicker;
use App\Domain\Messaging\Jobs\DispatchDueMessages;
use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Messaging\Models\Message;
use App\Domain\Messaging\Models\MessageEvent;
use App\Domain\Messaging\Models\SmsTemplate;
use App\Domain\Messaging\Support\MessageContext;
use App\Domain\Messaging\Support\QuietHours;
use App\Domain\Messaging\Support\SegmentCalculator;
use App\Domain\Messaging\Support\TemplateRenderer;
use App\Domain\Orders\Models\Order;
use App\Domain\Records\Models\Person;
use App\Domain\Records\Support\ConsentLedger;
use App\Domain\Scheduling\Models\Appointment;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use App\Support\Clock\Clock;
use App\Support\Crypto\BlindIndex;
use App\Support\Facades\Settings;
use App\Support\Phone\PhoneNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;

/**
 * The single producer of outbound SMS and email (spec 08 §6 step 1, spec 07 §4): renders the content
 * for the person's language, applies the gates (invalid address, opt-out/consent, sender identity),
 * defers into quiet hours, and stores one `messages` row per idempotency key — repeats return it.
 */
final readonly class QueueMessage
{
    public function __construct(private ConsentLedger $consent, private Clock $clock, private CurrentTenant $tenant, private EmailContent $emails) {}

    /**
     * @param  array{channel?: 'sms'|'email', subject?: string|null, html?: string|null, identity_id?: string|null, person?: Person|null, to?: string|null, template_key?: string|null, body?: string|null, category: string, source_type: string, source_id?: string|null, appointment?: Appointment|null, order?: Order|null, subject_type?: string|null, subject_id?: string|null, scheduled_for?: CarbonImmutable|null, idempotency_key?: string|null, batch_id?: string|null, defer_dispatch?: bool}  $input
     */
    public function handle(array $input): Message
    {
        $person = $input['person'] ?? null;
        $key = $input['idempotency_key'] ?? (string) Str::ulid();
        $existing = Message::query()->where('idempotency_key', $key)->first();
        if ($existing !== null) {
            return $existing;
        }

        $channel = $input['channel'] ?? 'sms';
        $email = $channel === 'email';
        $to = $email ? EmailAddress::normalize($input['to'] ?? $person?->email) : PhoneNormalizer::e164($input['to'] ?? $person?->phone_primary);
        $category = $input['category'];
        $settings = Settings::for($this->tenant->require(), $person?->branch_id);
        $locale = $person->preferred_language ?? $settings->get('localisation.locale')->string();

        $body = $input['body'] ?? null;
        if ($body === null && isset($input['template_key'])) {
            $template = SmsTemplate::query()->where('key', $input['template_key'])->where('is_active', true)
                ->orderByRaw('case when language = ? then 0 when language = ? then 1 else 2 end', [$locale, $settings->get('localisation.locale')->string()])
                ->first();
            $body = $template?->body;
        }
        $context = MessageContext::build($person, $input['appointment'] ?? null, $input['order'] ?? null, $locale);
        $rendered = $body === null ? '' : trim(TemplateRenderer::render($body, $context));
        $subject = $email ? trim(TemplateRenderer::render((string) ($input['subject'] ?? ''), $context)) : null;
        $identity = $email ? IdentityPicker::pick($category, $person?->branch_id, $input['identity_id'] ?? null) : null;

        $skip = match (true) {
            $body === null => 'render_error',
            $rendered === '' => 'render_error',
            $email && $subject === '' => 'render_error',
            $to === null => 'invalid_address',
            $person !== null && ! $this->consent->allows($person, $channel, $category) => 'opted_out',
            $email && ! $identity instanceof EmailIdentity => 'no_sender',
            default => null,
        };

        $when = $input['scheduled_for'] ?? $this->clock->now();
        $deferredFrom = null;
        $quiet = $email ? $settings->get('email.respect_quiet_hours')->bool() : true;
        if ($skip === null && $quiet && QuietHours::applies($settings, $category)) {
            $allowed = QuietHours::nextAllowed($settings, $when, $this->tenant->timezone());
            if (! $allowed->equalTo($when)) {
                $deferredFrom = $when;
                $when = $allowed;
            }
        }

        $segments = $email ? ['encoding' => null, 'segments' => 1] : SegmentCalculator::analyse($rendered);
        $provider = ChannelProvider::query()->where('channel', $channel)->where('is_active', true)->orderByDesc('is_default')->first();
        $user = Auth::guard('web')->user();
        $now = $this->clock->now();

        $message = Message::query()->create([
            'branch_id' => $person?->branch_id,
            'channel' => $channel,
            'idempotency_key' => $key,
            'recipient_type' => $person !== null ? 'person' : 'raw',
            'recipient_id' => $person?->id,
            'to_address' => $to ?? (string) ($input['to'] ?? ''),
            'to_address_hash' => (string) BlindIndex::of($to ?? (string) ($input['to'] ?? '-')),
            'category' => $category,
            'source_type' => $input['source_type'],
            'source_id' => $input['source_id'] ?? null,
            'subject_type' => $input['subject_type'] ?? null,
            'subject_id' => $input['subject_id'] ?? null,
            'template_key' => $input['template_key'] ?? null,
            'body_rendered' => $rendered,
            'encoding' => $segments['encoding'],
            'segments' => $segments['segments'],
            'provider_id' => $provider?->id,
            'sender_id' => $email ? null : ($settings->get('sms.default_sender_id')->stringOrNull() ?? $provider?->default_sender_id),
            'status' => $skip !== null ? 'skipped' : ($when->greaterThan($now) ? 'scheduled' : 'queued'),
            'skip_reason' => $skip,
            'scheduled_for' => $when,
            'deferred_from' => $deferredFrom,
            'batch_id' => $input['batch_id'] ?? null,
            'created_by' => $user instanceof User ? $user->id : null,
        ]);
        if ($email) {
            $this->emails->store($message, $identity, (string) $subject, $rendered, isset($input['html']) ? TemplateRenderer::render($input['html'], $context, true) : null);
        }
        MessageEvent::query()->create(['message_id' => $message->id, 'type' => $message->status, 'at' => $now, 'data' => array_filter(['skip_reason' => $skip, 'deferred_from' => $deferredFrom?->toIso8601String()])]);

        // Bulk producers dispatch once at the end instead of per message.
        if ($message->status === 'queued' && ! ($input['defer_dispatch'] ?? false)) {
            Bus::dispatch((new DispatchDueMessages)->onQueue($channel));
        }

        return $message;
    }
}
