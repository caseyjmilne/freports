<?php

namespace App\Plugins\Freports\Resources\ReportResource\Pages;

use App\Plugins\Freports\Resources\ReportResource;
use Filament\Resources\Pages\CreateRecord;

class CreateReport extends CreateRecord
{
    protected static string $resource = ReportResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [
            ...ReportResource::toRecordData($data),
            'user_id' => auth()->id(),
        ];
    }
}