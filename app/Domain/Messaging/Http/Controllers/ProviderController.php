<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Http\Controllers;

use App\Domain\Audit\Support\Audit;
use App\Domain\Live\Support\LiveStamps;
use App\Domain\Messaging\Actions\QueueMessage;
use App\Domain\Messaging\Contracts\SmsDriver;
use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Messaging\Models\Message;
use App\Domain\Messaging\Support\DriverRegistry;
use App\Domain\Messaging\Support\ProviderBalance;
use App\Http\Controllers\Controller;
use App\Support\Phone\PhoneNormalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** SMS providers (spec 06 §8): credentials, sender ID, config, test/balance, test send, DLR URL. */
final class ProviderController extends Controller
{
    public function index(DriverRegistry $drivers): Response
    {
        Gate::authorize('providers.manage');

        return Inertia::render('messaging/providers', [
            'providers' => ChannelProvider::query()->where('channel', 'sms')->orderByDesc('is_default')->orderBy('name')->get()->map(fn (ChannelProvider $p): array => [
                ...$p->only(['id', 'driver_key', 'name', 'default_sender_id', 'is_active', 'is_default', 'health_status']),
                'config' => $p->config ?? (object) [],
                'credentials_set' => array_keys(array_filter($p->credentials ?? [])),
                'last_balance' => $p->last_balance,
                'last_balance_at' => $p->last_balance_at?->toIso8601String(),
                'last_dlr_at' => $p->last_dlr_at?->toIso8601String(),
                'last_inbound_at' => $p->last_inbound_at?->toIso8601String(),
                'waits_for_reports' => $p->waitsForDeliveryReports(),
                'awaiting_reports' => $p->waitsForDeliveryReports() ? Message::query()->where('provider_id', $p->id)->where('status', 'submitted')->where('submitted_at', '<', now()->subMinutes(15))->count() : 0,
                'dlr_url' => $p->deliveryReportUrl(),
                'inbound_url' => route('webhooks.sms.inbound', ['provider' => $p->id, 'secret' => $p->dlr_secret]),
            ])->all(),
            'drivers' => array_map(fn (SmsDriver $d): array => ['key' => $d->key(), 'fields' => $d->credentialFields(), 'config' => $d->defaultConfig()], $drivers->all()),
        ]);
    }

    public function store(Request $request, DriverRegistry $drivers): RedirectResponse
    {
        $data = $this->validated($request, $drivers);
        DB::transaction(function () use ($data, $drivers): void {
            $provider = ChannelProvider::query()->create([
                ...$data,
                'channel' => 'sms',
                'credentials' => array_filter($data['credentials'] ?? []),
                'config' => $data['config'] ?? $drivers->get($data['driver_key'])->defaultConfig(),
                'dlr_secret' => Str::random(40),
            ]);
            $this->keepSingleDefault($provider);
        });

        return back();
    }

    public function update(Request $request, ChannelProvider $provider, DriverRegistry $drivers): RedirectResponse
    {
        $data = $this->validated($request, $drivers);
        DB::transaction(function () use ($data, $provider): void {
            // Blank credential fields keep the stored secret; only typed values replace it.
            $credentials = array_merge($provider->credentials ?? [], array_filter($data['credentials'] ?? [], static fn (mixed $v): bool => is_string($v) && $v !== ''));
            $provider->update([...$data, 'credentials' => $credentials, 'config' => $data['config'] ?? $provider->config]);
            $this->keepSingleDefault($provider);
        });

        return back();
    }

    public function test(ChannelProvider $provider, ProviderBalance $balance): RedirectResponse
    {
        Gate::authorize('providers.manage');
        $result = $balance->check($provider);

        Inertia::flash('toast', ['type' => $result->ok ? 'success' : 'error', 'message' => $result->ok
            ? trim($result->message.' '.($result->balance !== null ? __('Balance: :amount', ['amount' => $result->balance]) : '').' ('.$result->latencyMs.' ms)')
            : $result->message]);

        return back();
    }

    /**
     * Turns waiting for delivery reports on or off. Off: messages the provider already accepted and
     * that are still waiting are shown as sent.
     */
    public function deliveryReports(Request $request, ChannelProvider $provider): RedirectResponse
    {
        Gate::authorize('providers.manage');
        $enabled = $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        $provider->update(['config' => [...$provider->config ?? [], 'dlr_mode' => $enabled ? 'callback' : 'none']]);

        $moved = $enabled ? 0 : Message::query()->where('provider_id', $provider->id)->where('status', 'submitted')->update(['status' => 'sent', 'updated_at' => now()]);
        if ($moved > 0) {
            resolve(LiveStamps::class)->bumpTenant($provider->tenant_id, 'messages');
        }
        Audit::record('provider.delivery_reports', $enabled ? 'Waiting for delivery reports' : 'Not waiting for delivery reports', $provider, auth()->user(), extra: ['marked_sent' => $moved]);
        Inertia::flash('toast', ['type' => 'success', 'message' => $enabled
            ? __('Messages will wait for delivery reports.')
            : __('Messages accepted by the provider now show as Sent (:count updated).', ['count' => $moved])]);

        return back();
    }

    public function sendTest(Request $request, ChannelProvider $provider, QueueMessage $queue): RedirectResponse
    {
        Gate::authorize('providers.manage');
        $data = $request->validate(['to' => ['required', 'string', 'max:20'], 'text' => ['required', 'string', 'max:480']]);
        abort_if(PhoneNormalizer::e164($data['to']) === null, 422, __('Enter a valid phone number.'));

        $message = $queue->handle(['to' => $data['to'], 'body' => $data['text'], 'category' => 'transactional', 'source_type' => 'system', 'source_id' => $provider->id]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Test message queued (:status).', ['status' => $message->status])]);

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, DriverRegistry $drivers): array
    {
        Gate::authorize('providers.manage');

        return $request->validate([
            'driver_key' => ['required', Rule::in(array_map(fn (SmsDriver $d): string => $d->key(), $drivers->all()))],
            'name' => ['required', 'string', 'max:100'],
            'default_sender_id' => ['nullable', 'string', 'max:11', 'regex:/^[A-Za-z0-9 ._-]+$/'],
            'credentials' => ['nullable', 'array'],
            'credentials.*' => ['nullable', 'string', 'max:500'],
            'config' => ['nullable', 'array'],
            'is_active' => ['required', 'boolean'],
            'is_default' => ['required', 'boolean'],
        ]);
    }

    private function keepSingleDefault(ChannelProvider $provider): void
    {
        if ($provider->is_default) {
            ChannelProvider::query()->where('channel', 'sms')->whereKeyNot($provider->id)->update(['is_default' => false]);
        }
    }
}
