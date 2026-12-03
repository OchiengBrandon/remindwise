<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Contracts;

use App\Domain\Integrations\Models\IntegrationConnection;

/** A chat tool that can receive staff alerts (spec 13 §2.8). */
interface StaffAlertChannel extends IntegrationConnector
{
    public function post(IntegrationConnection $connection, string $title, ?string $body = null, ?string $url = null): void;
}
