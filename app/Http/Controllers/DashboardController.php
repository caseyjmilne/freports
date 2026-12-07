<?php

namespace App\Http\Controllers;

use App\Models\Report;
use App\Models\ReportRun;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(): Response
    {
        $reports = Report::query()
            ->with(['latestRun', 'user:id,name'])
            ->withCount('runs')
            ->orderByDesc('updated_at')
            ->get();

        $since = now()->subDays(30);
        $totalRuns = ReportRun::query()->where('created_at', '>=', $since)->count();
        $completedRuns = ReportRun::query()
            ->where('created_at', '>=', $since)
            ->where('status', 'completed')
            ->count();

        $activityStart = now()->subDays(13)->startOfDay();
        $dailyCounts = ReportRun::query()
            ->where('created_at', '>=', $activityStart)
            ->selectRaw('date(created_at) as day, count(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $activity = collect(range(13, 0))
            ->map(function (int $daysAgo) use ($dailyCounts): array {
                $date = now()->subDays($daysAgo);

                return [
                    'date' => $date->toDateString(),
                    'label' => $date->format('M j'),
                    'count' => (int) ($dailyCounts[$date->toDateString()] ?? 0),
                ];
            })
            ->values()
            ->all();

        $recentRuns = ReportRun::query()
            ->with(['report:id,name,data_source,visualization'])
            ->latest()
            ->limit(6)
            ->get()
            ->map(fn (ReportRun $run): array => [
                'id' => $run->id,
                'report_id' => $run->report_id,
                'report_name' => $run->report?->name,
                'data_source' => $run->report?->data_source,
                'status' => $run->status,
                'duration_ms' => $run->duration_ms,
                'row_count' => $run->row_count,
                'created_at' => $run->created_at?->toIso8601String(),
            ]);

        return Inertia::render('dashboard', [
            'stats' => [
                'reports' => $reports->count(),
                'runs_7d' => ReportRun::query()->where('created_at', '>=', now()->subDays(7))->count(),
                'scheduled' => $reports->where('is_scheduled', true)->count(),
                'success_rate' => $totalRuns === 0 ? 100 : (int) round(($completedRuns / $totalRuns) * 100),
            ],
            'activity' => $activity,
            'recentReports' => $reports
                ->take(4)
                ->map(fn (Report $report): array => [
                    'id' => $report->id,
                    'name' => $report->name,
                    'description' => $report->description,
                    'data_source' => $report->data_source,
                    'visualization' => $report->visualization,
                    'is_scheduled' => $report->is_scheduled,
                    'schedule_frequency' => $report->schedule_frequency,
                    'last_run_at' => $report->last_run_at?->toIso8601String(),
                    'runs_count' => $report->runs_count,
                    'summary' => $report->latestRun?->result['summary'] ?? null,
                    'meta' => $report->latestRun?->result['meta'] ?? null,
                ])
                ->values(),
            'recentRuns' => $recentRuns,
            'scheduledReports' => $reports
                ->where('is_scheduled', true)
                ->map(fn (Report $report): array => [
                    'id' => $report->id,
                    'name' => $report->name,
                    'schedule_frequency' => $report->schedule_frequency,
                    'recipients' => $report->recipients,
                    'last_run_at' => $report->last_run_at?->toIso8601String(),
                ])
                ->values(),
            'totals' => [
                'runs' => ReportRun::query()->count(),
                'orders' => ReportRun::query()->where('status', 'completed')->sum('row_count'),
            ],
        ]);
    }
}
