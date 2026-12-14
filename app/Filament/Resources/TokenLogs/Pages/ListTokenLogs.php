<?php

namespace App\Filament\Resources\TokenLogs\Pages;

use App\Filament\Resources\TokenLogs\TokenLogResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTokenLogs extends ListRecords
{
    protected static string $resource = TokenLogResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
