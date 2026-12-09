<?php

namespace App\Plugins\Freports\Resources;

use App\Plugins\Freports\Charts\ChartData;
use App\Plugins\Freports\Filters\RelativePeriod;
use App\Plugins\Freports\Models\Report;
use App\Plugins\Freports\Query\ReportQueryBuilder;
use App\Plugins\Freports\Query\SummaryBuilder;
use App\Plugins\Freports\Resources\ReportResource\Pages\CreateReport;
use App\Plugins\Freports\Resources\ReportResource\Pages\EditReport;
use App\Plugins\Freports\Resources\ReportResource\Pages\ListReports;
use App\Plugins\Freports\Resources\ReportResource\Pages\ViewReport;
use App\Plugins\Freports\Sources\SourceDiscovery;
use App\Plugins\Freports\Support\AutoFormat;
use App\Plugins\Freports\Support\ColumnStyler;
use App\Plugins\Freports\Support\ReportDefinition;
use App\Plugins\Freports\Support\ValueFormatter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class ReportResource extends Resource
{
    protected static ?string $model = Report::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected const DEFAULT_COLUMN_LIMIT = 6;

    protected const NO_VALUE_OPERATORS = ['is_empty', 'is_not_empty', 'is_true', 'is_false'];

    public const TYPES = [
        'table' => 'Table (list of records)',
        'summary' => 'Summary (grouped totals)',
    ];

    public static function form(Schema $schema): Schema
    {
        $hasSource = fn (Get $get): bool => filled($get('source'));
        $isTable = fn (Get $get): bool => filled($get('source')) && $get('type') !== 'summary';
        $isSummary = fn (Get $get): bool => filled($get('source')) && $get('type') === 'summary';

        return $schema
            ->columns(1)
            ->components([
                Section::make('Details')->schema([
                    TextInput::make('name')->required()->maxLength(255),
                    Textarea::make('description')->rows(2),
                    Select::make('type')
                        ->options(self::TYPES)
                        ->default('table')
                        ->required()
                        ->live(),
                    Select::make('source')
                        ->options(collect(static::sources())->mapWithKeys(fn (array $source): array => [$source['key'] => $source['label']]))
                        ->required()
                        ->live()
                        ->afterStateUpdated(function (Set $set, ?string $state): void {
                            // Only runs when the user changes the source, never when an existing report is loaded
                            $set('columns', static::columnRows($state, static::ownColumnFields($state)));
                            $set('totals', []);
                            $set('group_by', null);
                            $set('dimensions', []);
                            $set('measures', []);
                            $set('filters', []);
                            $set('sorts', []);
                        }),
                ]),

                // Table reports

                Section::make('Columns')->visible($isTable)->headerActions([
                    Action::make('addColumns')
                        ->label('Add columns')
                        ->icon(Heroicon::OutlinedPlus)
                        ->link()
                        ->visible(fn (Get $schemaGet): bool => filled($schemaGet('source')))
                        ->modalHeading('Add columns')
                        ->modalSubmitActionLabel('Add')
                        ->schema(fn (Get $schemaGet): array => [
                            CheckboxList::make('fields')
                                ->hiddenLabel()
                                ->options(array_diff_key(
                                    static::fieldOptions($schemaGet('source')),
                                    array_flip(static::repeaterFields($schemaGet('columns'))),
                                ))
                                ->required()
                                ->searchable()
                                ->bulkToggleable()
                                ->columns(3),
                        ])
                        ->action(function (array $data, Get $schemaGet, Set $schemaSet): void {
                            $columns = $schemaGet('columns') ?? [];
                            $present = static::repeaterFields($columns);

                            // Append in source field order, skipping fields already in the repeater
                            $new = array_values(array_filter(
                                array_keys(static::fieldOptions($schemaGet('source'))),
                                fn (string $field): bool => in_array($field, $data['fields'] ?? [], true) && ! in_array($field, $present, true),
                            ));

                            $schemaSet('columns', [...$columns, ...static::columnRows($schemaGet('source'), $new)]);
                        }),
                ])->schema([
                    Repeater::make('columns')
                        ->hiddenLabel()
                        ->schema([
                            Select::make('field')
                                ->options(fn (Get $get): array => static::fieldOptions($get('../../source')))
                                ->required()
                                ->distinct()
                                ->live()
                                ->afterStateUpdated(fn (Set $set, Get $get, ?string $state) => $set('format', static::suggestedColumnFormat($get('../../source'), $state))),
                            TextInput::make('label')
                                ->placeholder(fn (Get $get): ?string => static::fieldOptions($get('../../source'))[$get('field')] ?? null)
                                ->maxLength(255)
                                ->live(onBlur: true),
                            Section::make('Format')
                                ->collapsible()
                                ->collapsed()
                                ->compact()
                                ->columnSpanFull()
                                ->schema([
                                    Fieldset::make('Number')
                                        ->columns(3)
                                        ->visible(fn (Get $get): bool => static::columnType($get) === 'number')
                                        ->schema([
                                            Select::make('format.decimals')
                                                ->label('Decimals')
                                                ->options(array_combine(range(0, 6), array_map('strval', range(0, 6))))
                                                ->placeholder('Automatic')
                                                ->visible(fn (Get $get): bool => static::fieldType($get('../../source'), $get('field')) === 'number'),
                                            Toggle::make('format.thousands')
                                                ->label('Thousands separator')
                                                ->default(true)
                                                ->inline(false)
                                                ->visible(fn (Get $get): bool => static::fieldType($get('../../source'), $get('field')) === 'number'),
                                            Select::make('format.divide_by')
                                                ->label('Divide by')
                                                ->options(array_combine(ValueFormatter::DIVIDE_BY, array_map('strval', ValueFormatter::DIVIDE_BY)))
                                                ->placeholder('None')
                                                ->visible(fn (Get $get): bool => static::fieldType($get('../../source'), $get('field')) === 'number'),
                                        ]),
                                    Fieldset::make('Date')
                                        ->columns(3)
                                        ->visible(fn (Get $get): bool => static::columnType($get) === 'date')
                                        ->schema([
                                            Select::make('format.date')
                                                ->label('Display')
                                                ->options(ValueFormatter::DATE_PRESETS)
                                                ->placeholder('Date and time')
                                                ->live()
                                                ->visible(fn (Get $get): bool => static::fieldType($get('../../source'), $get('field')) === 'date'),
                                            TextInput::make('format.custom')
                                                ->label('Custom format')
                                                ->maxLength(30)
                                                ->required()
                                                ->helperText('PHP date format, e.g. "M j, Y" shows Dec 9, 2026')
                                                ->visible(fn (Get $get): bool => static::fieldType($get('../../source'), $get('field')) === 'date'
                                                    && $get('format.date') === 'custom'),
                                        ]),
                                    // One prefix/suffix pair for numbers and text, so no two fields share a state path
                                    Fieldset::make('Text')
                                        ->label(fn (Get $get): string => static::columnType($get) === 'number' ? 'Prefix and suffix' : 'Text')
                                        ->columns(3)
                                        ->visible(fn (Get $get): bool => in_array(static::columnType($get), [...ColumnStyler::TEXT_TYPES, 'number'], true))
                                        ->schema([
                                            TextInput::make('format.limit')
                                                ->label('Limit (characters)')
                                                ->numeric()
                                                ->integer()
                                                ->minValue(1)
                                                ->placeholder('80')
                                                ->visible(fn (Get $get): bool => in_array(static::columnType($get), ColumnStyler::TEXT_TYPES, true)),
                                            TextInput::make('format.prefix')
                                                ->label('Prefix')
                                                ->maxLength(10),
                                            TextInput::make('format.suffix')
                                                ->label('Suffix')
                                                ->maxLength(10),
                                        ]),
                                    Fieldset::make('Style')
                                        ->columns(3)
                                        ->schema([
                                            Select::make('format.color')
                                                ->label('Color')
                                                ->options(ColumnStyler::COLORS)
                                                ->placeholder('Default'),
                                            Select::make('format.size')
                                                ->label('Size')
                                                ->options(ColumnStyler::SIZES)
                                                ->placeholder('Default'),
                                            Select::make('format.weight')
                                                ->label('Weight')
                                                ->options(ColumnStyler::WEIGHTS)
                                                ->placeholder('Default'),
                                            Select::make('format.icon')
                                                ->label('Icon')
                                                ->options(fn (): array => ColumnStyler::iconOptions())
                                                ->searchable()
                                                ->placeholder('None')
                                                ->live(),
                                            Select::make('format.icon_position')
                                                ->label('Icon position')
                                                ->options(ColumnStyler::ICON_POSITIONS)
                                                ->placeholder('Before')
                                                ->visible(fn (Get $get): bool => filled($get('format.icon'))),
                                            Toggle::make('format.copyable')
                                                ->label('Copy on click')
                                                ->inline(false),
                                        ]),
                                    Fieldset::make('Badge')
                                        ->columns(1)
                                        ->visible(fn (Get $get): bool => in_array(static::columnType($get), ColumnStyler::BADGE_TYPES, true))
                                        ->schema([
                                            Toggle::make('format.badge')
                                                ->label('Show as badge')
                                                ->helperText('Values without a colour below use the Style colour, or gray.')
                                                ->live(),
                                            Repeater::make('format.badge_colors')
                                                ->label('Badge colours')
                                                ->schema([
                                                    TextInput::make('value')
                                                        ->required()
                                                        ->maxLength(255),
                                                    Select::make('color')
                                                        ->options(ColumnStyler::COLORS)
                                                        ->required(),
                                                ])
                                                ->columns(2)
                                                ->defaultItems(0)
                                                ->addActionLabel('Add value')
                                                ->visible(fn (Get $get): bool => (bool) $get('format.badge')),
                                        ]),
                                ]),
                        ])
                        ->columns(2)
                        ->reorderable()
                        ->collapsible()
                        ->itemLabel(fn (array $state, Get $get): ?string => filled($state['label'] ?? null)
                            ? $state['label']
                            : (static::fieldOptions($get('source'))[$state['field'] ?? ''] ?? null))
                        ->minItems(1)
                        ->defaultItems(1)
                        ->addActionLabel('Add column'),
                    CheckboxList::make('totals')
                        ->label('Show totals for')
                        ->options(fn (Get $get): array => static::fieldOptions($get('source'), 'number'))
                        ->columns(3),
                ]),

                Section::make('Grouping')->visible($isTable)->schema([
                    Select::make('group_by')
                        ->label('Group rows by')
                        ->options(fn (Get $get): array => static::fieldOptions($get('source')))
                        ->placeholder('No grouping'),
                ]),

                // Summary reports

                Section::make('Summary')->visible($isSummary)->schema([
                    Repeater::make('dimensions')
                        ->label('Group by')
                        ->schema([
                            Select::make('field')
                                ->options(fn (Get $get): array => static::fieldOptions($get('../../source')))
                                ->required()
                                ->live()
                                ->afterStateUpdated(fn (Set $set) => $set('period', null)),
                            Select::make('period')
                                ->options(collect(SummaryBuilder::PERIODS)->mapWithKeys(fn (string $period): array => [$period => Str::headline($period)])->all())
                                ->placeholder('Exact value')
                                ->visible(fn (Get $get): bool => static::fieldType($get('../../source'), $get('field')) === 'date'),
                        ])
                        ->columns(2)
                        ->minItems(1)
                        ->maxItems(2)
                        ->defaultItems(1)
                        ->addActionLabel('Add group'),
                    Repeater::make('measures')
                        ->label('Values')
                        ->schema([
                            Select::make('function')
                                ->options(SummaryBuilder::FUNCTION_LABELS)
                                ->required()
                                ->live()
                                ->afterStateUpdated(fn (Set $set) => $set('field', null)),
                            Select::make('field')
                                ->options(fn (Get $get): array => static::fieldOptions($get('../../source'), SummaryBuilder::FUNCTIONS[$get('function')] ?? []))
                                ->required()
                                ->visible(fn (Get $get): bool => filled($get('function')) && $get('function') !== 'count'),
                        ])
                        ->columns(2)
                        ->minItems(1)
                        ->defaultItems(1)
                        ->addActionLabel('Add value'),
                ]),

                Section::make('Chart')->visible($isSummary)->schema([
                    Select::make('chart_type')
                        ->label('Chart type')
                        ->options(ChartData::TYPES)
                        ->placeholder('None')
                        ->helperText('Shown above the summary table. With one group, bar and line charts draw every value. With two groups, they draw one series per value of the second group, using the first value only. Pie and doughnut charts use the first group and the first value only. Minimum and maximum of dates are not charted. Only the first '.ChartData::LABEL_LIMIT.' groups are shown.'),
                ]),

                // Both types

                Section::make('Filters')->visible($hasSource)->schema([
                    Repeater::make('filters')
                        ->hiddenLabel()
                        ->schema([
                            Select::make('field')
                                ->options(fn (Get $get): array => static::fieldOptions($get('../../source')))
                                ->required()
                                ->live()
                                ->afterStateUpdated(fn (Set $set) => $set('operator', null)),
                            Select::make('operator')
                                ->options(fn (Get $get): array => static::operatorOptions($get('../../source'), $get('field')))
                                ->required()
                                ->live(),
                            TextInput::make('value')
                                ->label(fn (Get $get): string => $get('operator') === 'between' ? 'From' : 'Value')
                                ->helperText(fn (Get $get): ?string => $get('operator') === 'in' ? 'Separate values with commas' : null)
                                ->visible(fn (Get $get): bool => filled($get('operator')) && ! in_array($get('operator'), [...self::NO_VALUE_OPERATORS, 'in_period'], true)),
                            Select::make('period')
                                ->options(RelativePeriod::PERIODS)
                                ->required()
                                ->visible(fn (Get $get): bool => $get('operator') === 'in_period'),
                            TextInput::make('value_to')
                                ->label('To')
                                ->visible(fn (Get $get): bool => $get('operator') === 'between'),
                        ])
                        ->columns(4)
                        ->defaultItems(0)
                        ->addActionLabel('Add filter'),
                ]),

                Section::make('Sorting')->visible($isTable)->schema([
                    Repeater::make('sorts')
                        ->hiddenLabel()
                        ->schema([
                            Select::make('field')
                                ->options(fn (Get $get): array => static::fieldOptions($get('../../source')))
                                ->required(),
                            Select::make('direction')
                                ->options(['asc' => 'Ascending', 'desc' => 'Descending'])
                                ->default('asc')
                                ->required(),
                        ])
                        ->columns(2)
                        ->defaultItems(0)
                        ->maxItems(3)
                        ->addActionLabel('Add sort'),
                ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('source')
                    ->formatStateUsing(fn (string $state): string => static::sources()[$state]['label'] ?? $state),
                TextColumn::make('definition.type')
                    ->label('Type')
                    ->default('table')
                    ->formatStateUsing(fn (?string $state): string => Str::headline($state ?? 'table'))
                    ->badge(),
                TextColumn::make('updated_at')->dateTime()->sortable(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->ownedBy(auth()->id());
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReports::route('/'),
            'create' => CreateReport::route('/create'),
            'view' => ViewReport::route('/{record}'),
            'edit' => EditReport::route('/{record}/edit'),
        ];
    }

    public static function sources(): array
    {
        return once(fn (): array => app(SourceDiscovery::class)->discover(Filament::getCurrentOrDefaultPanel()));
    }

    /**
     * @param  string|list<string>|null  $types  Limit to these field types
     */
    protected static function fieldOptions(?string $source, string|array|null $types = null): array
    {
        $types = (array) $types;

        return collect(static::sources()[$source]['fields'] ?? [])
            ->when($types !== [], fn ($fields) => $fields->whereIn('type', $types))
            ->mapWithKeys(fn (array $field): array => [$field['name'] => $field['label']])
            ->all();
    }

    /**
     * Up to DEFAULT_COLUMN_LIMIT fields of the source's own model, in table order. Skips
     * relationship fields, the primary key, foreign keys and timestamps.
     *
     * @return list<string>
     */
    protected static function ownColumnFields(?string $source): array
    {
        $source = static::sources()[$source] ?? null;

        if ($source === null) {
            return [];
        }

        $keyName = (new $source['model'])->getKeyName();

        $fields = array_filter(
            array_keys($source['fields']),
            fn (string $field): bool => ! str_contains($field, '.')
                && $field !== $keyName
                && ! str_ends_with($field, '_id')
                && ! in_array($field, ['created_at', 'updated_at', 'deleted_at'], true),
        );

        return array_slice(array_values($fields), 0, self::DEFAULT_COLUMN_LIMIT);
    }

    /**
     * Repeater items for the given fields, with empty labels and suggested formats.
     *
     * @param  list<string>  $fields
     * @return array<string, array{field: string, label: null, format: array<string, mixed>}>
     */
    protected static function columnRows(?string $source, array $fields): array
    {
        return collect($fields)
            ->mapWithKeys(fn (string $field): array => [(string) Str::uuid() => ['field' => $field, 'label' => null, 'format' => static::suggestedColumnFormat($source, $field)]])
            ->all();
    }

    /**
     * Field names currently in the columns repeater.
     *
     * @return list<string>
     */
    protected static function repeaterFields(?array $columns): array
    {
        return array_values(array_filter(array_column($columns ?? [], 'field')));
    }

    /**
     * Form state for a newly added column: the defaults plus any AutoFormat suggestion.
     *
     * @return array<string, mixed>
     */
    protected static function suggestedColumnFormat(?string $source, ?string $field): array
    {
        $definition = static::sources()[$source]['fields'][$field] ?? null;

        return [
            ...static::defaultColumnFormat(),
            ...($definition === null ? [] : AutoFormat::suggest($definition)),
        ];
    }

    /**
     * Form defaults for a column's format.
     *
     * @return array<string, mixed>
     */
    protected static function defaultColumnFormat(): array
    {
        return ['thousands' => true];
    }

    /**
     * A column's format as stored: only the keys for the field's type, without empty values.
     *
     * @return array<string, mixed>
     */
    protected static function columnFormat(?string $source, string $field, array $format): array
    {
        $type = static::fieldType($source, $field);
        $text = fn (string $key): ?string => filled($format[$key] ?? null) ? trim((string) $format[$key]) : null;

        $typed = match ($type) {
            'number' => [
                'decimals' => is_numeric($format['decimals'] ?? null) ? (int) $format['decimals'] : null,
                'thousands' => array_key_exists('thousands', $format) ? (bool) $format['thousands'] : null,
                'prefix' => $text('prefix'),
                'suffix' => $text('suffix'),
                'divide_by' => is_numeric($format['divide_by'] ?? null) ? (int) $format['divide_by'] : null,
            ],
            'date' => [
                'date' => $format['date'] ?? null,
                'custom' => ($format['date'] ?? null) === 'custom' ? $text('custom') : null,
            ],
            'text', 'enum' => [
                'limit' => is_numeric($format['limit'] ?? null) && (int) $format['limit'] > 0 ? (int) $format['limit'] : null,
                'prefix' => $text('prefix'),
                'suffix' => $text('suffix'),
            ],
            default => [],
        };

        $icon = $text('icon');

        $style = [
            'icon' => $icon,
            'icon_position' => $icon !== null ? ($format['icon_position'] ?? null) : null,
            'color' => $format['color'] ?? null,
            'size' => $format['size'] ?? null,
            'weight' => $format['weight'] ?? null,
            // Off is the default, so only "on" is stored
            'copyable' => ($format['copyable'] ?? false) ? true : null,
        ];

        $badge = [];

        if (in_array($type, ColumnStyler::BADGE_TYPES, true) && ($format['badge'] ?? false)) {
            $pairs = collect($format['badge_colors'] ?? [])
                ->filter(fn (mixed $pair): bool => is_array($pair) && filled($pair['value'] ?? null) && filled($pair['color'] ?? null))
                ->map(fn (array $pair): array => ['value' => trim((string) $pair['value']), 'color' => $pair['color']])
                ->values()
                ->all();

            $badge = ['badge' => true, 'badge_colors' => $pairs === [] ? null : $pairs];
        }

        return array_filter([...$typed, ...$style, ...$badge], fn (mixed $value): bool => $value !== null && $value !== '');
    }

    /**
     * The field type of the column row being edited (inside the columns repeater).
     */
    protected static function columnType(Get $get): ?string
    {
        return static::fieldType($get('../../source'), $get('field'));
    }

    protected static function fieldType(?string $source, ?string $field): ?string
    {
        return static::sources()[$source]['fields'][$field]['type'] ?? null;
    }

    protected static function operatorOptions(?string $source, ?string $field): array
    {
        $type = static::fieldType($source, $field);

        return collect(ReportQueryBuilder::OPERATORS[$type] ?? [])
            ->mapWithKeys(fn (string $operator): array => [$operator => match ($operator) {
                'in_period' => 'Is in period',
                default => Str::headline($operator),
            }])
            ->all();
    }

    /**
     * Form state → database record.
     */
    public static function toRecordData(array $data): array
    {
        $filters = collect($data['filters'] ?? [])->values()->map(function (array $filter): array {
            $operator = $filter['operator'];

            $definition = ['field' => $filter['field'], 'operator' => $operator];

            if (! in_array($operator, self::NO_VALUE_OPERATORS, true)) {
                $definition['value'] = match ($operator) {
                    'between' => [$filter['value'] ?? null, $filter['value_to'] ?? null],
                    'in' => array_map('trim', explode(',', (string) ($filter['value'] ?? ''))),
                    'in_period' => $filter['period'] ?? null,
                    default => $filter['value'] ?? null,
                };
            }

            return $definition;
        })->all();

        return [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'source' => $data['source'],
            'definition' => [
                'type' => $data['type'] ?? 'table',
                'columns' => collect($data['columns'] ?? [])
                    ->values()
                    ->filter(fn (array $column): bool => filled($column['field'] ?? null))
                    ->map(fn (array $column): array => [
                        'field' => $column['field'],
                        'label' => filled($column['label'] ?? null) ? trim($column['label']) : null,
                        'format' => static::columnFormat($data['source'] ?? null, $column['field'], $column['format'] ?? []),
                    ])
                    ->values()
                    ->all(),
                'totals' => array_values($data['totals'] ?? []),
                'group_by' => $data['group_by'] ?? null,
                'dimensions' => collect($data['dimensions'] ?? [])->values()->map(fn (array $dimension): array => [
                    'field' => $dimension['field'],
                    'period' => $dimension['period'] ?? null,
                ])->all(),
                'measures' => collect($data['measures'] ?? [])->values()->map(fn (array $measure): array => [
                    'function' => $measure['function'],
                    'field' => $measure['function'] === 'count' ? null : ($measure['field'] ?? null),
                ])->all(),
                'filters' => $filters,
                'sorts' => collect($data['sorts'] ?? [])->values()->all(),
                'chart' => ($data['type'] ?? 'table') === 'summary' && filled($data['chart_type'] ?? null)
                    ? ['type' => $data['chart_type']]
                    : null,
            ],
        ];
    }

    /**
     * Database record → form state.
     */
    public static function toFormData(array $data): array
    {
        $definition = $data['definition'] ?? [];

        $filters = collect($definition['filters'] ?? [])->map(function (array $filter): array {
            $value = $filter['value'] ?? null;

            return match ($filter['operator']) {
                'between' => [...$filter, 'value' => $value[0] ?? null, 'value_to' => $value[1] ?? null],
                'in' => [...$filter, 'value' => implode(', ', (array) $value)],
                'in_period' => [...$filter, 'value' => null, 'period' => $value],
                default => $filter,
            };
        })->all();

        return [
            ...$data,
            'type' => $definition['type'] ?? 'table',
            'columns' => array_map(fn (array $column): array => [
                ...$column,
                'format' => [...static::defaultColumnFormat(), ...$column['format']],
            ], ReportDefinition::columns($definition)),
            'totals' => $definition['totals'] ?? [],
            'group_by' => $definition['group_by'] ?? null,
            'dimensions' => $definition['dimensions'] ?? [],
            'measures' => $definition['measures'] ?? [],
            'filters' => $filters,
            'sorts' => $definition['sorts'] ?? [],
            'chart_type' => $definition['chart']['type'] ?? null,
        ];
    }
}