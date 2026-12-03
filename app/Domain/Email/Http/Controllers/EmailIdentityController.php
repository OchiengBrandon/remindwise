<?php

declare(strict_types=1);

namespace App\Domain\Email\Http\Controllers;

use App\Domain\Email\Actions\SaveEmailIdentity;
use App\Domain\Email\Http\Requests\EmailIdentityRequest;
use App\Domain\Email\Models\EmailIdentity;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/** Sender identities: the From names and addresses the workspace sends as (spec 07 §2). */
final class EmailIdentityController extends Controller
{
    public function store(EmailIdentityRequest $request, SaveEmailIdentity $save): RedirectResponse
    {
        $save->handle(null, $request->payload());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Saved.')]);

        return back();
    }

    public function update(EmailIdentityRequest $request, EmailIdentity $identity, SaveEmailIdentity $save): RedirectResponse
    {
        $save->handle($identity, $request->payload());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Saved.')]);

        return back();
    }

    public function destroy(EmailIdentity $identity): RedirectResponse
    {
        Gate::authorize('providers.manage');
        $identity->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Removed.')]);

        return back();
    }
}
