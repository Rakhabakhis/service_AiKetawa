<?php

namespace App\Filament\Resources\StaticJokes\Pages;

use App\Filament\Resources\StaticJokes\StaticJokeResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditStaticJoke extends EditRecord
{
    protected static string $resource = StaticJokeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
