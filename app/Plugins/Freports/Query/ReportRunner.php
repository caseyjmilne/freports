<?php

namespace App\Plugins\Freports\Query;

use App\Plugins\Freports\Support\ReportDefinition;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use InvalidArgumentException;

class ReportRunner
{
    public function __construct(
        protected ReportQueryBuilder $builder,
    ) {}

    /**
     * @param  array{table: string, model: class-string, fields: array<string, array{label: string, type: string}>}  $source
     * @param  array{columns: list<string|array{field: string, label: ?string}>, filters?: array, sorts?: array, totals?: list<string>}  $definition
     * @return array{
     *     columns: list<array{name: string, label: string, type: string}>,
     *     rows: LengthAwarePaginator,
     *     totals: array<string, int|float|null>
     * }
     */
    public function run(array $source, array $definition, int $perPage = 25, int $page = 1): array
    {
        $query = $this->builder->build($source, $definition);
        $aliases = array_map(ReportQueryBuilder::alias(...), ReportDefinition::columnFields($definition));

        return [
            'columns' => $this->columns($source, ReportDefinition::columns($definition)),
            'rows' => (clone $query)
                ->paginate($perPage, ['*'], 'page', $page)
                ->through(fn ($model): array => $model->only($aliases)),
            'totals' => $this->totals($query, $source, $definition['totals'] ?? []),
        ];
    }

    protected function totals($query, array $source, array $fields): array
    {
        $totals = [];

        foreach ($fields as $field) {
            if (($source['fields'][$field]['type'] ?? null) !== 'number') {
                throw new InvalidArgumentException("Totals are only available for number fields; [{$field}] is not one.");
            }

            $totals[$field] = (clone $query)->reorder()->sum($this->builder->qualify($query, $source, $field));
        }

        return $totals;
    }

    protected function columns(array $source, array $columns): array
    {
        return array_map(fn (array $column): array => [
            'name' => $column['field'],
            'key' => ReportQueryBuilder::alias($column['field']),
            'label' => ReportDefinition::columnLabel($column, $source),
            'type' => $source['fields'][$column['field']]['type'],
        ], $columns);
    }
}