<?php

declare(strict_types=1);

namespace App\Domain\Records\Http\Controllers;

use App\Domain\Records\Models\Person;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Typeahead for pickers (booking, quick send): name, number or exact phone. */
final class PersonLookupController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        Gate::authorize('records.view');
        $q = (string) $request->validate(['q' => ['nullable', 'string', 'max:100']])['q'];

        return response()->json(PersonController::search(Person::query(), $q)->orderBy('display_name')->limit(15)->get()
            ->map(fn (Person $p): array => ['id' => $p->id, 'name' => $p->display_name, 'number' => $p->number, 'phone' => $p->phone_primary])->all());
    }
}
