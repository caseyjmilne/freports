<?php

namespace App\Plugins\Freports\Support;

use InvalidArgumentException;

/**
 * Reads parts of a report definition that have more than one stored shape.
 */
class ReportDefinition
{
    /**
     * Table report columns, normalized. Accepts the old shape (field names),
     * the new shape (column objects), or a mix.
     *
     * @return list<array{field: string, label: ?string, format: array<string, mixed>}>
     */
    public static function columns(array $definition): array
    {
        $columns = [];

        foreach ($definition['columns'] ?? [] as $column) {
            if (is_string($column)) {
                $column = ['field' => $column];
            }

            $field = is_array($column) ? ($column['field'] ?? null) : null;

            if (! is_string($field) || $field === '') {
                throw new InvalidArgumentException('Each report column needs a field.');
            }

            $label = is_string($column['label'] ?? null) ? trim($column['label']) : '';

            $columns[] = [
                'field' => $field,
                'label' => $label === '' ? null : $label,
                'format' => is_array($column['format'] ?? null) ? $column['format'] : [],
            ];
        }

        return $columns;
    }

    /**
     * Column field names, in order.
     *
     * @return list<string>
     */
    public static function columnFields(array $definition): array
    {
        return array_column(static::columns($definition), 'field');
    }

    /**
     * The column's custom label, or the source field's label.
     *
     * @param  array{field: string, label: ?string, format?: array<string, mixed>}  $column
     */
    public static function columnLabel(array $column, array $source): string
    {
        return $column['label'] ?? $source['fields'][$column['field']]['label'] ?? $column['field'];
    }
}
