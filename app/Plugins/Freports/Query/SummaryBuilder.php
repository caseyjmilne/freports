<?php

namespace App\Plugins\Freports\Query;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use InvalidArgumentException;

class SummaryBuilder
{
    public const PERIODS = ['day', 'week', 'month', 'quarter', 'year'];

    /**
     * Field types each aggregate function accepts. Count needs no field.
     */
    public const FUNCTIONS = [
        'count' => [],
        'sum' => ['number'],
        'avg' => ['number'],
        'min' => ['number', 'date'],
        'max' => ['number', 'date'],
    ];

    public const FUNCTION_LABELS = [
        'count' => 'Count',
        'sum' => 'Sum',
        'avg' => 'Average',
        'min' => 'Minimum',
        'max' => 'Maximum',
    ];

    /**
     * Safety cap on the number of summary rows.
     */
    public const ROW_LIMIT = 1000;

    public function __construct(
        protected ReportQueryBuilder $builder,
    ) {}

    public static function dimensionKey(array $dimension): string
    {
        $period = $dimension['period'] ?? null;

        return 'd__'.ReportQueryBuilder::alias($dimension['field']).($period ? '__'.$period : '');
    }

    public static function measureKey(array $measure): string
    {
        return $measure['function'] === 'count'
            ? 'm__count'
            : 'm__'.$measure['function'].'__'.ReportQueryBuilder::alias($measure['field']);
    }

    /**
     * Output columns, in order: every dimension, then every measure.
     *
     * @return list<array{key: string, label: string, type: string, kind: string}>
     */
    public function columns(array $source, array $definition): array
    {
        $this->validate($source, $definition);

        $columns = [];

        foreach ($definition['dimensions'] as $dimension) {
            $field = $source['fields'][$dimension['field']];
            $period = $dimension['period'] ?? null;

            $columns[] = [
                'key' => static::dimensionKey($dimension),
                'label' => $period ? $field['label'].' ('.Str::headline($period).')' : $field['label'],
                'type' => $period ? 'text' : $field['type'],
                'kind' => 'dimension',
            ];
        }

        foreach ($definition['measures'] as $measure) {
            $function = $measure['function'];
            $field = $function === 'count' ? null : $source['fields'][$measure['field']];

            $columns[] = [
                'key' => static::measureKey($measure),
                'label' => $field === null
                    ? self::FUNCTION_LABELS[$function]
                    : self::FUNCTION_LABELS[$function].' of '.$field['label'],
                'type' => in_array($function, ['min', 'max'], true) ? $field['type'] : 'number',
                'kind' => 'measure',
            ];
        }

        return $columns;
    }

