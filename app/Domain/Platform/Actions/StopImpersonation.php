<?php

declare(strict_types=1);

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Support\ImpersonationSession;
use Illuminate\Support\Facades\Auth;

final readonly class StopImpersonation
{
    public function __construct(private ImpersonationSession $session) {}

    public function handle(string $reason): void
    {
        $this->session->current()?->end($reason);
        $this->session->forget();
        Auth::guard('web')->logout();
    }
}
