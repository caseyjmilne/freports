<?php

namespace App\Plugins\Freports\Query;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use InvalidArgumentException;

class ReportRunner
{
    public function __construct(
        protected ReportQueryBuilder $builder,
    ) {}

    /**
     * @param  array{table: string, model: class-string, fields: array<string, array{label: string, type: string}>}  $source
     * @param  array{columns: list<string>, filters?: array, sorts?: array, totals?: list<string>}  $definition
     * @return array{
     *     columns: list<array{name: string, label: string, type: string}>,
     *     rows: LengthAwarePaginator,
     *     totals: array<string, int|float|null>
     * }
     */
    public function run(array $source, array $definition, int $perPage = 25, int $page = 1): array
    {
        $query = $this->builder->build($source, $definition);
        $aliases = array_map(ReportQueryBuilder::alias(...), $definition['columns']);

        return [
            'columns' => $this->columns($source, $definition['columns']),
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
        return array_map(fn (string $name): array => [
            'name' => $name,
            'key' => ReportQueryBuilder::alias($name),
            'label' => $source['fields'][$name]['label'],
            'type' => $source['fields'][$name]['type'],
        ], $columns);
    }
}