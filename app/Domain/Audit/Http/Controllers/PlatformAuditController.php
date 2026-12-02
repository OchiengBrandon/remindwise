<?php

declare(strict_types=1);

namespace App\Domain\Audit\Http\Controllers;

use App\Domain\Audit\Support\AuditLogQuery;
use App\Domain\Platform\Models\PlatformUser;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Platform-level audit trail (operator actions, platform sign-ins). */
final class PlatformAuditController extends Controller
{
    public function index(Request $request, AuditLogQuery $audit): Response
    {
        $filters = $request->validate([
            'causer' => ['nullable', 'string', 'max:40'],
            'subject_type' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z]+$/'],
            'event' => ['nullable', 'string', 'max:60'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        return Inertia::render('platform/audit', [
            'entries' => $audit->paginate($filters),
            'filters' => array_merge(['causer' => '', 'subject_type' => '', 'event' => '', 'from' => '', 'to' => '', 'search' => ''], array_filter($filters)),
            'subject_types' => $audit->subjectTypes(),
            'events' => $audit->events(),
            'actors' => PlatformUser::query()->orderBy('name')->get(['id', 'name'])->toArray(),
        ]);
    }
}
