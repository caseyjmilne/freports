<?php

namespace App\Plugins\Freports\Widgets;

use App\Plugins\Freports\Charts\ChartData;
use App\Plugins\Freports\Models\Report;
use App\Plugins\Freports\Query\SummaryBuilder;
use App\Plugins\Freports\Resources\ReportResource;
use Filament\Widgets\ChartWidget;
use Illuminate\Contracts\Support\Htmlable;

class ReportChartWidget extends ChartWidget
{
    public const COLORS = [
        '#3b82f6',
        '#f59e0b',
        '#10b981',
        '#ef4444',
        '#8b5cf6',
        '#06b6d4',
        '#ec4899',
        '#84cc16',
    ];

    public ?int $reportId = null;

    protected int|string|array $columnSpan = 'full';

    /**
     * @var array{labels: list<string>, datasets: list<array{label: string, data: list<float>}>, truncated: bool}|null
     */
    protected ?array $chart = null;

    protected function getType(): string
    {
        $type = $this->report()?->definition['chart']['type'] ?? null;

        return array_key_exists((string) $type, ChartData::TYPES) ? $type : 'bar';
    }

    protected function getData(): array
    {
        $chart = $this->chart();
        $isCircular = in_array($this->getType(), ['pie', 'doughnut'], true);

        $datasets = array_map(function (array $dataset, int $index) use ($chart, $isCircular): array {
            $color = $isCircular
                ? array_map(fn (int $slice): string => self::COLORS[$slice % count(self::COLORS)], array_keys($chart['labels']))
                : self::COLORS[$index % count(self::COLORS)];

            return [...$dataset, 'backgroundColor' => $color, 'borderColor' => $color];
        }, $chart['datasets'], array_keys($chart['datasets']));

        return ['labels' => $chart['labels'], 'datasets' => $datasets];
    }

    public function getDescription(): string|Htmlable|null
    {
        return $this->chart()['truncated']
            ? 'The chart is truncated: it shows the first '.ChartData::LABEL_LIMIT.' groups only.'
            : null;
    }

    /**
     * Owner-scoped: reportId is a public Livewire property and can be tampered with.
     */
    protected function report(): ?Report
    {
        return once(fn (): ?Report => ReportResource::getEloquentQuery()->whereKey($this->reportId)->first());
    }

    protected function chart(): array
    {
        if ($this->chart !== null) {
            return $this->chart;
        }

        $report = $this->report();
        $definition = $report?->definition ?? [];
        $source = ReportResource::sources()[$report?->source] ?? null;

        if ($source === null || ($definition['type'] ?? 'table') !== 'summary' || blank($definition['chart']['type'] ?? null)) {
            return $this->chart = ['labels' => [], 'datasets' => [], 'truncated' => false];
        }

        $summary = app(SummaryBuilder::class);

        return $this->chart = ChartData::make(
            $summary->columns($source, $definition),
            $summary->results($source, $definition)['rows'],
            $this->getType(),
        );
    }
}
