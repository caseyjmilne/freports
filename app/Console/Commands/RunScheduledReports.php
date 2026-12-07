<?php

namespace App\Console\Commands;

use App\Models\Report;
use App\Services\ReportRunner;
use Illuminate\Console\Command;

class RunScheduledReports extends Command
{
    /**
     * @var string
     */
    protected $signature = 'reports:run-scheduled
        {--force : Run every scheduled report regardless of when it last ran}';

    /**
     * @var string
     */
    protected $description = 'Execute scheduled reports that are due.';

    public function handle(ReportRunner $runner): int
    {
        $reports = Report::query()
            ->where('is_scheduled', true)
            ->orderBy('id')
            ->get();

        $ran = 0;

        foreach ($reports as $report) {
            if (! $this->option('force') && ! $this->isDue($report)) {
                continue;
            }

            $run = $runner->run($report);

            $ran++;

            $this->line(sprintf(
                '%s %s (%d ms, %d rows)',
                $run->status === 'completed' ? '<info>✓</info>' : '<error>✗</error>',
                $report->name,
                $run->duration_ms,
                $run->row_count,
            ));
        }

        $this->info("Ran {$ran} scheduled ".str('report')->plural($ran).'.');

        return self::SUCCESS;
    }

    private function isDue(Report $report): bool
    {
        $last = $report->last_run_at;

        if ($last === null) {
            return true;
        }

        return match ($report->schedule_frequency) {
            'daily' => $last->lessThanOrEqualTo(now()->subDay()),
            'weekly' => $last->lessThanOrEqualTo(now()->subWeek()),
            'monthly' => $last->lessThanOrEqualTo(now()->subMonth()),
            default => true,
        };
    }
}
