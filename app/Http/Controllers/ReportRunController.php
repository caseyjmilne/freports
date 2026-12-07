<?php

namespace App\Http\Controllers;

use App\Models\ReportRun;
use Inertia\Inertia;
use Inertia\Response;

class ReportRunController extends Controller
{
    public function index(): Response
    {
        $runs = ReportRun::query()
            ->with(['report:id,name,data_source,visualization', 'user:id,name'])
            ->latest()
            ->limit(60)
            ->get()
            ->map(fn (ReportRun $run): array => [
                'id' => $run->id,
                'report_id' => $run->report_id,
                'report_name' => $run->report?->name ?? 'Deleted report',
                'data_source' => $run->report?->data_source,
                'visualization' => $run->report?->visualization,
                'status' => $run->status,
                'duration_ms' => $run->duration_ms,
                'row_count' => $run->row_count,
                'error' => $run->error,
                'user' => $run->user?->name,
                'created_at' => $run->created_at?->toIso8601String(),
            ]);

        return Inertia::render('reports/runs', [
            'runs' => $runs,
            'stats' => [
                'total' => ReportRun::query()->count(),
                'today' => ReportRun::query()->whereDate('created_at', today())->count(),
                'failed' => ReportRun::query()
                    ->where('status', 'failed')
                    ->where('created_at', '>=', now()->subDays(30))
                    ->count(),
                'avg_duration' => (int) round(ReportRun::query()->avg('duration_ms') ?? 0),
            ],
        ]);
    }
}
