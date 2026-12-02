<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Http\Controllers;

use App\Domain\Identity\Models\Membership;
use App\Domain\Messaging\Actions\ReplyToConversation;
use App\Domain\Messaging\Models\Conversation;
use App\Domain\Messaging\Models\Message;
use App\Domain\Messaging\Models\SmsTemplate;
use App\Domain\Records\Models\Person;
use App\Domain\Scheduling\Models\Appointment;
use App\Domain\Scheduling\Support\StatusPipeline;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Clock\Clock;
use App\Support\Crypto\BlindIndex;
use App\Support\Facades\Settings;
use App\Support\Phone\PhoneNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Inbox (spec 08 §5.5): conversations, thread with person card, reply, assign, snooze, resolve. */
final class InboxController extends Controller
{
    private const array FILTERS = ['open', 'unread', 'mine', 'unknown', 'resolved', 'all'];

    public function index(Request $request, Clock $clock): Response
    {
        Gate::authorize('inbox.manage');
        $f = $request->validate([
            'filter' => ['nullable', Rule::in(self::FILTERS)],
            'q' => ['nullable', 'string', 'max:60'],
            'c' => ['nullable', 'string', 'max:26'],
        ]);
        $filter = $f['filter'] ?? 'open';
        $now = $clock->now();

        $conversations = $this->filtered(Conversation::query()->with('person'), $filter, $request, $now)
            ->when($f['q'] ?? null, function (Builder $q, string $term): void {
                $phone = PhoneNormalizer::e164($term);
                $q->where(fn (Builder $w) => $w
                    ->whereIn('party_id', Person::query()->where('display_name', 'like', '%'.$term.'%')->select('id'))
                    ->when($phone !== null, fn (Builder $p) => $p->orWhere('address_hash', BlindIndex::of($phone))));
            })
            ->latest('last_message_at')->paginate(30)->withQueryString()
            ->through(fn (Conversation $c): array => $this->row($c));

        $selected = isset($f['c']) ? Conversation::query()->with(['person', 'assignee'])->find($f['c']) : null;
        if ($selected instanceof Conversation) {
            // Link a number that was unknown when the reply came in (e.g. added as a person since).
            if ($selected->party_id === null) {
                $person = Person::query()->where('phone_primary_hash', $selected->address_hash)->first();
                if ($person instanceof Person) {
                    $selected->forceFill(['party_type' => 'person', 'party_id' => $person->id])->setRelation('person', $person);
                }
            }
            $selected->forceFill(['unread_count' => 0])->save();
        }

        return Inertia::render('messaging/inbox', [
            'conversations' => $conversations,
            'filter' => $filter,
            'q' => $f['q'] ?? '',
            'counts' => [
                'open' => $this->filtered(Conversation::query(), 'open', $request, $now)->count(),
                'unread' => $this->filtered(Conversation::query(), 'unread', $request, $now)->count(),
                'mine' => $this->filtered(Conversation::query(), 'mine', $request, $now)->count(),
            ],
            'selected' => $selected instanceof Conversation ? $this->detail($selected, $now) : null,
            'templates' => SmsTemplate::query()->where('is_active', true)->orderBy('name')->get(['key', 'name'])->unique('key')->values()->all(),
            'members' => Membership::query()->with('user:id,name')->get()
                ->filter(fn (Membership $m): bool => $m->user !== null)
                ->map(fn (Membership $m): array => ['id' => (string) $m->user_id, 'name' => (string) $m->user?->name])->values()->all(),
            'max_segments' => Settings::get('sms.max_segments')->int(),
        ]);
    }

    public function reply(Request $request, Conversation $conversation, ReplyToConversation $reply): RedirectResponse
    {
        Gate::authorize('inbox.manage');
        Gate::authorize('messages.send');
        $data = $request->validate([
            'body' => ['nullable', 'required_without:template_key', 'string', 'max:1000'],
            'template_key' => ['nullable', 'required_without:body', 'string', 'max:60'],
        ]);
        $message = $reply->handle($conversation, $data['body'] ?? null, $data['template_key'] ?? null, $this->user($request));
        if ($message->status === 'skipped') {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Not sent: the number is invalid, opted out, or the message is empty.')]);
        }

        return back();
    }

