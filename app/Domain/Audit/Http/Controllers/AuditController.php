<?php

declare(strict_types=1);

namespace App\Domain\Audit\Http\Controllers;

use App\Domain\Audit\Support\AuditLogQuery;
use App\Domain\Identity\Models\Membership;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Tenant audit viewer with filters and JSON diff (spec 01 §7). */
final class AuditController extends Controller
{
    public function index(Request $request, AuditLogQuery $audit, CurrentTenant $current): Response
    {
        Gate::authorize('audit.view');

        $filters = $request->validate([
            'causer' => ['nullable', 'string', 'max:40'],
            'subject_type' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z]+$/'],
            'event' => ['nullable', 'string', 'max:60'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        return Inertia::render('audit/index', [
            'entries' => $audit->paginate($filters, timezone: $current->timezone()),
            'filters' => array_merge(['causer' => '', 'subject_type' => '', 'event' => '', 'from' => '', 'to' => '', 'search' => ''], array_filter($filters)),
            'subject_types' => $audit->subjectTypes(),
            'events' => $audit->events(),
            'actors' => Membership::query()->with('user:id,name')->get()
                ->filter(static fn (Membership $m): bool => $m->user !== null)
                ->map(static fn (Membership $m): array => ['id' => $m->user_id, 'name' => $m->user?->name])
                ->sortBy('name')->values()->all(),
        ]);
    }
}
