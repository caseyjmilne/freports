<?php

namespace App\Plugins\Freports\Export;

use App\Plugins\Freports\Models\Report;
use App\Plugins\Freports\Query\ReportQueryBuilder;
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
    ) {}

    public function export(Report $report, array $source, string $format): StreamedResponse
    {
        if (! in_array($format, self::FORMATS, true)) {
            throw new InvalidArgumentException("Unsupported export format [{$format}].");
        }

        $definition = $report->definition;
        $columns = $definition['columns'];
        $groupBy = $definition['group_by'] ?? null;

        // Exports include the group field as the first column so rows stay meaningful
        if ($groupBy && ! in_array($groupBy, $columns, true)) {
            array_unshift($columns, $groupBy);
        }

        $query = $this->builder->build($source, $definition);

        // Chunked iteration needs a stable order
        if (empty($definition['sorts'])) {
            $query->orderBy($query->getModel()->getQualifiedKeyName());
        }

        $totals = [];

        foreach ($definition['totals'] ?? [] as $field) {
            $totals[$field] = (clone $query)->reorder()->sum($this->builder->qualify($query, $source, $field));
        }

        $filename = str($report->name)->slug().'-'.now()->format('Y-m-d').'.'.$format;

        return response()->streamDownload(function () use ($format, $query, $columns, $source, $totals): void {
            $writer = $this->makeWriter($format);
            $writer->openToFile('php://output');

            $writer->addRow(Row::fromValues(array_map(
                fn (string $name): string => $source['fields'][$name]['label'],
                $columns,
            )));

            foreach ($query->lazy(1000) as $model) {
                $writer->addRow(Row::fromValues(array_map(
                    fn (string $name): mixed => $this->formatValue(
                        $model->getAttribute(ReportQueryBuilder::alias($name)),
                        $source['fields'][$name]['type'],
                    ),
                    $columns,
                )));
            }

            if ($totals !== []) {
                $writer->addRow(Row::fromValues(array_map(
                    fn (string $name, int $index): mixed => $totals[$name] ?? ($index === 0 ? 'Total' : ''),
                    $columns,
                    array_keys($columns),
                )));
            }

            $writer->close();
        }, $filename);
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