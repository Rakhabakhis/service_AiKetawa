<?php

namespace App\Filament\Resources\TokenLogs\Pages;

use App\Filament\Resources\TokenLogs\TokenLogResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewTokenLog extends ViewRecord
{
    protected static string $resource = TokenLogResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
