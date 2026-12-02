<?php

declare(strict_types=1);

namespace App\Domain\Ops\Checks;

use App\Domain\Ops\Contracts\HealthCheck;
use App\Domain\Ops\Support\HealthResult;
use Illuminate\Support\Facades\DB;
use Throwable;

final class DatabaseCheck implements HealthCheck
{
    public function key(): string
    {
        return 'database';
    }

    public function label(): string
    {
        return __('Database');
    }

    public function run(): HealthResult
    {
        $connection = DB::connection();
        $started = hrtime(true);

        try {
            $connection->select('select 1');
        } catch (Throwable $e) {
            return HealthResult::failing(__('The database is unreachable.'), ['error' => $e->getMessage()]);
        }

        $latency = round((hrtime(true) - $started) / 1e6, 1);

        return HealthResult::ok(__('Connected (:ms ms).', ['ms' => $latency]), [
            'driver' => $connection->getDriverName(),
            'version' => $connection->getServerVersion(),
            'latency_ms' => $latency,
        ]);
    }
}
