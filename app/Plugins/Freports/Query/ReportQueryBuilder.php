<?php

namespace App\Plugins\Freports\Query;

use App\Plugins\Freports\Filters\RelativePeriod;
use App\Plugins\Freports\Support\ReportDefinition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\JoinClause;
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
        'date' => ['on', 'before', 'after', 'between', 'in_period', 'is_empty', 'is_not_empty'],
        'boolean' => ['is_true', 'is_false', 'is_empty', 'is_not_empty'],
        'enum' => ['equals', 'not_equals', 'in', 'is_empty', 'is_not_empty'],
    ];

    protected const JOIN_PREFIX = 'fr_';

    /**
     * Relationship path → table alias, for joins already added to the current query.
     *
     * @var array<string, string>
     */
    protected array $joins = [];

    /**
     * The result column name for a field: "category.name" → "category__name".
     */
    public static function alias(string $field): string
    {
        return str_replace('.', '__', $field);
    }

    /**
     * A fresh query for the source, with join tracking reset.
     *
     * Starts from the resource's query, so its conditions, joins and global scopes
     * (tenancy included) carry into reports. Its selects, eager loads and orderings
     * are removed, because the report controls the query's shape.
     */
    public function newQuery(array $source): Builder
    {
        $this->joins = [];

        /** @var Builder $query */
        $query = $source['resource']::getEloquentQuery();

        $query->setEagerLoads([])->reorder();

        // Drop resource-added columns (selects, withCount subselects) and their bindings
        $query->setQuery($query->getQuery()->cloneWithout(['columns'])->cloneWithoutBindings(['select']));

        // Resources often remove the soft-delete scope so trashed records can be filtered in;
        // reports exclude trashed records
        $model = $query->getModel();

        if (in_array(SoftDeletes::class, class_uses_recursive($model), true)) {
            $query->whereNull($model->getQualifiedDeletedAtColumn());
        }

        return $query;
    }

    /**
     * Apply a list of filters to the query.
     */
    public function applyFilters(Builder $query, array $source, array $filters): void
    {
        foreach ($filters as $filter) {
            $this->applyFilter($query, $source, $filter);
        }
    }

    /**
     * The qualified column for a field, matching the aliases used by joinPath().
     */
    public static function columnFor(array $source, string $field): string
    {
        if (! str_contains($field, '.')) {
            return $source['table'].'.'.$field;
        }

        $segments = explode('.', $field);
        $column = array_pop($segments);

        return self::JOIN_PREFIX.static::alias(implode('.', $segments)).'.'.$column;
    }

    public function build(array $source, array $definition): Builder
    {
        $query = $this->newQuery($source);
        $columns = ReportDefinition::columnFields($definition);
        $groupBy = $definition['group_by'] ?? null;

        if ($columns === []) {
            throw new InvalidArgumentException('A report needs at least one column.');
        }

        // The group field must be selected even when it isn't a visible column
        $selected = $groupBy && ! in_array($groupBy, $columns, true)
            ? [...$columns, $groupBy]
            : $columns;

        $query->select(array_map(
            fn (string $column): string => $this->qualify($query, $source, $column).' as '.static::alias($column),
            $selected,
        ));

        $this->applyFilters($query, $source, $definition['filters'] ?? []);

        // Rows must be ordered by the group first so each group is contiguous
        if ($groupBy) {
            $query->orderBy($this->qualify($query, $source, $groupBy));
        }

        foreach ($definition['sorts'] ?? [] as $sort) {
            $direction = strtolower($sort['direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
            $query->orderBy($this->qualify($query, $source, $sort['field']), $direction);
        }

        return $query;
    }

    /**
     * Turn a field into a qualified column, adding any joins it needs.
     */
    public function qualify(Builder $query, array $source, string $field): string
    {
        if (! array_key_exists($field, $source['fields'])) {
            throw new InvalidArgumentException("Unknown field [{$field}] for source [{$source['table']}].");
        }

        if (! str_contains($field, '.')) {
            return $source['table'].'.'.$field;
        }

        $segments = explode('.', $field);
        $column = array_pop($segments);

        return $this->joinPath($query, $segments).'.'.$column;
    }

    /**
     * Left-join each relationship in the path (once) and return the final table alias.
     *
     * @param  list<string>  $segments
     */
    protected function joinPath(Builder $query, array $segments): string
    {
        $model = $query->getModel();
        $parentAlias = $model->getTable();
        $path = '';

        foreach ($segments as $segment) {
            $path = $path === '' ? $segment : $path.'.'.$segment;
            $relation = $model->{$segment}();
            $related = $relation->getRelated();
            $alias = self::JOIN_PREFIX.static::alias($path);

            if (! isset($this->joins[$path])) {
                if ($relation instanceof BelongsTo) {
                    $first = $alias.'.'.$relation->getOwnerKeyName();
                    $second = $parentAlias.'.'.$relation->getForeignKeyName();
                } else {
                    $first = $alias.'.'.$relation->getForeignKeyName();
                    $second = $parentAlias.'.'.$relation->getLocalKeyName();
                }

                $query->leftJoin($related->getTable().' as '.$alias, function (JoinClause $join) use ($first, $second, $related, $alias): void {
                    $join->on($first, '=', $second);

                    if (in_array(SoftDeletes::class, class_uses_recursive($related), true)) {
                        $join->whereNull($alias.'.'.$related->getDeletedAtColumn());
                    }
                });

                $this->joins[$path] = $alias;
            }

            $model = $related;
            $parentAlias = $alias;
        }

        return $parentAlias;
    }

    protected function applyFilter(Builder $query, array $source, array $filter): void
    {
        $column = $this->qualify($query, $source, $filter['field']);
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
            'in_period' => $this->applyPeriod($query, $column, $value),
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

    protected function applyPeriod(Builder $query, string $column, mixed $period): void
    {
        if (! is_string($period) || ! array_key_exists($period, RelativePeriod::PERIODS)) {
            throw new InvalidArgumentException('Unknown period ['.(is_scalar($period) ? $period : gettype($period)).'].');
        }

        [$start, $end] = RelativePeriod::resolve($period, now());

        // whereDate, not whereBetween: SQLite compares dates as strings
        $query->whereDate($column, '>=', $start->toDateString())
            ->whereDate($column, '<=', $end->toDateString());
    }

    protected function escapeLike(mixed $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $value);
    }
}