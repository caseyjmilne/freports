<?php

namespace App\Plugins\Freports\Resources\ReportResource\Pages;

use App\Plugins\Freports\Resources\ReportResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditReport extends EditRecord
{
    protected static string $resource = ReportResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return ReportResource::toFormData($data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return ReportResource::toRecordData($data);
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }

    protected function getSavedNotification(): ?Notification
    {
        return parent::getSavedNotification()?->actions([
            Action::make('view')
                ->label('View report')
                ->url(ReportResource::getUrl('view', ['record' => $this->getRecord()]))
                ->button(),
        ]);
    }
}
