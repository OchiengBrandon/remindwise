<?php

declare(strict_types=1);

namespace App\Domain\Ops\Http\Controllers;

use App\Domain\Audit\Support\Audit;
use App\Domain\Ops\Support\FailedJobs;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Inertia\Inertia;

/** Retry / forget failed jobs from System Health; every action is audit-logged. */
final class FailedJobController extends Controller
{
    public function retry(Request $request, FailedJobs $failed, string $uuid): RedirectResponse
    {
        abort_unless($failed->exists($uuid), 404);
        Artisan::call('queue:retry', ['id' => [$uuid]]);
        Audit::record('failed_job_retried', 'Failed job queued for retry', causer: $request->user('platform'), extra: ['uuid' => $uuid]);

        return $this->done(__('Job queued for retry.'));
    }

    public function retryAll(Request $request, FailedJobs $failed): RedirectResponse
    {
        $count = $failed->count();
        Artisan::call('queue:retry', ['id' => ['all']]);
        Audit::record('failed_jobs_retried', 'All failed jobs queued for retry', causer: $request->user('platform'), extra: ['count' => $count]);

        return $this->done(__(':count jobs queued for retry.', ['count' => $count]));
    }

    public function destroy(Request $request, FailedJobs $failed, string $uuid): RedirectResponse
    {
        abort_unless($failed->exists($uuid), 404);
        Artisan::call('queue:forget', ['id' => $uuid]);
        Audit::record('failed_job_deleted', 'Failed job deleted', causer: $request->user('platform'), extra: ['uuid' => $uuid]);

        return $this->done(__('Failed job deleted.'));
    }

    public function flush(Request $request, FailedJobs $failed): RedirectResponse
    {
        $count = $failed->count();
        Artisan::call('queue:flush');
        Audit::record('failed_jobs_flushed', 'All failed jobs deleted', causer: $request->user('platform'), extra: ['count' => $count]);

        return $this->done(__(':count failed jobs deleted.', ['count' => $count]));
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
