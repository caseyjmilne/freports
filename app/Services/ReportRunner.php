<?php

namespace App\Services;

use App\Models\Report;
use App\Models\ReportRun;
use App\Support\ReportDataSource;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use RuntimeException;
use Throwable;

class ReportRunner
{
    /**
     * Execute a report, persist the run and return it.
     */
    public function run(Report $report, ?int $userId = null): ReportRun
    {
        $startedAt = hrtime(true);

        try {
            $result = $this->buildResult($report);

            $run = $report->runs()->create([
                'user_id' => $userId ?? $report->user_id,
                'status' => 'completed',
                'duration_ms' => $this->durationSince($startedAt),
                'row_count' => $result['meta']['matched'],
                'result' => $result,
            ]);
        } catch (Throwable $exception) {
            $run = $report->runs()->create([
                'user_id' => $userId ?? $report->user_id,
                'status' => 'failed',
                'duration_ms' => $this->durationSince($startedAt),
                'row_count' => 0,
                'result' => null,
                'error' => $exception->getMessage(),
            ]);
        }

        $report->forceFill(['last_run_at' => now()])->save();

        return $run;
    }

    /**
     * Build the result payload for a report without persisting it.
     *
     * @return array<string, mixed>
     */
    public function buildResult(Report $report): array
    {
        $source = ReportDataSource::get($report->data_source);

        if ($source === null) {
            throw new RuntimeException("Unknown data source [{$report->data_source}].");
        }

        /** @var Builder<*> $query */
        $query = $source['model']::query();

        $this->applyFilters($query, $report->filters ?? [], $source);
        $this->applyDateRange($query, $report->date_range, $source);

        $records = $query->get();

        [$aggregate, $metricField] = $this->parseMetric($report->metric);
        $metric = ReportDataSource::metric($source, $report->metric);

        [$groupFunction, $groupField] = $this->parseGrouping($report->group_by);

        $buckets = [];
        $summary = ['sum' => 0.0, 'count' => 0, 'min' => null, 'max' => null];

        foreach ($records as $record) {
            $metricValue = $this->metricValue($record, $aggregate, $metricField);

            if ($metricValue === null) {
                continue;
            }

            $this->accumulate($summary, $metricValue);

            [$label, $sort] = $this->groupValue($record, $groupFunction, $groupField, $source);

            if (! isset($buckets[$label])) {
                $buckets[$label] = [
                    'label' => $label,
                    'sort' => $sort,
                    'sum' => 0.0,
                    'count' => 0,
                    'min' => null,
                    'max' => null,
                ];
            }

            $this->accumulate($buckets[$label], $metricValue);
        }

        $isTimeSeries = in_array($groupFunction, ['month', 'week', 'day', 'weekday'], true);

        $rows = array_map(function (array $bucket) use ($aggregate): array {
            return [
                'label' => $bucket['label'],
                'value' => round($this->resolveValue($bucket, $aggregate), 2),
                'sort' => $bucket['sort'],
            ];
        }, array_values($buckets));

        usort($rows, function (array $a, array $b) use ($isTimeSeries): int {
            if ($isTimeSeries) {
                return strcmp($a['sort'], $b['sort']);
            }

            return ($b['value'] <=> $a['value']) ?: strcmp($a['label'], $b['label']);
        });

        if ($isTimeSeries) {
            $limit = match ($groupFunction) {
                'day' => 31,
                'week' => 26,
                'month' => 24,
                default => null,
            };

            if ($limit !== null && count($rows) > $limit) {
                $rows = array_slice($rows, -$limit);
            }
        } elseif (count($rows) > 12) {
            $rows = array_slice($rows, 0, 12);
        }

        if ($report->visualization === 'pie' && count($rows) > 7) {
            $visible = array_slice($rows, 0, 6);
            $other = array_sum(array_column(array_slice($rows, 6), 'value'));

            $visible[] = ['label' => 'Other', 'value' => round($other, 2), 'sort' => 'zzz'];
            $rows = $visible;
        }

        $rows = array_map(
            fn (array $row): array => ['label' => $row['label'], 'value' => $row['value']],
            $rows,
        );

        return [
            'rows' => $rows,
            'summary' => [
                'value' => round($this->resolveValue($summary, $aggregate), 2),
                'label' => $metric['label'],
            ],
            'meta' => [
                'source' => $source['label'],
                'metric' => $metric['label'],
                'group' => ReportDataSource::groupingLabel($source, $report->group_by),
                'format' => $metric['format'] ?? 'number',
                'date_range' => ReportDataSource::dateRanges()[$report->date_range] ?? 'All time',
                'matched' => $records->count(),
                'filters' => count($report->filters ?? []),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $source
     */
    private function applyDateRange(Builder $query, string $range, array $source): void
    {
        $field = $source['date_field'];

        $from = match ($range) {
            'last_7_days' => now()->subDays(7)->startOfDay(),
            'last_30_days' => now()->subDays(30)->startOfDay(),
            'last_90_days' => now()->subDays(90)->startOfDay(),
            'last_12_months' => now()->subMonths(12)->startOfMonth(),
            'this_month' => now()->startOfMonth(),
            'this_year' => now()->startOfYear(),
            default => null,
        };

        if ($from !== null) {
            $query->where($field, '>=', $from);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $filters
     * @param  array<string, mixed>  $source
     */
    private function applyFilters(Builder $query, array $filters, array $source): void
    {
        $allowedFields = ReportDataSource::fieldKeys($source);

        foreach ($filters as $filter) {
            $field = $filter['field'] ?? null;
            $operator = $filter['operator'] ?? 'equals';
            $value = $filter['value'] ?? null;

            if (! is_string($field) || ! in_array($field, $allowedFields, true)) {
                continue;
            }

            if ($value === null || $value === '') {
                continue;
            }

            $isDate = ReportDataSource::fieldType($source, $field) === 'date';

            switch ($operator) {
                case 'equals':
                    $isDate ? $query->whereDate($field, $value) : $query->where($field, $value);
                    break;
                case 'not_equals':
                    $isDate ? $query->whereDate($field, '!=', $value) : $query->where($field, '!=', $value);
                    break;
                case 'contains':
                    $query->where($field, 'like', '%'.$value.'%');
                    break;
                case 'greater_than':
                case 'after':
                    $query->where($field, '>', $value);
                    break;
                case 'less_than':
                case 'before':
                    $query->where($field, '<', $value);
                    break;
            }
        }
    }

    /**
     * @return array{0: string, 1: string|null}
     */
    private function parseMetric(string $metric): array
    {
        if (! str_contains($metric, ':')) {
            return ['count', null];
        }

        [$aggregate, $field] = explode(':', $metric, 2);

        if (! in_array($aggregate, ['count', 'sum', 'avg', 'min', 'max'], true)) {
            return ['count', null];
        }

        return [$aggregate, $field];
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function parseGrouping(?string $grouping): array
    {
        if ($grouping === null || $grouping === '') {
            return [null, null];
        }

        if (str_contains($grouping, ':')) {
            [$function, $field] = explode(':', $grouping, 2);

            return [$function, $field];
        }

        return ['field', $grouping];
    }

    /**
     * @param  array<string, mixed>  $source
     * @return array{0: string, 1: string}
     */
    private function groupValue(mixed $record, ?string $function, ?string $field, array $source): array
    {
        if ($field === 'verified') {
            $verified = data_get($record, 'email_verified_at') !== null;

            return [$verified ? 'Verified' : 'Unverified', $verified ? '0' : '1'];
        }

        if ($function === null || $field === null) {
            return ['All '.strtolower($source['label']), '0'];
        }

        if ($function === 'field') {
            $value = data_get($record, $field);

            return [$this->formatFieldValue($value), (string) $value];
        }

        $value = data_get($record, $field);

        if ($value === null || $value === '') {
            return ['Unknown', '9999'];
        }

        $date = $value instanceof CarbonInterface ? $value : Carbon::parse($value);

        return match ($function) {
            'month' => [$date->format('M Y'), $date->format('Y-m')],
            'week' => ['W'.$date->isoWeek.' '.$date->format('Y'), sprintf('%04d-%02d', $date->isoWeekYear, $date->isoWeek)],
            'day' => [$date->format('M j'), $date->format('Y-m-d')],
            'weekday' => [$date->format('l'), (string) $date->isoWeekday()],
            default => [$this->formatFieldValue($value), (string) $value],
        };
    }

    private function formatFieldValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'Unknown';
        }

        if ($value instanceof CarbonInterface) {
            return $value->format('M j, Y');
        }

        return (string) $value;
    }

    private function metricValue(mixed $record, string $aggregate, ?string $field): ?float
    {
        if ($aggregate === 'count' || $field === null) {
            return 1.0;
        }

        $value = data_get($record, $field);

        if ($value === null || $value === '') {
            return null;
        }

        return (float) $value;
    }

    /**
     * @param  array{sum: float, count: int, min: float|null, max: float|null}  $bucket
     */
    private function accumulate(array &$bucket, float $value): void
    {
        $bucket['sum'] += $value;
        $bucket['count']++;
        $bucket['min'] = $bucket['min'] === null ? $value : min($bucket['min'], $value);
        $bucket['max'] = $bucket['max'] === null ? $value : max($bucket['max'], $value);
    }

    /**
     * @param  array{sum: float, count: int, min: float|null, max: float|null}  $bucket
     */
    private function resolveValue(array $bucket, string $aggregate): float
    {
        return match ($aggregate) {
            'avg' => $bucket['count'] > 0 ? $bucket['sum'] / $bucket['count'] : 0.0,
            'min' => $bucket['min'] ?? 0.0,
            'max' => $bucket['max'] ?? 0.0,
            default => $bucket['sum'],
        };
    }

    private function durationSince(int $startedAt): int
    {
        return max(1, (int) round((hrtime(true) - $startedAt) / 1_000_000));
    }
}
