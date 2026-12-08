<?php

namespace App\Plugins\Freports\Resources\ReportResource\Pages;

use App\Plugins\Freports\Query\ReportQueryBuilder;
use App\Plugins\Freports\Resources\ReportResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use App\Plugins\Freports\Export\ReportExporter;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Support\Icons\Heroicon;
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

        return $table
            ->query(fn (): Builder => $this->buildQuery($source, $definition))
            ->columns(array_map(
                fn (string $name): Column => $this->makeColumn($source['fields'][$name], in_array($name, $totals, true)),
                $definition['columns'],
            ))
            ->paginated([10, 25, 50, 100])
            ->defaultPaginationPageOption(25);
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

    protected function makeColumn(array $field, bool $withTotal): Column
    {
        $name = ReportQueryBuilder::alias($field['name']);

        if ($field['type'] === 'boolean') {
            return IconColumn::make($name)->label($field['label'])->boolean();
        }

        $column = TextColumn::make($name)->label($field['label']);

        return match ($field['type']) {
            'date' => $column->dateTime(),
            'number' => $withTotal ? $column->numeric()->summarize(Sum::make()->label('Total')) : $column->numeric(),
            default => $column->limit(80),
        };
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