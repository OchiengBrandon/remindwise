<?php

declare(strict_types=1);

namespace App\Domain\Records\Http\Controllers;

use App\Domain\Records\Actions\ImportPeople;
use App\Domain\Records\Models\Person;
use App\Domain\Records\Support\PersonPresenter;
use App\Http\Controllers\Controller;
use App\Support\Facades\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** People import (CSV/XLSX upload) and export (CSV download). */
final class PersonTransferController extends Controller
{
    public function import(Request $request, ImportPeople $import): RedirectResponse
    {
        Gate::authorize('records.import');
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:10240']]);
        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv';

        $result = $import->handle($file->getRealPath(), $extension);
        Inertia::flash('import_result', $result);
        Inertia::flash('toast', ['type' => $result['created'] > 0 ? 'success' : 'warning', 'message' => __(':created imported, :duplicates duplicates skipped, :invalid invalid.', ['created' => $result['created'], 'duplicates' => $result['duplicates'], 'invalid' => $result['invalid']])]);

        return back();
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
