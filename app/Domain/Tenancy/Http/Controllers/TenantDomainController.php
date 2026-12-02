<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Http\Controllers;

use App\Domain\Tenancy\Actions\VerifyTenantDomain;
use App\Domain\Tenancy\Http\Requests\TenantDomainRequest;
use App\Domain\Tenancy\Models\TenantDomain;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Custom domains: add, DNS TXT verification, primary, remove (spec 01 §4.3). */
final class TenantDomainController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('settings.manage');
        $record = VerifyTenantDomain::recordConfig();

        return Inertia::render('domains/index', [
            'domains' => TenantDomain::query()->orderByDesc('is_primary')->orderBy('domain')->get()->map(static fn (TenantDomain $d): array => [
                'id' => $d->id,
                'domain' => $d->domain,
                'is_primary' => $d->is_primary,
                'verified_at' => $d->verified_at?->toIso8601String(),
                'last_checked_at' => $d->last_checked_at?->toIso8601String(),
                'txt_name' => $d->txtRecordName($record['host_prefix']),
                'txt_value' => $d->txtRecordValue($record['value_prefix']),
            ])->all(),
            'cname_target' => parse_url(config()->string('app.url'), PHP_URL_HOST),
        ]);
    }

    public function store(TenantDomainRequest $request): RedirectResponse
    {
        TenantDomain::query()->create(['domain' => $request->validated('domain'), 'is_primary' => false]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Domain added. Create the DNS records, then verify.')]);

        return to_route('domains.index');
    }

    public function verify(TenantDomain $domain, VerifyTenantDomain $verify): RedirectResponse
    {
        Gate::authorize('settings.manage');

        if (! $verify->handle($domain)) {
            throw ValidationException::withMessages(['domain' => __('The TXT record was not found yet. DNS changes can take up to a few hours.')]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':domain is verified.', ['domain' => $domain->domain])]);

        return to_route('domains.index');
    }

    public function primary(TenantDomain $domain): RedirectResponse
    {
        Gate::authorize('settings.manage');

        if (! $domain->isVerified()) {
            throw ValidationException::withMessages(['domain' => __('Verify the domain before making it primary.')]);
        }

        DB::transaction(static function () use ($domain): void {
            TenantDomain::query()->whereKeyNot($domain->id)->where('is_primary', true)->update(['is_primary' => false]);
            $domain->update(['is_primary' => true]);
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':domain is now the primary domain.', ['domain' => $domain->domain])]);

        return to_route('domains.index');
    }

    public function destroy(TenantDomain $domain): RedirectResponse
    {
        Gate::authorize('settings.manage');
        $domain->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Domain removed.')]);

        return to_route('domains.index');
    }
}