    public function update(Request $request, Conversation $conversation, Clock $clock): RedirectResponse
    {
        Gate::authorize('inbox.manage');
        $data = $request->validate([
            'status' => ['sometimes', Rule::in([Conversation::OPEN, Conversation::RESOLVED, Conversation::SNOOZED])],
            'snoozed_until' => ['required_if:status,'.Conversation::SNOOZED, 'nullable', 'date', 'after:now'],
            'assigned_user_id' => ['sometimes', 'nullable', 'string', Rule::in(Membership::query()->pluck('user_id')->map(strval(...))->all())],
        ]);
        if (array_key_exists('status', $data)) {
            $conversation->status = $data['status'];
            $conversation->snoozed_until = $data['status'] === Conversation::SNOOZED ? $clock->now()->parse((string) $data['snoozed_until']) : null;
            if ($data['status'] === Conversation::RESOLVED) {
                $conversation->unread_count = 0;
            }
        }
        if (array_key_exists('assigned_user_id', $data)) {
            $conversation->assigned_user_id = $data['assigned_user_id'];
        }
        $conversation->save();

        return back();
    }

    /**
     * @param  Builder<Conversation>  $query
     * @return Builder<Conversation>
     */
    private function filtered(Builder $query, string $filter, Request $request, CarbonImmutable $now): Builder
    {
        // A snoozed conversation whose time has come counts as open again.
        $open = fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('status', Conversation::OPEN)
            ->orWhere(fn (Builder $s) => $s->where('status', Conversation::SNOOZED)->where('snoozed_until', '<=', $now)));

        return match ($filter) {
            'open' => $open($query),
            'unread' => $query->where('unread_count', '>', 0),
            'mine' => $open($query)->where('assigned_user_id', $this->user($request)->id),
            'unknown' => $query->whereNull('party_id'),
            'resolved' => $query->where('status', Conversation::RESOLVED),
            default => $query,
        };
    }

    /** @return array<string, mixed> */
    private function row(Conversation $c): array
    {
        $last = $c->messages()->latest()->first(['body_rendered', 'direction', 'created_at']);

        return [
            'id' => $c->id,
            'name' => $c->person?->display_name,
            'address' => $c->address,
            'status' => $c->status,
            'unread' => $c->unread_count,
            'labels' => $c->labels ?? [],
            'last_message_at' => $c->last_message_at?->toIso8601String(),
            'preview' => $last instanceof Message ? mb_substr($last->body_rendered, 0, 120) : null,
            'preview_direction' => $last?->direction,
        ];
    }

    /** @return array<string, mixed> */
    private function detail(Conversation $c, CarbonImmutable $now): array
    {
        $person = $c->person;
        $next = $person instanceof Person ? Appointment::query()->with('type')->where('person_id', $person->id)
            ->whereIn('status', StatusPipeline::keys('open'))->where('starts_at', '>=', $now)->oldest('starts_at')->first() : null;

        return [
            ...$this->row($c),
            'assigned_user_id' => $c->assigned_user_id,
            'snoozed_until' => $c->snoozed_until?->toIso8601String(),
            'person' => $person instanceof Person ? [
                'id' => $person->id,
                'number' => $person->number,
                'name' => $person->display_name,
                'phone' => $person->phone_primary,
                'next_appointment' => $next instanceof Appointment ? [
                    'starts_at' => $next->starts_at->toIso8601String(),
                    'type' => $next->type?->label(app()->getLocale()),
                    'status' => $next->status,
                    'confirmation_status' => $next->confirmation_status,
                ] : null,
            ] : null,
            'messages' => $c->messages()->latest()->limit(100)->get()->reverse()->values()
                ->map(fn (Message $m): array => [
                    'id' => $m->id,
                    'direction' => $m->direction,
                    'body' => $m->body_rendered,
                    'status' => $m->status,
                    'at' => $m->created_at?->toIso8601String(),
                ])->all(),
        ];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
