<?php

namespace App\Plugins\Freports\Charts;

/**
 * Turns summary results into chart labels and datasets. No database access.
 */
class ChartData
{
    public const TYPES = [
        'bar' => 'Bar',
        'line' => 'Line',
        'pie' => 'Pie',
        'doughnut' => 'Doughnut',
    ];

    public const LABEL_LIMIT = 100;

    public const EMPTY_LABEL = '(empty)';

    /**
     * @param  list<array{key: string, label: string, type: string, kind: string}>  $columns  SummaryBuilder::columns()
     * @param  list<array<string, mixed>>  $rows  SummaryBuilder::results()['rows'], without the grand total
     * @return array{labels: list<string>, datasets: list<array{label: string, data: list<float>}>, truncated: bool}
     */
    public static function make(array $columns, array $rows, string $type): array
    {
        $dimensions = array_values(array_filter($columns, fn (array $column): bool => $column['kind'] === 'dimension'));
        $measures = static::chartableMeasures($columns);

        if ($dimensions === [] || $measures === []) {
            return ['labels' => [], 'datasets' => [], 'truncated' => false];
        }

        $first = $dimensions[0]['key'];
        $second = $dimensions[1]['key'] ?? null;
        $isCircular = in_array($type, ['pie', 'doughnut'], true);

        $labels = [];

        /** @var array<string, array{label: string, values: array<string, float>}> $series */
        $series = [];

        foreach ($rows as $row) {
            $label = static::label($row[$first] ?? null);
            $labels[$label] = true;

            $entries = match (true) {
                // Pie/doughnut: first measure only, summed across the second dimension
                $isCircular => [['m', $measures[0]['label'], $row[$measures[0]['key']] ?? null]],
                // Two dimensions: one series per second-dimension value, first measure only
                $second !== null => [['d:'.static::label($row[$second] ?? null), static::label($row[$second] ?? null), $row[$measures[0]['key']] ?? null]],
                // One dimension: one series per measure
                default => array_map(
                    fn (array $measure): array => ['m:'.$measure['key'], $measure['label'], $row[$measure['key']] ?? null],
                    $measures,
                ),
            };

            foreach ($entries as [$seriesKey, $seriesLabel, $value]) {
                $series[$seriesKey] ??= ['label' => $seriesLabel, 'values' => []];
                $series[$seriesKey]['values'][$label] = ($series[$seriesKey]['values'][$label] ?? 0.0) + (float) $value;
            }
        }

        $labels = array_keys($labels);
        $truncated = count($labels) > self::LABEL_LIMIT;
        $labels = array_map('strval', array_slice($labels, 0, self::LABEL_LIMIT));

        $datasets = array_map(fn (array $entry): array => [
            'label' => $entry['label'],
            'data' => array_map(fn (string $label): float => $entry['values'][$label] ?? 0.0, $labels),
        ], array_values($series));

        return ['labels' => $labels, 'datasets' => $datasets, 'truncated' => $truncated];
    }

    /**
     * Measures that can be drawn: everything except min/max of date fields.
     *
     * @return list<array{key: string, label: string, type: string, kind: string}>
     */
    public static function chartableMeasures(array $columns): array
    {
        return array_values(array_filter(
            $columns,
            fn (array $column): bool => $column['kind'] === 'measure' && $column['type'] !== 'date',
        ));
    }

    protected static function label(mixed $value): string
    {
        return $value === null || $value === '' ? self::EMPTY_LABEL : (string) $value;
    }
}
