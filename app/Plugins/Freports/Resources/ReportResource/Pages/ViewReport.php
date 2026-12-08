<?php

namespace App\Plugins\Freports\Resources\ReportResource\Pages;

use App\Plugins\Freports\Export\ReportExporter;
use App\Plugins\Freports\Query\ReportQueryBuilder;
use App\Plugins\Freports\Resources\ReportResource;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\Summarizers\Count;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ViewReport extends Page implements HasTable
{
    use InteractsWithRecord;
    use InteractsWithTable;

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
        $totals = $definition['totals'] ?? [];
        $groupBy = $definition['group_by'] ?? null;

        $columns = [];

        foreach (array_values($definition['columns']) as $index => $name) {
            $columns[] = $this->makeColumn(
                $source['fields'][$name],
                withTotal: in_array($name, $totals, true),
                withCount: $groupBy !== null && $index === 0,
            );
        }

        $table = $table
            ->query(fn (): Builder => $this->buildQuery($source, $definition))
            ->columns($columns)
            ->paginated([10, 25, 50, 100])
            ->defaultPaginationPageOption(25);

        if ($groupBy) {
            $table
                ->defaultGroup($this->makeGroup($source, $groupBy))
                ->groupingSettingsHidden();
        }

        return $table;
    }

    protected function buildQuery(array $source, array $definition): Builder
    {
        $query = app(ReportQueryBuilder::class)->build($source, $definition);

        // Filament needs each row's primary key, even when it isn't a report column
        $keyName = $query->getModel()->getKeyName();

        if (! in_array($keyName, $definition['columns'], true)) {
            $query->addSelect($source['table'].'.'.$keyName);
        }

        return $query;
    }

    protected function makeGroup(array $source, string $field): Group
    {
        $column = ReportQueryBuilder::columnFor($source, $field);

        return Group::make(ReportQueryBuilder::alias($field))
            ->label($source['fields'][$field]['label'])
            // The query builder already orders by the group field
            ->orderQueryUsing(fn (Builder $query): Builder => $query)
            ->scopeQueryByKeyUsing(fn (Builder $query, ?string $key): Builder => $key === null
                ? $query->whereNull($column)
                : $query->where($column, $key))
            ->collapsible();
    }

    protected function makeColumn(array $field, bool $withTotal, bool $withCount): Column
    {
        $name = ReportQueryBuilder::alias($field['name']);

        $column = $field['type'] === 'boolean'
            ? IconColumn::make($name)->boolean()
            : TextColumn::make($name);

        $column->label($field['label']);

        if ($column instanceof TextColumn) {
            match ($field['type']) {
                'date' => $column->dateTime(),
                'number' => $column->numeric(),
                default => $column->limit(80),
            };
        }

        $summarizers = [];

        if ($withCount) {
            $summarizers[] = Count::make()->label('Count');
        }

        if ($withTotal && $field['type'] === 'number') {
            $summarizers[] = Sum::make()->label('Total');
        }

        if ($summarizers !== []) {
            $column->summarize($summarizers);
        }

        return $column;
    }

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
                ->button(),
            EditAction::make(),
        ];
    }

    protected function export(string $format): StreamedResponse
    {
        $source = ReportResource::sources()[$this->record->source] ?? abort(404);

        return app(ReportExporter::class)->export($this->record, $source, $format);
    }
}