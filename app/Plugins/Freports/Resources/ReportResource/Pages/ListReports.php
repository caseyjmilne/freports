<?php

namespace App\Plugins\Freports\Resources\ReportResource\Pages;

use App\Plugins\Freports\Resources\ReportResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListReports extends ListRecords
{
    protected static string $resource = ReportResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}