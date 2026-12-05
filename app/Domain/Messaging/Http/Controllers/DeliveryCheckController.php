<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Http\Controllers;

use App\Domain\Audit\Support\Audit;
use App\Domain\Messaging\Actions\SendBulk;
use App\Domain\Messaging\Models\Message;
use App\Domain\Messaging\Support\DeliveryCheck;
use App\Domain\Messaging\Support\MessageContext;
use App\Http\Controllers\Controller;
use App\Support\Facades\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** "Not received": pick a send, see who never got it, send it to them again or download the list. */
final class DeliveryCheckController extends Controller
{
    public function index(Request $request, DeliveryCheck $check): Response
    {
        Gate::authorize('messages.view_log');
        $sends = $check->sends();
        $batch = $request->string('batch')->toString() ?: ($sends[0]['batch'] ?? null);

        return Inertia::render('messaging/not-received', [
            'sends' => $sends,
            'variables' => collect(Arr::dot(Arr::only(MessageContext::sample(), ['person', 'business', 'reply_keywords'])))
                ->filter(fn (mixed $v): bool => is_scalar($v))
                ->map(fn (mixed $v, string $k): array => ['path' => $k, 'sample' => (string) $v])->values()->all(),
            'max_segments' => Settings::get('sms.max_segments')->int(),
            'batch' => $batch,
            'missing' => $batch === null ? [] : $check->missing($batch)->map(fn (Message $m): array => [
                'id' => $m->id, 'person_id' => $m->recipient_type === 'person' ? $m->recipient_id : null,
                'name' => $m->person?->display_name, 'to' => $m->to_address, 'status' => $m->status,
                'error' => $m->last_error_message ?? $m->last_error_code ?? $m->skip_reason,
            ])->values()->all(),
        ]);
    }

    /**
     * Sends the (possibly edited) message as a new send to everyone in the list. Consent and opt-outs
     * are checked again, as for any send.
     */
    public function resend(Request $request, DeliveryCheck $check, SendBulk $bulk): RedirectResponse
    {
        Gate::authorize('messages.send_bulk');
        $data = $request->validate([
            'batch' => ['required', 'string', 'max:26'],
            'body' => ['required', 'string', 'max:1000'],
        ]);

        $missing = $check->missing($data['batch']);
        abort_if($missing->isEmpty(), 422, __('Everyone got this message.'));
        $people = $missing->filter(fn (Message $m): bool => $m->recipient_type === 'person' && $m->recipient_id !== null);
        $numbers = $missing->reject(fn (Message $m): bool => $people->contains($m))->pluck('to_address');

        $result = $bulk->send([
            'audience' => 'selected', 'person_ids' => array_values($people->pluck('recipient_id')->map(strval(...))->unique()->all()),
            'numbers' => array_values($numbers->map(strval(...))->all()), 'category' => (string) $missing->firstOrFail()->category,
            'body' => $data['body'], 'template_key' => null, 'scheduled_for' => null, 'resend_of' => $data['batch'],
        ]);
        Audit::record('messages.resent', 'Send repeated for people who did not get it', null, auth()->user(), extra: ['batch' => $data['batch'], 'new_batch' => $result['batch_id'], 'count' => $result['queued'], 'edited' => $data['body'] !== $missing->firstOrFail()->body_rendered]);
        Inertia::flash('toast', ['type' => $result['queued'] > 0 ? 'success' : 'warning', 'message' => $result['queued'] > 0
            ? __('Sending again to :count people.', ['count' => $result['queued']])
            : __('Nobody in this list can be sent to again.')]);

        return back();
    }

    public function export(Request $request, DeliveryCheck $check): StreamedResponse
    {
        Gate::authorize('messages.view_log');
        $batch = $request->validate(['batch' => ['required', 'string', 'max:26']])['batch'];
        $missing = $check->missing($batch);

        return response()->streamDownload(static function () use ($missing): void {
            $writer = SimpleExcelWriter::streamDownload('php://output', 'csv');
            foreach ($missing as $m) {
                $writer->addRow([
                    'name' => $m->person?->display_name, 'phone' => $m->to_address, 'status' => __('message.'.$m->status),
                    'error' => $m->last_error_message ?? $m->last_error_code ?? $m->skip_reason,
                ]);
            }
            $writer->close();
        }, 'not-received-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }
}
