<?php

declare(strict_types=1);

namespace App\Domain\Email\Http\Controllers;

use App\Domain\Email\Actions\CheckEmailDomain;
use App\Domain\Email\Models\EmailDomain;
use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Http\Controllers\Controller;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Sending domains with the DNS wizard and live check (spec 07 §2). */
final class EmailDomainController extends Controller
{
    public function store(Request $request, CheckEmailDomain $check): RedirectResponse
    {
        Gate::authorize('providers.manage');
        $data = $request->validate([
            'domain' => ['required', 'string', 'max:191', 'regex:/^(?!-)([a-z0-9-]{1,63}\.)+[a-z]{2,63}$/i', Rule::unique('email_domains', 'domain')->where('tenant_id', resolve(CurrentTenant::class)->id())],
            'provider_id' => ['nullable', 'string', static function (string $attr, mixed $value, Closure $fail): void {
                if ($value !== null && ! ChannelProvider::query()->whereKey($value)->where('channel', 'email')->exists()) {
                    $fail(__('Choose one of your email providers.'));
                }
            }],
        ]);
        $check->handle(EmailDomain::query()->create(['domain' => mb_strtolower($data['domain']), 'provider_id' => $data['provider_id'] ?? null]));

        return back();
    }

    public function check(EmailDomain $domain, CheckEmailDomain $check): RedirectResponse
    {
        Gate::authorize('providers.manage');
        $checked = $check->handle($domain);
        Inertia::flash('toast', $checked->verified_at !== null
            ? ['type' => 'success', 'message' => __(':domain is ready to send.', ['domain' => $checked->domain])]
            : ['type' => 'warning', 'message' => __('Some DNS records for :domain are still missing.', ['domain' => $checked->domain])]);

        return back();
    }

    public function destroy(EmailDomain $domain): RedirectResponse
    {
        Gate::authorize('providers.manage');
        $domain->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Removed.')]);

        return back();
    }
}
