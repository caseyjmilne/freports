<?php

namespace App\Plugins\Freports\Sources;

use Filament\Panel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

class SourceDiscovery
{
    public function discover(Panel $panel, int $maxDepth = 2): array
    {
        $sources = [];

        foreach ($panel->getResources() as $resource) {
            if (Str::startsWith($resource, 'App\\Plugins\\Freports\\')) {
                continue;
            }

            // Only sources the current user can open in the panel.
            // TODO: scheduled runs have no logged-in user; they will need discovery for a specific user.
            if (! $resource::canViewAny()) {
                continue;
            }

            $modelClass = $resource::getModel();

            if (! is_subclass_of($modelClass, Model::class)) {
                continue;
            }

            /** @var Model $model */
            $model = new $modelClass;
            $key = Str::kebab(class_basename($modelClass));

            $sources[$key] = [
                'key' => $key,
                'label' => $resource::getTitleCasePluralModelLabel(),
                'resource' => $resource,
                'model' => $modelClass,
                'table' => $model->getTable(),
                'fields' => $this->fields($panel, $model, $maxDepth),
            ];
        }

        return $sources;
    }

    /**
     * Related models are offered only if the user can view their resource.
     * A model with no resource on the panel has no permissions to check, so it stays available.
     */
    protected function canViewRelated(Panel $panel, Model $related): bool
    {
        $resource = $panel->getModelResource($related);

        return $resource === null || $resource::canViewAny();
    }

    /**
     * Columns of the model, plus columns of related models up to $depthRemaining levels away.
     */
    protected function fields(Panel $panel, Model $model, int $depthRemaining, string $prefix = '', string $labelPrefix = ''): array
    {
        $fields = [];

        foreach ($this->columns($model) as $name => $field) {
            $path = $prefix.$name;

            $fields[$path] = [
                ...$field,
                'name' => $path,
                'label' => $labelPrefix.$field['label'],
            ];
        }

        if ($depthRemaining > 0) {
            foreach ($this->relations($model) as $relationName => $related) {
                if (! $this->canViewRelated($panel, $related)) {
                    continue;
                }

                $fields += $this->fields(
                    $panel,
                    $related,
                    $depthRemaining - 1,
                    $prefix.$relationName.'.',
                    $labelPrefix.Str::headline($relationName).' → ',
                );
            }
        }

        return $fields;
    }

    /**
     * @return array<string, array{label: string, type: string, nullable: bool}>
     */
    protected function columns(Model $model): array
    {
        $hidden = $model->getHidden();
        $casts = $model->getCasts();
        $columns = [];

        foreach (Schema::connection($model->getConnectionName())->getColumns($model->getTable()) as $column) {
            $name = $column['name'];

            // Never expose hidden attributes (passwords, tokens, etc.)
            if (in_array($name, $hidden, true)) {
                continue;
            }

            $columns[$name] = [
                'label' => Str::headline($name),
                'type' => $this->normalizeType($column, $casts[$name] ?? null),
                'nullable' => (bool) $column['nullable'],
            ];
        }

        return $columns;
    }

    /**
     * Single-record relationships with a declared return type.
     *
     * @return array<string, Model>
     */
    protected function relations(Model $model): array
    {
        $relations = [];

        foreach ((new ReflectionClass($model))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isStatic() || $method->getNumberOfParameters() > 0) {
                continue;
            }

            $type = $method->getReturnType();

            if (! $type instanceof ReflectionNamedType || $type->isBuiltin()) {
                continue;
            }

            $returnClass = $type->getName();

            $isSingle = is_a($returnClass, BelongsTo::class, true) || is_a($returnClass, HasOne::class, true);

            if (! $isSingle || is_a($returnClass, MorphTo::class, true)) {
                continue;
            }

            $relations[$method->getName()] = $model->{$method->getName()}()->getRelated();
        }

        return $relations;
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