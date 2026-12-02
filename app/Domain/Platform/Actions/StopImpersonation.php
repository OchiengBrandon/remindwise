<?php

declare(strict_types=1);

namespace App\Domain\Platform\Actions;

use App\Domain\Audit\Support\Audit;
use App\Domain\Platform\Models\Impersonation;
use App\Domain\Platform\Support\ImpersonationSession;
use Illuminate\Support\Facades\Auth;

final readonly class StopImpersonation
{
    public function __construct(private ImpersonationSession $session) {}

    public function handle(string $reason): void
    {
        $impersonation = $this->session->current();
        $impersonation?->end($reason);

        if ($impersonation instanceof Impersonation) {
            Audit::record('impersonation_ended', 'Impersonation ended', $impersonation->user, $impersonation->operator, extra: [
                'impersonation_id' => $impersonation->getKey(),
                'reason' => $reason,
            ], tenantId: $impersonation->tenant_id);
        }
        $this->session->forget();
        Auth::guard('web')->logout();
    }
}
