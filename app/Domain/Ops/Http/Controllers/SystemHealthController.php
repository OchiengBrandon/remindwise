<?php

declare(strict_types=1);

namespace App\Domain\Ops\Http\Controllers;

use App\Domain\Ops\Support\FailedJobs;
use App\Domain\Ops\Support\HealthReport;
use App\Domain\Platform\Enums\PlatformAbility;
use App\Domain\Platform\Models\PlatformUser;
use App\Http\Controllers\Controller;
use App\Support\Runtime\RuntimeMode;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Platform System Health screen (spec 01 §6, spec 20 §5). */
final class SystemHealthController extends Controller
{
    public function __invoke(Request $request, HealthReport $report, FailedJobs $failed): Response
    {
        $filters = $request->validate([
            'queue' => ['nullable', 'string', 'in:'.implode(',', config()->array('remindwise.queues'))],
            'search' => ['nullable', 'string', 'max:200'],
        ]);
        $operator = $request->user('platform');

        return Inertia::render('platform/system/index', [
            'report' => $report->run(...),
            'failed_jobs' => fn () => $failed->paginate($filters['queue'] ?? null, $filters['search'] ?? null, 25)->withQueryString(),
            'filters' => ['queue' => $filters['queue'] ?? null, 'search' => $filters['search'] ?? null],
            'queues' => config()->array('remindwise.queues'),
            'runtime_mode' => RuntimeMode::current()->value,
            'can_manage' => $operator instanceof PlatformUser && $operator->allows(PlatformAbility::ManageHealth),
        ]);
    }
}
