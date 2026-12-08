<?php

namespace App\Plugins\Freports\Export;

use App\Plugins\Freports\Models\Report;
use App\Plugins\Freports\Query\ReportQueryBuilder;
use App\Plugins\Freports\Query\SummaryBuilder;
use BackedEnum;
use DateTimeInterface;
use InvalidArgumentException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\WriterInterface;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

class ReportExporter
{
    public const FORMATS = ['csv', 'xlsx'];

    public function __construct(
        protected ReportQueryBuilder $builder,
        protected SummaryBuilder $summary,
    ) {}

    public function export(Report $report, array $source, string $format): StreamedResponse
    {
        if (! in_array($format, self::FORMATS, true)) {
            throw new InvalidArgumentException("Unsupported export format [{$format}].");
        }

        $definition = $report->definition;
        $filename = str($report->name)->slug().'-'.now()->format('Y-m-d').'.'.$format;

        if (($definition['type'] ?? 'table') === 'summary') {
            return $this->exportSummary($source, $definition, $format, $filename);
        }

        return $this->exportTable($source, $definition, $format, $filename);
    }

    protected function exportSummary(array $source, array $definition, string $format, string $filename): StreamedResponse
    {
        $columns = $this->summary->columns($source, $definition);
        $results = $this->summary->results($source, $definition);

        return response()->streamDownload(function () use ($format, $columns, $results): void {
            $writer = $this->makeWriter($format);
            $writer->openToFile('php://output');

            $writer->addRow(Row::fromValues(array_column($columns, 'label')));

            foreach ($results['rows'] as $row) {
                $writer->addRow(Row::fromValues(array_map(
                    fn (array $column): mixed => $row[$column['key']] ?? '',
                    $columns,
                )));
            }

            $writer->addRow(Row::fromValues(array_map(
                fn (array $column, int $index): mixed => $column['kind'] === 'measure'
                    ? ($results['total'][$column['key']] ?? '')
                    : ($index === 0 ? 'Total' : ''),
                $columns,
                array_keys($columns),
            )));

            $writer->close();
        }, $filename);
    }

    protected function exportTable(array $source, array $definition, string $format, string $filename): StreamedResponse
    {
        $columns = $definition['columns'];
        $groupBy = $definition['group_by'] ?? null;
        $totalFields = $definition['totals'] ?? [];

        // Exports include the group field as the first column so rows stay meaningful
        if ($groupBy && ! in_array($groupBy, $columns, true)) {
            array_unshift($columns, $groupBy);
        }

        $query = $this->builder->build($source, $definition);

        // Chunked iteration needs a stable order (the builder already orders by the group first)
        $query->orderBy($query->getModel()->getQualifiedKeyName());

        return response()->streamDownload(function () use ($format, $query, $columns, $source, $groupBy, $totalFields): void {
            $writer = $this->makeWriter($format);
            $writer->openToFile('php://output');

            $writer->addRow(Row::fromValues(array_map(
                fn (string $name): string => $source['fields'][$name]['label'],
                $columns,
            )));

            $groupAlias = $groupBy ? ReportQueryBuilder::alias($groupBy) : null;
            $currentGroup = null;
            $groupCount = 0;
            $groupSums = array_fill_keys($totalFields, 0);
            $grandCount = 0;
            $grandSums = array_fill_keys($totalFields, 0);

            foreach ($query->lazy(1000) as $model) {
                if ($groupAlias !== null) {
                    $group = (string) $model->getAttribute($groupAlias);

                    // Group changed: close off the previous group with its summary row
                    if ($groupCount > 0 && $group !== $currentGroup) {
                        $writer->addRow($this->summaryRow($columns, $this->groupLabel($currentGroup), $groupCount, $groupSums));
                        $groupCount = 0;
                        $groupSums = array_fill_keys($totalFields, 0);
                    }

                    $currentGroup = $group;
                }

                $writer->addRow(Row::fromValues(array_map(
                    fn (string $name): mixed => $this->formatValue(
                        $model->getAttribute(ReportQueryBuilder::alias($name)),
                        $source['fields'][$name]['type'],
                    ),
                    $columns,
                )));

                $groupCount++;
                $grandCount++;

                foreach ($totalFields as $field) {
                    $value = (float) $model->getAttribute(ReportQueryBuilder::alias($field));
                    $groupSums[$field] += $value;
                    $grandSums[$field] += $value;
                }
            }

            // Summary for the last group
            if ($groupAlias !== null && $groupCount > 0) {
                $writer->addRow($this->summaryRow($columns, $this->groupLabel($currentGroup), $groupCount, $groupSums));
            }

            // Grand total row
            if ($groupAlias !== null || $totalFields !== []) {
                $writer->addRow($this->summaryRow($columns, 'Total', $grandCount, $grandSums));
            }

            $writer->close();
        }, $filename);
    }

    /**
     * A summary line: "<label>: <n> records" in the first cell, sums under their columns.
     *
     * @param  array<string, float>  $sums
     */
    protected function summaryRow(array $columns, string $label, int $count, array $sums): Row
    {
        $values = [];

        foreach (array_values($columns) as $index => $name) {
            $values[] = match (true) {
                array_key_exists($name, $sums) => $sums[$name],
                $index === 0 => $label.': '.$count.' '.str('record')->plural($count),
                default => '',
            };
        }

        return Row::fromValues($values);
    }

    protected function groupLabel(?string $group): string
    {
        return ($group === null || $group === '') ? '(empty)' : $group;
    }

    protected function makeWriter(string $format): WriterInterface
    {
        return $format === 'xlsx' ? new XlsxWriter : new CsvWriter;
    }

    protected function formatValue(mixed $value, string $type): mixed
    {
        return match (true) {
            $value === null => '',
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i:s'),
            $value instanceof BackedEnum => $value->value,
            $value instanceof UnitEnum => $value->name,
            $type === 'boolean' => $value ? 'Yes' : 'No',
            default => $value,
        };
    }
}