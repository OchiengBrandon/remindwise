<?php

declare(strict_types=1);

namespace App\Domain\Ops\Checks;

use App\Domain\Ops\Contracts\HealthCheck;
use App\Domain\Ops\Contracts\OpsSettings;
use App\Domain\Ops\Support\HealthResult;

/** Writable storage, public storage link and free disk space. */
final readonly class StorageCheck implements HealthCheck
{
    public function __construct(private OpsSettings $settings) {}

    public function key(): string
    {
        return 'storage';
    }

    public function label(): string
    {
        return __('Storage');
    }

    public function run(): HealthResult
    {
        $path = storage_path();
        $free = @disk_free_space($path);
        $total = @disk_total_space($path);
        $freePercent = $free !== false && $total !== false && $total > 0 ? round($free / $total * 100, 1) : null;
        $meta = [
            'writable' => is_writable(storage_path('framework')) && is_writable(storage_path('logs')),
            'storage_link' => is_link(public_path('storage')) || is_dir(public_path('storage')),
            'free_percent' => $freePercent,
            'free_bytes' => $free === false ? null : (int) $free,
        ];

        if (! $meta['writable']) {
            return HealthResult::failing(__('The storage directory is not writable.'), $meta);
        }

        if ($freePercent !== null && $freePercent < $this->settings->diskFreeWarningPercent()) {
            return HealthResult::warning(__('Only :percent% disk space left.', ['percent' => $freePercent]), $meta);
        }

        if (! $meta['storage_link']) {
            return HealthResult::warning(__('The public storage link is missing. Run php artisan storage:link.'), $meta);
        }

        return HealthResult::ok(__('Writable, :percent% disk free.', ['percent' => $freePercent ?? 0]), $meta);
    }
}
