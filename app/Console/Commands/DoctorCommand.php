<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Ops\Doctor\DoctorReport;
use App\Domain\Ops\Support\CronLine;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('remindwise:doctor {--json : Print the report as JSON}')]
#[Description('Check the server, configuration and background processes, and print fixes')]
final class DoctorCommand extends Command
{
    public function handle(DoctorReport $doctor): int
    {
        $report = $doctor->run();
        $failing = $report['status'] === 'failing';

        if ($this->option('json')) {
            $this->line((string) json_encode([...$report, 'php_binary' => PHP_BINARY, 'cron' => CronLine::make()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $failing ? self::FAILURE : self::SUCCESS;
        }

        $marks = ['ok' => '<fg=green>✓</>', 'warning' => '<fg=yellow>!</>', 'failing' => '<fg=red>✗</>'];
        foreach ($report['rows'] as $row) {
            $this->line(sprintf(' %s %-24s %s', $marks[$row['status']] ?? '?', $row['label'], $row['summary']));
            if ($row['status'] !== 'ok' && $row['fix'] !== null) {
                $this->line(sprintf('   %-24s <fg=gray>→ %s</>', '', $row['fix']));
            }
        }

        $this->newLine();
        $this->components->twoColumnDetail('PHP binary', PHP_BINARY);
        $this->components->twoColumnDetail('Cron line', CronLine::make());
        $this->newLine();

        if ($failing) {
            $this->components->error(__('Some checks failed. Apply the fixes above and run the doctor again.'));

            return self::FAILURE;
        }

        $report['status'] === 'warning'
            ? $this->components->warn(__('Ready, with warnings.'))
            : $this->components->info(__('Everything looks good.'));

        return self::SUCCESS;
    }
}
