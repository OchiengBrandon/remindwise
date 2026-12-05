<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Http\Controllers;

use App\Domain\Messaging\Actions\DeleteFailedMessages;
use App\Domain\Messaging\Actions\RetryFailedMessages;
use App\Domain\Messaging\Models\Message;
use App\Domain\Messaging\Models\MessageEvent;
use App\Domain\Messaging\Support\OutboxKick;
use App\Http\Controllers\Controller;
use App\Support\Crypto\BlindIndex;
use App\Support\Phone\PhoneNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Outbox / log (spec 08 §5.4): filters, timeline, retry failed, cancel scheduled. */
final class OutboxController extends Controller
{
    public function index(Request $request, RetryFailedMessages $retries): Response
    {
        Gate::authorize('messages.view_log');
        $f = $request->validate([
            'status' => ['nullable', 'string', 'max:20'],
            'q' => ['nullable', 'string', 'max:30'],
            'batch' => ['nullable', 'string', 'max:26'],
            'category' => ['nullable', 'string', 'max:20'],
        ]);
        $phone = PhoneNormalizer::e164($f['q'] ?? null);

        $messages = Message::query()->with('person')->where('direction', 'outbound')
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($f['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            ->when($f['batch'] ?? null, fn ($q, $b) => $q->where('batch_id', $b))
            ->when($phone !== null, fn ($q) => $q->where('to_address_hash', BlindIndex::of($phone)))->latest()
            ->paginate(50)->withQueryString()
            ->through(fn (Message $m): array => [
                'id' => $m->id, 'to' => $m->to_address, 'person_id' => $m->recipient_type === 'person' ? $m->recipient_id : null,
                'person_name' => $m->person?->display_name, 'body' => $m->body_rendered, 'status' => $m->status, 'skip_reason' => $m->skip_reason,
                'category' => $m->category, 'source_type' => $m->source_type, 'segments' => $m->segments, 'template_key' => $m->template_key,
                'scheduled_for' => $m->scheduled_for->toIso8601String(), 'submitted_at' => $m->submitted_at?->toIso8601String(),
                'delivered_at' => $m->delivered_at?->toIso8601String(), 'error' => $m->last_error_message ?? $m->last_error_code,
                'created_at' => $m->created_at?->toIso8601String(),
            ]);

        return Inertia::render('messaging/outbox', [
            'messages' => $messages,
            'filters' => ['status' => $f['status'] ?? null, 'q' => $f['q'] ?? '', 'batch' => $f['batch'] ?? null, 'category' => $f['category'] ?? null],
            'failed_total' => $retries->count(['category' => $f['category'] ?? null, 'batch' => $f['batch'] ?? null]),
            // Same messages as the list (all time, same search/category/send), so the Failed chip and
            // the Retry all failed button always agree.
            'counts' => Message::query()->where('direction', 'outbound')
                ->when($f['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
                ->when($f['batch'] ?? null, fn ($q, $b) => $q->where('batch_id', $b))
                ->when($phone !== null, fn ($q) => $q->where('to_address_hash', BlindIndex::of($phone)))
                ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function events(Message $message): JsonResponse
    {
        Gate::authorize('messages.view_log');

        return response()->json($message->events()->orderBy('at')->get()->map(fn (MessageEvent $e): array => ['type' => $e->type, 'at' => $e->at->toIso8601String(), 'data' => $e->data])->all());
    }

    public function retry(Message $message): RedirectResponse
    {
        Gate::authorize('messages.send');
        abort_unless(in_array($message->status, RetryFailedMessages::RETRYABLE, true), 422, __('Only failed messages can be retried.'));
        $message->forceFill(['status' => 'queued', 'scheduled_for' => now(), 'last_error_code' => null, 'last_error_message' => null])->save();
        MessageEvent::query()->create(['message_id' => $message->id, 'type' => 'retry', 'at' => now(), 'data' => ['manual' => true]]);
        resolve(OutboxKick::class)->now('sms');

        return back();
    }

    /** Queues every failed message that matches the log filters (category, send) again. */
    public function retryFailed(Request $request, RetryFailedMessages $retries): RedirectResponse
    {
        Gate::authorize('messages.send');
        $f = $request->validate([
            'category' => ['nullable', 'string', 'max:20'],
            'batch' => ['nullable', 'string', 'max:26'],
        ]);
        $count = $retries->handle(['category' => $f['category'] ?? null, 'batch' => $f['batch'] ?? null]);
        Inertia::flash('toast', ['type' => $count > 0 ? 'success' : 'info', 'message' => $count > 0 ? __(':count failed messages are being sent again.', ['count' => $count]) : __('There are no failed messages to retry.')]);

        return back();
    }

    /** Deletes every failed message that matches the log filters (category, send). */
    public function deleteFailed(Request $request, DeleteFailedMessages $delete): RedirectResponse
    {
        Gate::authorize('messages.delete');
        $f = $request->validate([
            'category' => ['nullable', 'string', 'max:20'],
            'batch' => ['nullable', 'string', 'max:26'],
        ]);
        $count = $delete->handle(['category' => $f['category'] ?? null, 'batch' => $f['batch'] ?? null]);
        Inertia::flash('toast', ['type' => $count > 0 ? 'success' : 'info', 'message' => $count > 0 ? __(':count failed messages deleted.', ['count' => $count]) : __('There are no failed messages to delete.')]);

        return back();
    }

    public function cancel(Message $message): RedirectResponse
    {
        Gate::authorize('messages.send');
        abort_unless(in_array($message->status, ['scheduled', 'queued'], true), 422, __('Only waiting messages can be cancelled.'));
        $message->forceFill(['status' => 'cancelled'])->save();
        MessageEvent::query()->create(['message_id' => $message->id, 'type' => 'cancelled', 'at' => now(), 'data' => null]);

        return back();
    }
}
