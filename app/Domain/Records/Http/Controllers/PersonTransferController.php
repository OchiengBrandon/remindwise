<?php

declare(strict_types=1);

namespace App\Domain\Records\Http\Controllers;

use App\Domain\Records\Actions\ImportPeople;
use App\Domain\Records\Actions\SaveGroup;
use App\Domain\Records\Models\Group;
use App\Domain\Records\Models\Person;
use App\Domain\Records\Support\PersonPresenter;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Facades\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** People import (CSV/XLSX upload) and export (CSV download). */
final class PersonTransferController extends Controller
{
    public function import(Request $request, ImportPeople $import, SaveGroup $saveGroup): RedirectResponse
    {
        Gate::authorize('records.import');
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:10240'],
            'group' => ['nullable', 'string', 'max:120'],
        ]);
        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv';
        $user = $request->user() instanceof User ? $request->user() : null;
        $group = $this->group(trim($request->string('group')->toString()), $saveGroup, $user);

        // Large sheets are processed in one request: do not let the default time limit cut them short.
        set_time_limit(0);
        $result = $import->handle($file->getRealPath(), $extension, $group, $user);
        Inertia::flash('import_result', [...$result, 'group' => $group?->name]);
        $message = __(':created imported, :duplicates duplicates skipped, :invalid invalid.', ['created' => $result['created'], 'duplicates' => $result['duplicates'], 'invalid' => $result['invalid']]);
        if ($group instanceof Group) {
            $message .= ' '.__(':grouped added to the group ":group".', ['grouped' => $result['grouped'], 'group' => $group->name]);
        }
        Inertia::flash('toast', ['type' => $result['created'] > 0 ? 'success' : 'warning', 'message' => $message]);

        return back();
    }

    /** The static group to fill: found by name (case-insensitive) or created on the fly. */
    private function group(string $name, SaveGroup $saveGroup, ?User $user): ?Group
    {
        if ($name === '') {
            return null;
        }

        Gate::authorize('records.edit');
        $group = Group::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();
        if (! $group instanceof Group) {
            return $saveGroup->handle(['name' => $name, 'type' => Group::STATIC], null, $user);
        }
        if ($group->isDynamic()) {
            throw ValidationException::withMessages(['group' => __('":name" is a dynamic group; choose a static group.', ['name' => $group->name])]);
        }

        return $group;
    }

    public function export(): StreamedResponse
    {
        Gate::authorize('records.export');
        $name = str(Settings::get('terminology.person.other')->string())->slug().'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(static function (): void {
            $writer = SimpleExcelWriter::streamDownload('php://output', 'csv');
            Person::query()->orderBy('number')->chunk(500, static function ($people) use ($writer): void {
                foreach ($people as $p) {
                    $row = PersonPresenter::row($p);
                    $writer->addRow([
                        'number' => $row['number'], 'name' => $row['display_name'], 'phone' => $row['phone'],
                        'gender' => $row['gender'], 'date_of_birth' => $row['date_of_birth'], 'email' => $p->email,
                        'last_visit' => $row['last_visit_at'], 'next_appointment' => $row['next_appointment_at'], 'recall_due' => $row['recall_due_at'],
                    ]);
                }
            });
            $writer->close();
        }, $name, ['Content-Type' => 'text/csv']);
    }
}
