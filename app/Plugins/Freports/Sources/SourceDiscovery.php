<?php

namespace App\Plugins\Freports\Sources;

use Filament\Panel;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SourceDiscovery
{
    /**
     * @return array<string, array{
     *     key: string,
     *     label: string,
     *     resource: class-string<Resource>,
     *     model: class-string<Model>,
     *     table: string,
     *     fields: array<string, array{name: string, label: string, type: string, nullable: bool}>
     * }>
     */
    public function discover(Panel $panel): array
    {
        $sources = [];

        foreach ($panel->getResources() as $resource) {
            $modelClass = $resource::getModel();

            if (! is_subclass_of($modelClass, Model::class)) {
                continue;
            }

            /** @var Model $model */
            $model = new $modelClass;
            $table = $model->getTable();
            $key = Str::kebab(class_basename($modelClass));

            $sources[$key] = [
                'key' => $key,
                'label' => $resource::getTitleCasePluralModelLabel(),
                'resource' => $resource,
                'model' => $modelClass,
                'table' => $table,
                'fields' => $this->fields($model, $table),
            ];
        }

        return $sources;
    }

    /**
     * @return array<string, array{name: string, label: string, type: string, nullable: bool}>
     */
    protected function fields(Model $model, string $table): array
    {
        $hidden = $model->getHidden();
        $casts = $model->getCasts();
        $fields = [];

        foreach (Schema::connection($model->getConnectionName())->getColumns($table) as $column) {
            $name = $column['name'];

            // Never expose hidden attributes (passwords, tokens, etc.)
            if (in_array($name, $hidden, true)) {
                continue;
            }

            $fields[$name] = [
                'name' => $name,
                'label' => Str::headline($name),
                'type' => $this->normalizeType($column, $casts[$name] ?? null),
                'nullable' => (bool) $column['nullable'],
            ];
        }

        return $fields;
    }

    protected function normalizeType(array $column, ?string $cast): string
    {
        // Model casts are more reliable than raw column types (e.g. tinyint as boolean)
        if ($cast !== null) {
            $cast = Str::before($cast, ':');

            return match (true) {
                in_array($cast, ['bool', 'boolean'], true) => 'boolean',
                in_array($cast, ['int', 'integer', 'float', 'double', 'real', 'decimal'], true) => 'number',
                in_array($cast, ['date', 'datetime', 'immutable_date', 'immutable_datetime', 'timestamp'], true) => 'date',
                enum_exists($cast) => 'enum',
                default => 'text',
            };
        }

        $type = strtolower($column['type_name']);

        return match (true) {
            in_array($type, ['bool', 'boolean'], true),
            str_starts_with(strtolower($column['type']), 'tinyint(1)') => 'boolean',

            in_array($type, ['int', 'integer', 'bigint', 'smallint', 'mediumint', 'tinyint',
                'int2', 'int4', 'int8', 'decimal', 'numeric', 'float', 'double', 'real',
                'float4', 'float8', 'money'], true) => 'number',

            in_array($type, ['date', 'datetime', 'datetime2', 'timestamp', 'timestamptz',
                'smalldatetime', 'datetimeoffset'], true) => 'date',

            default => 'text',
        };
    }
}