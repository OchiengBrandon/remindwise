<?php

declare(strict_types=1);

namespace App\Domain\Email\Http\Controllers;

use App\Domain\Email\Actions\SaveEmailProvider;
use App\Domain\Email\Http\Requests\EmailProviderRequest;
use App\Domain\Email\Support\EmailDispatcher;
use App\Domain\Email\Support\EmailDriverRegistry;
use App\Domain\Email\Support\EmailSetupPresenter;
use App\Domain\Messaging\Actions\QueueMessage;
use App\Domain\Messaging\Models\ChannelProvider;
use App\Http\Controllers\Controller;
use App\Support\Clock\Clock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Email setup page and email providers (spec 07 §1, §9): credentials, test connection, test send. */
final class EmailProviderController extends Controller
{
    public function index(EmailSetupPresenter $presenter): Response
    {
        Gate::authorize('providers.manage');

        return Inertia::render('messaging/email', $presenter->props());
    }

    public function store(EmailProviderRequest $request, SaveEmailProvider $save): RedirectResponse
    {
        $save->handle(null, $request->payload());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Saved.')]);

        return back();
    }

    public function update(EmailProviderRequest $request, ChannelProvider $provider, SaveEmailProvider $save): RedirectResponse
    {
        abort_unless($provider->channel === 'email', 404);
        $save->handle($provider, $request->payload());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Saved.')]);

        return back();
    }

    public function destroy(ChannelProvider $provider): RedirectResponse
    {
        Gate::authorize('providers.manage');
        abort_unless($provider->channel === 'email', 404);
        $provider->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Removed.')]);

        return back();
    }

    public function test(ChannelProvider $provider, EmailDriverRegistry $drivers, Clock $clock): RedirectResponse
    {
        Gate::authorize('providers.manage');
        abort_unless($provider->channel === 'email', 404);
        $result = $drivers->get($provider->driver_key)->test($provider);
        $provider->forceFill(['health_status' => $result->ok ? 'healthy' : 'down', 'health_checked_at' => $clock->now()])->save();
        Inertia::flash('toast', ['type' => $result->ok ? 'success' : 'error', 'message' => $result->ok ? "{$result->message} ({$result->latencyMs} ms)" : $result->message]);

        return back();
    }

    public function sendTest(Request $request, ChannelProvider $provider, QueueMessage $queue, EmailDispatcher $dispatcher): RedirectResponse
    {
        Gate::authorize('providers.manage');
        abort_unless($provider->channel === 'email', 404);
        $data = $request->validate(['to' => ['required', 'email', 'max:191'], 'subject' => ['required', 'string', 'max:200'], 'text' => ['required', 'string', 'max:5000']]);

        $message = $queue->handle(['channel' => 'email', 'to' => $data['to'], 'subject' => $data['subject'], 'body' => $data['text'], 'category' => 'transactional', 'source_type' => 'system', 'source_id' => $provider->id, 'defer_dispatch' => true]);
        $message->forceFill(['provider_id' => $provider->id])->save();
        $sent = $message->status === 'queued' && $dispatcher->sendNow($message);
        $message->refresh();
        Inertia::flash('toast', $sent
            ? ['type' => 'success', 'message' => __('Test email sent to :to.', ['to' => $data['to']])]
            : ['type' => 'error', 'message' => __('The test email was not sent: :reason', ['reason' => $message->last_error_message ?? __('skip.'.$message->skip_reason, ['count' => 1])])]);

        return back();
    }
}
