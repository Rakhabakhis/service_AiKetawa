<?php

namespace App\Filament\Resources\StaticJokes\Pages;

use App\Filament\Resources\StaticJokes\StaticJokeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStaticJokes extends ListRecords
{
    protected static string $resource = StaticJokeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
