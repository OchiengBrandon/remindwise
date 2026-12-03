<?php

declare(strict_types=1);

namespace App\Domain\Records\Http\Controllers;

use App\Domain\Messaging\Models\Message;
use App\Domain\Orders\Models\Order;
use App\Domain\Records\Actions\SavePerson;
use App\Domain\Records\Http\Requests\PersonRequest;
use App\Domain\Records\Models\Group;
use App\Domain\Records\Models\GroupMember;
use App\Domain\Records\Models\Person;
use App\Domain\Records\Support\ConsentLedger;
use App\Domain\Records\Support\PersonPresenter;
use App\Domain\Scheduling\Models\Appointment;
use App\Http\Controllers\Controller;
use App\Support\Crypto\BlindIndex;
use App\Support\Facades\Settings;
use App\Support\Phone\PhoneNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** People list, profile and CRUD (spec 04 §1, §7). */
final class PersonController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('records.view');
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'filter' => ['nullable', 'in:recall_due,no_upcoming,opted_out'],
        ]);

        $people = self::search(Person::query(), $filters['q'] ?? null)
            ->when(($filters['filter'] ?? null) === 'recall_due', fn (Builder $q) => $q->whereNotNull('recall_due_at')->where('recall_due_at', '<=', now()->addDays(30)->toDateString()))
            ->when(($filters['filter'] ?? null) === 'no_upcoming', fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereNull('next_appointment_at')->orWhere('next_appointment_at', '<', now())))
            ->orderBy('display_name')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Person $p): array => PersonPresenter::row($p));

        return Inertia::render('people/index', [
            'people' => $people,
            'filters' => ['q' => $filters['q'] ?? '', 'filter' => $filters['filter'] ?? null],
            'form' => PersonPresenter::formOptions(),
        ]);
    }

    public function store(PersonRequest $request, SavePerson $save): RedirectResponse
    {
        $person = $save->handle($request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name added.', ['name' => $person->display_name])]);

        return to_route('people.show', ['person' => $person->id]);
    }

    public function show(Person $person, ConsentLedger $consent): Response
    {
        Gate::authorize('records.view');
        $memberOf = GroupMember::query()->where('member_type', Group::MEMBER_PERSON)->where('member_id', $person->id)->pluck('group_id')->all();

        return Inertia::render('people/show', [
            'person' => PersonPresenter::detail($person),
            'consent' => $consent->summary($person, 'sms'),
            'appointments' => Appointment::query()->with('type')->where('person_id', $person->id)->latest('starts_at')->limit(50)->get()
                ->map(fn (Appointment $a): array => [
                    'id' => $a->id, 'starts_at' => $a->starts_at->toIso8601String(), 'status' => $a->status,
                    'type' => $a->type?->label(app()->getLocale()),
                ])->all(),
            'orders' => Order::query()->where('person_id', $person->id)->latest()->limit(50)->get()
                ->map(fn (Order $o): array => ['id' => $o->id, 'number' => $o->number, 'stage' => $o->stage, 'balance_minor' => $o->balanceMinor(), 'currency' => $o->currency, 'created_at' => $o->created_at?->toIso8601String()])->all(),
            'messages' => Message::query()->where('recipient_type', 'person')->where('recipient_id', $person->id)->latest()->limit(50)->get()
                ->map(fn (Message $m): array => ['id' => $m->id, 'body' => $m->body_rendered, 'status' => $m->status, 'created_at' => $m->created_at?->toIso8601String()])->all(),
            'form' => PersonPresenter::formOptions(),
            'groups' => Group::query()->active()->where('type', Group::STATIC)->orderBy('name')->get(['id', 'name', 'color'])
                ->map(fn (Group $g): array => [...$g->only(['id', 'name', 'color']), 'member' => in_array($g->id, $memberOf, true)])->all(),
            'labels' => [
                'status' => array_map(__(...), array_column(Settings::get('scheduling.statuses')->array(), 'label', 'key')),
                'stage' => array_map(__(...), array_column(Settings::get('orders.stages')->array(), 'label', 'key')),
            ],
        ]);
    }

    public function update(PersonRequest $request, Person $person, SavePerson $save): RedirectResponse
    {
        $save->handle($request->validated(), $person);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Saved.')]);

        return back();
    }

    public function destroy(Person $person): RedirectResponse
    {
        Gate::authorize('records.delete');
        $person->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name deleted.', ['name' => $person->display_name])]);

        return to_route('people.index');
    }

    public function consent(Request $request, Person $person, ConsentLedger $ledger): RedirectResponse
    {
        Gate::authorize('records.edit');
        $data = $request->validate([
            'category' => ['required', 'string', 'in:'.implode(',', array_keys(Settings::get('privacy.consent.defaults')->array()))],
            'granted' => ['required', 'boolean'],
            'channel' => ['sometimes', 'string', 'in:sms,email'],
        ]);
        $ledger->record($person, $data['channel'] ?? 'sms', $data['category'], $data['granted'], 'verbal_staff');
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Consent updated.')]);

        return back();
    }

    /**
     * Name / number search, or exact phone match through the blind index.
     *
     * @param  Builder<Person>  $query
     * @return Builder<Person>
     */
    public static function search(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        $phone = PhoneNormalizer::e164($term);

        return $query->where(fn (Builder $w) => $w
            ->where('display_name', 'like', '%'.$term.'%')
            ->orWhere('number', 'like', '%'.$term.'%')
            ->when($phone !== null, fn (Builder $p) => $p->orWhere('phone_primary_hash', BlindIndex::of($phone))));
    }
}
