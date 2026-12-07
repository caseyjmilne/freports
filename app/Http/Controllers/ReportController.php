<?php

namespace App\Http\Controllers;

use App\Models\Report;
use App\Models\ReportRun;
use App\Services\ReportRunner;
use App\Support\ReportDataSource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(): Response
    {
        $reports = Report::query()
            ->with(['latestRun', 'user:id,name'])
            ->withCount('runs')
            ->orderByDesc('updated_at')
            ->get()
            ->map(fn (Report $report): array => $this->present($report));

        return Inertia::render('reports/index', [
            'reports' => $reports,
            'stats' => [
                'reports' => Report::count(),
                'runs_7d' => ReportRun::query()->where('created_at', '>=', now()->subDays(7))->count(),
                'scheduled' => Report::query()->where('is_scheduled', true)->count(),
                'success_rate' => $this->successRate(),
            ],
            'sources' => ReportDataSource::options(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('reports/create', [
            'options' => ReportDataSource::formOptions(),
        ]);
    }

    public function store(Request $request, ReportRunner $runner): RedirectResponse
    {
        $report = Report::create([
            ...$this->validated($request),
            'user_id' => $request->user()?->id,
        ]);

        $runner->run($report, $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Report created and run.']);

        return to_route('reports.show', $report);
    }

    public function show(Report $report, ReportRunner $runner): Response
    {
        $report->load(['user:id,name', 'latestRun']);

        if ($report->latestRun === null) {
            $runner->run($report);
            $report->load(['latestRun']);
        }

        $report->load([
            'runs' => fn ($query) => $query->latest()->limit(10),
        ]);

        return Inertia::render('reports/show', [
            'report' => [
                ...$this->present($report),
                'metric' => $report->metric,
                'group_by' => $report->group_by,
                'date_range' => $report->date_range,
                'filters' => $report->filters ?? [],
                'recipients' => $report->recipients,
                'created_at' => $report->created_at?->toIso8601String(),
            ],
            'result' => $report->latestRun?->result,
            'runs' => $report->runs->map(fn (ReportRun $run): array => [
                'id' => $run->id,
                'status' => $run->status,
                'duration_ms' => $run->duration_ms,
                'row_count' => $run->row_count,
                'error' => $run->error,
                'created_at' => $run->created_at?->toIso8601String(),
            ]),
            'options' => ReportDataSource::formOptions(),
        ]);
    }

    public function edit(Report $report): Response
    {
        return Inertia::render('reports/edit', [
            'report' => [
                ...$this->present($report),
                'metric' => $report->metric,
                'group_by' => $report->group_by,
                'date_range' => $report->date_range,
                'filters' => $report->filters ?? [],
                'recipients' => $report->recipients,
            ],
            'options' => ReportDataSource::formOptions(),
        ]);
    }

    public function update(Request $request, Report $report, ReportRunner $runner): RedirectResponse
    {
        $report->update($this->validated($request));

        $runner->run($report, $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Report updated and re-run.']);

        return to_route('reports.show', $report);
    }

    public function destroy(Report $report): RedirectResponse
    {
        $report->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Report deleted.']);

        return to_route('reports.index');
    }

    public function duplicate(Report $report): RedirectResponse
    {
        $copy = $report->replicate(['last_run_at']);
        $copy->name = Str::limit($report->name.' (copy)', 120, '');
        $copy->user_id = auth()->id();
        $copy->last_run_at = null;
        $copy->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Report duplicated.']);

        return to_route('reports.edit', $copy);
    }

    public function run(Request $request, Report $report, ReportRunner $runner): RedirectResponse
    {
        $run = $runner->run($report, $request->user()?->id);

        if ($run->status === 'failed') {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Report failed: '.($run->error ?? 'Unknown error'),
            ]);
        } else {
            Inertia::flash('toast', [
                'type' => 'success',
                'message' => "Report ran in {$run->duration_ms} ms.",
            ]);
        }

        return back();
    }

    public function export(Report $report, ReportRunner $runner): StreamedResponse
    {
        $run = $report->latestRun;

        if ($run === null || $run->result === null) {
            $run = $runner->run($report);
        }

        $result = $run->result ?? ['rows' => [], 'meta' => ['metric' => 'Value', 'group' => 'Group']];

        $filename = Str::slug($report->name).'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($result): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                $result['meta']['group'] ?? 'Group',
                $result['meta']['metric'] ?? 'Value',
            ]);

            foreach ($result['rows'] as $row) {
                fputcsv($handle, [$row['label'], $row['value']]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'data_source' => ['required', 'string', Rule::in(array_keys(ReportDataSource::all()))],
            'visualization' => ['required', 'string', Rule::in(array_keys(ReportDataSource::visualizations()))],
            'metric' => ['required', 'string', 'max:60'],
            'group_by' => ['nullable', 'string', 'max:60'],
            'date_range' => ['required', 'string', Rule::in(array_keys(ReportDataSource::dateRanges()))],
            'filters' => ['array', 'max:10'],
            'filters.*.field' => ['nullable', 'string'],
            'filters.*.operator' => ['nullable', 'string'],
            'filters.*.value' => ['nullable', 'string', 'max:255'],
            'is_scheduled' => ['boolean'],
            'schedule_frequency' => [
                'nullable',
                Rule::requiredIf(fn (): bool => $request->boolean('is_scheduled')),
                Rule::in(array_keys(ReportDataSource::frequencies())),
            ],
            'recipients' => ['nullable', 'string', 'max:255'],
        ]);

        $source = ReportDataSource::get($data['data_source']);

        if ($source === null) {
            throw ValidationException::withMessages(['data_source' => 'Unknown data source.']);
        }

        if (! collect($source['metrics'])->pluck('key')->contains($data['metric'])) {
            throw ValidationException::withMessages([
                'metric' => 'Choose a metric that is available for this data source.',
            ]);
        }

        if (filled($data['group_by'] ?? null)
            && ! collect($source['groupings'])->pluck('key')->contains($data['group_by'])) {
            throw ValidationException::withMessages([
                'group_by' => 'Choose a grouping that is available for this data source.',
            ]);
        }

        $fields = ReportDataSource::fieldKeys($source);
        $operators = array_keys(ReportDataSource::operators());

        $data['filters'] = collect($data['filters'] ?? [])
            ->filter(fn (array $filter): bool => filled($filter['value'] ?? null))
            ->map(function (array $filter) use ($fields, $operators): array {
                if (! in_array($filter['field'] ?? null, $fields, true)) {
                    throw ValidationException::withMessages([
                        'filters' => 'A filter uses a field that is not available for this data source.',
                    ]);
                }

                if (! in_array($filter['operator'] ?? null, $operators, true)) {
                    throw ValidationException::withMessages([
                        'filters' => 'A filter uses an unknown operator.',
                    ]);
                }

                return [
                    'field' => $filter['field'],
                    'operator' => $filter['operator'],
                    'value' => (string) $filter['value'],
                ];
            })
            ->values()
            ->all();

        $data['group_by'] = filled($data['group_by'] ?? null) ? $data['group_by'] : null;
        $data['description'] = filled($data['description'] ?? null) ? $data['description'] : null;
        $data['is_scheduled'] = $request->boolean('is_scheduled');

        if (! $data['is_scheduled']) {
            $data['schedule_frequency'] = null;
            $data['recipients'] = null;
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Report $report): array
    {
        $result = $report->latestRun?->result;

        return [
            'id' => $report->id,
            'name' => $report->name,
            'description' => $report->description,
            'data_source' => $report->data_source,
            'visualization' => $report->visualization,
            'is_scheduled' => $report->is_scheduled,
            'schedule_frequency' => $report->schedule_frequency,
            'last_run_at' => $report->last_run_at?->toIso8601String(),
            'updated_at' => $report->updated_at?->toIso8601String(),
            'runs_count' => $report->runs_count ?? $report->runs()->count(),
            'owner' => $report->user?->name,
            'summary' => $result['summary'] ?? null,
            'meta' => $result['meta'] ?? null,
        ];
    }

    private function successRate(): int
    {
        $since = now()->subDays(30);

        $total = ReportRun::query()->where('created_at', '>=', $since)->count();

        if ($total === 0) {
            return 100;
        }

        $completed = ReportRun::query()
            ->where('created_at', '>=', $since)
            ->where('status', 'completed')
            ->count();

        return (int) round(($completed / $total) * 100);
    }
}
