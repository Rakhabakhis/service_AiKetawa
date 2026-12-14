<?php

namespace App\Filament\Resources\AiApiKeys\Pages;

use App\Filament\Resources\AiApiKeys\AiApiKeyResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageAiApiKeys extends ManageRecords
{
    protected static string $resource = AiApiKeyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
