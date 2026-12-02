<?php

declare(strict_types=1);

namespace App\Domain\Platform\Support;

use App\Domain\Platform\Models\Impersonation;
use Illuminate\Contracts\Session\Session;

/** The impersonation bound to the current browser session, if any. */
final class ImpersonationSession
{
    public const string KEY = 'impersonation.id';

    private ?Impersonation $resolved = null;

    private bool $loaded = false;

    public function __construct(private readonly Session $session) {}

    public function start(Impersonation $impersonation): void
    {
        $this->session->put(self::KEY, $impersonation->getKey());
        $this->resolved = $impersonation;
        $this->loaded = true;
    }

    public function current(): ?Impersonation
    {
        if (! $this->loaded) {
            $id = $this->session->get(self::KEY);
            $this->resolved = is_string($id) ? Impersonation::query()->with(['operator:id,name', 'user:id,name,email'])->find($id) : null;
            $this->loaded = true;
        }

        return $this->resolved;
    }

    public function active(): bool
    {
        return $this->session->has(self::KEY);
    }

    public function forget(): void
    {
        $this->session->forget(self::KEY);
        $this->resolved = null;
        $this->loaded = true;
    }
}
