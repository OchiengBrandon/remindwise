<?php

declare(strict_types=1);

namespace App\Support\Runtime;

/** How the frontend `useLive()` hook receives updates (spec 23 §7). */
enum LiveTransport: string
{
    case Reverb = 'reverb';
    case Polling = 'polling';
}
