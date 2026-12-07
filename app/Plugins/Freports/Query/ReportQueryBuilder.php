<?php

namespace App\Plugins\Freports\Query;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

class ReportQueryBuilder
{
    /**
     * Allowed operators per field type.
     */
    public const OPERATORS = [
        'text' => ['equals', 'not_equals', 'contains', 'not_contains', 'starts_with', 'ends_with', 'is_empty', 'is_not_empty'],
        'number' => ['equals', 'not_equals', 'greater_than', 'greater_or_equal', 'less_than', 'less_or_equal', 'between', 'is_empty', 'is_not_empty'],
        'date' => ['on', 'before', 'after', 'between', 'is_empty', 'is_not_empty'],
        'boolean' => ['is_true', 'is_false', 'is_empty', 'is_not_empty'],
        'enum' => ['equals', 'not_equals', 'in', 'is_empty', 'is_not_empty'],
    ];

    /**
     * @param  array{model: class-string, table: string, fields: array<string, array{type: string}>}  $source
     * @param  array{
     *     columns: list<string>,
     *     filters?: list<array{field: string, operator: string, value?: mixed}>,
     *     sorts?: list<array{field: string, direction?: string}>
     * }  $definition
     */
    public function build(array $source, array $definition): Builder
    {
        $table = $source['table'];
        $query = $source['model']::query();

        $columns = $definition['columns'] ?? [];

        if ($columns === []) {
            throw new InvalidArgumentException('A report needs at least one column.');
        }

        $query->select(array_map(
            fn (string $column): string => $this->qualify($source, $column),
            $columns,
        ));

        foreach ($definition['filters'] ?? [] as $filter) {
            $this->applyFilter($query, $source, $filter);
        }

        foreach ($definition['sorts'] ?? [] as $sort) {
            $direction = strtolower($sort['direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
            $query->orderBy($this->qualify($source, $sort['field']), $direction);
        }

        return $query;
    }

    protected function applyFilter(Builder $query, array $source, array $filter): void
    {
        $column = $this->qualify($source, $filter['field']);
        $type = $source['fields'][$filter['field']]['type'];
        $operator = $filter['operator'];
        $value = $filter['value'] ?? null;

        if (! in_array($operator, self::OPERATORS[$type] ?? [], true)) {
            throw new InvalidArgumentException("Operator [{$operator}] is not allowed for {$type} field [{$filter['field']}].");
        }

        match ($operator) {
            'equals' => $query->where($column, '=', $value),
            'not_equals' => $query->where($column, '!=', $value),
            'contains' => $query->where($column, 'like', '%'.$this->escapeLike($value).'%'),
            'not_contains' => $query->where($column, 'not like', '%'.$this->escapeLike($value).'%'),
            'starts_with' => $query->where($column, 'like', $this->escapeLike($value).'%'),
            'ends_with' => $query->where($column, 'like', '%'.$this->escapeLike($value)),
            'greater_than' => $query->where($column, '>', $value),
            'greater_or_equal' => $query->where($column, '>=', $value),
            'less_than' => $query->where($column, '<', $value),
            'less_or_equal' => $query->where($column, '<=', $value),
            'in' => $query->whereIn($column, (array) $value),
            'is_true' => $query->where($column, true),
            'is_false' => $query->where($column, false),
            'on' => $query->whereDate($column, Carbon::parse($value)->toDateString()),
            'before' => $query->whereDate($column, '<', Carbon::parse($value)->toDateString()),
            'after' => $query->whereDate($column, '>', Carbon::parse($value)->toDateString()),
            'between' => $this->applyBetween($query, $column, $type, (array) $value),
            'is_empty' => $type === 'text'
                ? $query->where(fn (Builder $q) => $q->whereNull($column)->orWhere($column, ''))
                : $query->whereNull($column),
            'is_not_empty' => $type === 'text'
                ? $query->whereNotNull($column)->where($column, '!=', '')
                : $query->whereNotNull($column),
        };
    }

    protected function applyBetween(Builder $query, string $column, string $type, array $value): void
    {
        if (count($value) !== 2) {
            throw new InvalidArgumentException('Between filters need exactly two values.');
        }

        [$from, $to] = array_values($value);

        if ($type === 'date') {
            $from = Carbon::parse($from)->startOfDay();
            $to = Carbon::parse($to)->endOfDay();
        }

        $query->whereBetween($column, [$from, $to]);
    }

    protected function qualify(array $source, string $field): string
    {
        if (! array_key_exists($field, $source['fields'])) {
            throw new InvalidArgumentException("Unknown field [{$field}] for source [{$source['table']}].");
        }

        return $source['table'].'.'.$field;
    }

    protected function escapeLike(mixed $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $value);
    }
}