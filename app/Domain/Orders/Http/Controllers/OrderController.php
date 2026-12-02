<?php

declare(strict_types=1);

namespace App\Domain\Orders\Http\Controllers;

use App\Domain\Orders\Actions\SaveOrder;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Support\OrderStages;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Http\Controllers\Controller;
use App\Support\Facades\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Orders Kanban (spec 19 C3.2 / C13): stages and fields come from settings. */
final class OrderController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('records.view');
        $showClosed = $request->boolean('closed');
        $closed = [...OrderStages::keys('collected'), ...OrderStages::keys('cancelled')];

        $orders = Order::query()->with('person')
            ->when(! $showClosed, fn ($q) => $q->where(fn ($w) => $w->whereNotIn('stage', $closed)->orWhere('stage_changed_at', '>=', now()->subDays(7))))
            ->orderBy('promised_date')->orderBy('created_at')->limit(500)->get()
            ->map(fn (Order $o): array => [
                'id' => $o->id, 'number' => $o->number, 'stage' => $o->stage, 'person_id' => $o->person_id,
                'person_name' => $o->person?->display_name, 'attributes' => (object) ($o->attributes ?? []),
                'promised_date' => $o->promised_date?->toDateString(), 'total_minor' => $o->total_minor, 'paid_minor' => $o->paid_minor,
                'balance_minor' => $o->balanceMinor(), 'currency' => $o->currency, 'notes' => $o->notes,
                'stage_changed_at' => $o->stage_changed_at?->toIso8601String(), 'ready_at' => $o->ready_at?->toIso8601String(),
            ])->all();

        return Inertia::render('orders/board', [
            'orders' => $orders,
            'stages' => OrderStages::all(),
            'fields' => Settings::get('orders.fields')->array(),
            'currency' => Settings::get('localisation.currency')->string(),
            'show_closed' => $showClosed,
        ]);
    }

    public function store(Request $request, SaveOrder $save): RedirectResponse
    {
        $save->handle($this->validated($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':term created.', ['term' => Settings::get('terminology.order.one')->string()])]);

        return back();
    }

    public function update(Request $request, Order $order, SaveOrder $save): RedirectResponse
    {
        $save->handle($this->validated($request), $order);

        return back();
    }

    public function stage(Request $request, Order $order, SaveOrder $save): RedirectResponse
    {
        Gate::authorize('records.edit');
        $save->move($order, $request->validate(['stage' => ['required', Rule::in(OrderStages::keys())]])['stage']);

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        Gate::authorize('records.edit');
        $tenant = resolve(CurrentTenant::class)->id();
        $fieldKeys = array_column(Settings::get('orders.fields')->array(), 'key');
        $data = $request->validate([
            'person_id' => ['required', Rule::exists('people', 'id')->where('tenant_id', $tenant)->whereNull('deleted_at')],
            'attributes' => ['nullable', 'array'],
            'attributes.*' => ['nullable', 'string', 'max:255'],
            'promised_date' => ['nullable', 'date'],
            'total_minor' => ['required', 'integer', 'min:0'],
            'paid_minor' => ['required', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $data['attributes'] = array_intersect_key($data['attributes'] ?? [], array_flip($fieldKeys));

        return $data;
    }
}
