<?php

namespace App\Plugins\Freports\Resources\ReportResource\Pages;

use App\Plugins\Freports\Charts\ChartData;
use App\Plugins\Freports\Export\ReportExporter;
use App\Plugins\Freports\Query\ReportQueryBuilder;
use App\Plugins\Freports\Query\SummaryBuilder;
use App\Plugins\Freports\Resources\ReportResource;
use App\Plugins\Freports\Support\ColumnStyler;
use App\Plugins\Freports\Support\ReportDefinition;
use App\Plugins\Freports\Support\ValueFormatter;
use App\Plugins\Freports\Widgets\ReportChartWidget;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ViewReport extends Page implements HasTable
{
    use InteractsWithRecord;
    use InteractsWithTable;

    protected const TOTAL_LABEL = 'Total';

    protected static string $resource = ReportResource::class;

    protected string $view = 'freports::view-report';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string|Htmlable
    {
        return $this->record->name;
    }

    public function table(Table $table): Table
    {
        $source = ReportResource::sources()[$this->record->source] ?? abort(404, 'Report source no longer exists.');
        $definition = $this->record->definition;

        // The view shows a message instead of the table
        if ($this->getUnavailableFields() !== []) {
            return $table->records(fn (): array => [])->columns([])->paginated(false);
        }

        if (($definition['type'] ?? 'table') === 'summary') {
            return $this->summaryTable($table, $source, $definition);
        }

        $totals = $definition['totals'] ?? [];
        $groupBy = $definition['group_by'] ?? null;

        $columns = array_map(
            fn (array $column): Column => $this->makeColumn(
                $source['fields'][$column['field']],
                ReportDefinition::columnLabel($column, $source),
                $column['format'],
                in_array($column['field'], $totals, true),
            ),
            ReportDefinition::columns($definition),
        );

        $table = $table
            ->query(fn (): Builder => $this->buildQuery($source, $definition))
            ->columns($columns)
            ->paginated([10, 25, 50, 100])
            ->defaultPaginationPageOption(25);

        if ($groupBy) {
            $table
                ->defaultGroup($this->makeGroup($source, $groupBy, $this->groupCounts($source, $definition, $groupBy)))
                ->groupingSettingsHidden();
        }

        return $table;
    }

    /**
     * Fields the report uses that the user can't access, e.g. a related model
     * whose resource they can't view. The report can't run while any remain.
     *
     * @return list<string>
     */
    public function getUnavailableFields(): array
    {
        return once(function (): array {
            $fields = ReportResource::sources()[$this->record->source]['fields'] ?? [];
            $definition = $this->record->definition;

            $used = [
                ...ReportDefinition::columnFields($definition),
                ...$definition['totals'] ?? [],
                $definition['group_by'] ?? null,
                ...array_column($definition['sorts'] ?? [], 'field'),
                ...array_column($definition['dimensions'] ?? [], 'field'),
                ...array_column($definition['measures'] ?? [], 'field'),
                ...array_column($definition['filters'] ?? [], 'field'),
            ];

            return collect($used)
                ->filter(fn (mixed $field): bool => is_string($field) && $field !== '')
                ->unique()
                ->reject(fn (string $field): bool => array_key_exists($field, $fields))
                ->values()
                ->all();
        });
    }

    // Summary reports

    protected function summaryTable(Table $table, array $source, array $definition): Table
    {
        $summary = app(SummaryBuilder::class);
        $outputColumns = $summary->columns($source, $definition);

        return $table
            ->records(function () use ($summary, $source, $definition, $outputColumns): array {
                $results = $summary->results($source, $definition);
                $records = $results['rows'];

                // Grand total: label in the first column, measures under their own columns
                $totalRow = [];

                foreach ($outputColumns as $index => $column) {
                    $totalRow[$column['key']] = $column['kind'] === 'measure'
                        ? ($results['total'][$column['key']] ?? null)
                        : ($index === 0 ? self::TOTAL_LABEL : null);
                }

                $records[] = $totalRow;

                return collect($records)
                    ->mapWithKeys(fn (array $row, int $index): array => ['row-'.$index => $row])
                    ->all();
            })
            ->columns(array_map(
                fn (array $column): Column => $this->makeSummaryColumn($column),
                $outputColumns,
            ))
            ->paginated(false);
    }

    protected function makeSummaryColumn(array $column): Column
    {
        $textColumn = TextColumn::make($column['key'])
            ->label($column['label'])
            ->formatStateUsing(fn (mixed $state): string => $this->formatSummaryValue($state, $column['type']))
            ->weight(fn (mixed $state): ?FontWeight => $state === self::TOTAL_LABEL ? FontWeight::Bold : null);

        if ($column['kind'] === 'measure') {
            $textColumn->alignEnd();
        }

        return $textColumn;
    }

    protected function formatSummaryValue(mixed $state, string $type): string
    {
        if ($state === self::TOTAL_LABEL) {
            return $state;
        }

        return match ($type) {
            'date' => Carbon::parse($state)->format('Y-m-d H:i'),
            'number' => rtrim(rtrim(number_format((float) $state, 2), '0'), '.'),
            'boolean' => $state ? 'Yes' : 'No',
            default => (string) $state,
        };
    }

    // Table reports

    protected function buildQuery(array $source, array $definition): Builder
    {
        $query = app(ReportQueryBuilder::class)->build($source, $definition);

        // Filament needs each row's primary key, even when it isn't a report column
        $keyName = $query->getModel()->getKeyName();

        if (! in_array($keyName, ReportDefinition::columnFields($definition), true)) {
            $query->addSelect($source['table'].'.'.$keyName);
        }

        return $query;
    }

    /**
     * Row count per group value, in one query.
     *
     * @return array<string, int>
     */
    protected function groupCounts(array $source, array $definition, string $groupBy): array
    {
        $column = ReportQueryBuilder::columnFor($source, $groupBy);

        return app(ReportQueryBuilder::class)
            ->build($source, $definition)
            ->reorder()
            ->toBase()
            ->select($column.' as group_key')
            ->selectRaw('count(*) as aggregate')
            ->groupBy($column)
            ->pluck('aggregate', 'group_key')
            ->map(fn ($count): int => (int) $count)
            ->all();
    }

    protected function makeGroup(array $source, string $field, array $counts): Group
    {
        $column = ReportQueryBuilder::columnFor($source, $field);
        $alias = ReportQueryBuilder::alias($field);

        return Group::make($alias)
            ->label($source['fields'][$field]['label'])
            // The query builder already orders by the group field
            ->orderQueryUsing(fn (Builder $query): Builder => $query)
            ->scopeQueryByKeyUsing(fn (Builder $query, ?string $key): Builder => $key === null
                ? $query->whereNull($column)
                : $query->where($column, $key))
            ->getDescriptionFromRecordUsing(function (Model $record) use ($counts, $alias): string {
                $count = $counts[(string) $record->getAttribute($alias)] ?? 0;

                return $count.' '.str('record')->plural($count);
            })
            ->collapsible();
    }

    protected function makeColumn(array $field, string $label, array $format, bool $withTotal): Column
    {
        $name = ReportQueryBuilder::alias($field['name']);

        // Booleans stay icons unless shown as a badge, then they read "Yes" / "No"
        $column = match (true) {
            $field['type'] === 'boolean' && ($format['badge'] ?? false) => TextColumn::make($name)
                ->formatStateUsing(fn (mixed $state): string => ColumnStyler::badgeKey($state, 'boolean')),
            $field['type'] === 'boolean' => IconColumn::make($name)->boolean(),
            default => TextColumn::make($name),
        };

        $column->label($label);

        if ($column instanceof TextColumn && $field['type'] !== 'boolean') {
            match ($field['type']) {
                'date' => $column->formatStateUsing(fn (mixed $state): string => ValueFormatter::display($state, 'date', $format)),
                'number' => $column
                    ->formatStateUsing(fn (mixed $state): string => ValueFormatter::display($state, 'number', $format))
                    ->alignEnd(),
                default => $column->limit(80),
            };
        }

        if ($withTotal && $field['type'] === 'number') {
            $sum = Sum::make()->label('Total');

            // Columns without a format keep the unformatted total, as before
            if ($format !== []) {
                $sum->formatStateUsing(fn (mixed $state): string => ValueFormatter::display($state, 'number', $format));
            }

            $column->summarize($sum);
        }

        return ColumnStyler::apply($column, $field, $format);
    }

    // Header widgets

    protected function getHeaderWidgets(): array
    {
        $definition = $this->record->definition;

        if (($definition['type'] ?? 'table') !== 'summary' || blank($definition['chart']['type'] ?? null)) {
            return [];
        }

        if ($this->getUnavailableFields() !== []) {
            return [];
        }

        $source = ReportResource::sources()[$this->record->source] ?? null;

        // Nothing chartable (e.g. only min/max of dates): show no chart
        if ($source === null || ChartData::chartableMeasures(app(SummaryBuilder::class)->columns($source, $definition)) === []) {
            return [];
        }

        return [ReportChartWidget::make(['reportId' => $this->record->id])];
    }

    // Header actions

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                Action::make('exportCsv')
                    ->label('CSV')
                    ->action(fn (): StreamedResponse => $this->export('csv')),
                Action::make('exportXlsx')
                    ->label('Excel (XLSX)')
                    ->action(fn (): StreamedResponse => $this->export('xlsx')),
            ])
                ->label('Export')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->button()
                ->visible(fn (): bool => $this->getUnavailableFields() === []),
            EditAction::make(),
        ];
    }

    protected function export(string $format): StreamedResponse
    {
        $source = ReportResource::sources()[$this->record->source] ?? abort(404);

        return app(ReportExporter::class)->export($this->record, $source, $format);
    }
}