    /**
     * Summary rows plus a grand total row.
     *
     * @return array{rows: list<array<string, mixed>>, total: array<string, mixed>}
     */
    public function results(array $source, array $definition): array
    {
        $rows = $this->build($source, $definition)
            ->limit(self::ROW_LIMIT)
            ->toBase()
            ->get()
            ->map(fn ($row): array => (array) $row)
            ->all();

        $total = (array) $this->build($source, $definition, grandTotal: true)
            ->toBase()
            ->first();

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * Rows grouped by every dimension; with $grandTotal, a single row across everything.
     */
    public function build(array $source, array $definition, bool $grandTotal = false): Builder
    {
        $this->validate($source, $definition);

        $query = $this->builder->newQuery($source);
        $grammar = $query->getQuery()->getGrammar();
        $driver = $query->getConnection()->getDriverName();

        $this->builder->applyFilters($query, $source, $definition['filters'] ?? []);

        $selects = [];

        if (! $grandTotal) {
            foreach ($definition['dimensions'] as $dimension) {
                $column = $grammar->wrap($this->builder->qualify($query, $source, $dimension['field']));
                $period = $dimension['period'] ?? null;
                $expression = $period ? $this->periodExpression($driver, $column, $period) : $column;

                $selects[] = $expression.' as '.$grammar->wrap(static::dimensionKey($dimension));
                $query->groupByRaw($expression);
                $query->orderByRaw($expression);
            }
        }

        foreach ($definition['measures'] as $measure) {
            $expression = $measure['function'] === 'count'
                ? 'count(*)'
                : $measure['function'].'('.$grammar->wrap($this->builder->qualify($query, $source, $measure['field'])).')';

            $selects[] = $expression.' as '.$grammar->wrap(static::measureKey($measure));
        }

        return $query->selectRaw(implode(', ', $selects));
    }

    protected function validate(array $source, array $definition): void
    {
        if (empty($definition['dimensions'])) {
            throw new InvalidArgumentException('A summary needs at least one "group by" field.');
        }

        if (empty($definition['measures'])) {
            throw new InvalidArgumentException('A summary needs at least one value.');
        }

        foreach ($definition['dimensions'] as $dimension) {
            $type = $source['fields'][$dimension['field']]['type']
                ?? throw new InvalidArgumentException("Unknown field [{$dimension['field']}].");

            $period = $dimension['period'] ?? null;

            if ($period !== null && ($type !== 'date' || ! in_array($period, self::PERIODS, true))) {
                throw new InvalidArgumentException("Invalid period [{$period}] for field [{$dimension['field']}].");
            }
        }

        foreach ($definition['measures'] as $measure) {
            $allowed = self::FUNCTIONS[$measure['function']]
                ?? throw new InvalidArgumentException("Unknown function [{$measure['function']}].");

            if ($allowed === []) {
                continue;
            }

            $field = $measure['field'] ?? '';
            $type = $source['fields'][$field]['type']
                ?? throw new InvalidArgumentException("Unknown field [{$field}].");

            if (! in_array($type, $allowed, true)) {
                throw new InvalidArgumentException("{$measure['function']} is not available for {$type} field [{$field}].");
            }
        }
    }

    /**
     * SQL that turns a date column into a sortable period label, e.g. "2026-12" or "2026-Q4".
     */
    protected function periodExpression(string $driver, string $column, string $period): string
    {
        return match ($driver) {
            'mysql', 'mariadb' => match ($period) {
                'day' => "date_format({$column}, '%Y-%m-%d')",
                'week' => "date_format({$column}, '%x-W%v')",
                'month' => "date_format({$column}, '%Y-%m')",
                'quarter' => "concat(year({$column}), '-Q', quarter({$column}))",
                'year' => "date_format({$column}, '%Y')",
            },
            'pgsql' => match ($period) {
                'day' => "to_char({$column}, 'YYYY-MM-DD')",
                'week' => "to_char({$column}, 'IYYY-\"W\"IW')",
                'month' => "to_char({$column}, 'YYYY-MM')",
                'quarter' => "to_char({$column}, 'YYYY-\"Q\"Q')",
                'year' => "to_char({$column}, 'YYYY')",
            },
            'sqlite' => match ($period) {
                'day' => "strftime('%Y-%m-%d', {$column})",
                'week' => "strftime('%Y-W%W', {$column})",
                'month' => "strftime('%Y-%m', {$column})",
                'quarter' => "strftime('%Y', {$column}) || '-Q' || ((cast(strftime('%m', {$column}) as integer) + 2) / 3)",
                'year' => "strftime('%Y', {$column})",
            },
            'sqlsrv' => match ($period) {
                'day' => "format({$column}, 'yyyy-MM-dd')",
                'week' => "concat(datepart(year, {$column}), '-W', right('0' + cast(datepart(iso_week, {$column}) as varchar(2)), 2))",
                'month' => "format({$column}, 'yyyy-MM')",
                'quarter' => "concat(datepart(year, {$column}), '-Q', datepart(quarter, {$column}))",
                'year' => "format({$column}, 'yyyy')",
            },
            default => throw new InvalidArgumentException("Date periods are not supported on [{$driver}]."),
        };
    }
}