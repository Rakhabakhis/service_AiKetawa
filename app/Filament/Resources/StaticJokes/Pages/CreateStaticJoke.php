<?php

namespace App\Filament\Resources\StaticJokes\Pages;

use App\Filament\Resources\StaticJokes\StaticJokeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStaticJoke extends CreateRecord
{
    protected static string $resource = StaticJokeResource::class;
}
