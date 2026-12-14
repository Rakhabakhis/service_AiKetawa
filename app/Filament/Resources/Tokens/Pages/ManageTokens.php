<?php

namespace App\Filament\Resources\Tokens\Pages;

use App\Enums\SourceTrigger;
use App\Filament\Resources\Tokens\TokenResource;
use App\Services\Token\TokenService;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;

class ManageTokens extends ManageRecords
{
    protected static string $resource = TokenResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generate_manual')
                ->label('Generate Token Manual')
                ->icon(Heroicon::OutlinedPlus)
                ->color('primary')
                ->schema([
                    TextInput::make('quantity')
                        ->label('Jumlah Token')
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(50)
                        ->default(1)
                        ->required(),
                    TextInput::make('max_uses')
                        ->label('Kuota AI per Token')
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(100)
                        ->default((int) config('aiketawa.token.default_max_uses', 3))
                        ->required(),
                    DateTimePicker::make('expires_at')
                        ->label('Kedaluwarsa (Opsional)')
                        ->timezone('Asia/Jakarta')
                        ->nullable(),
                    Textarea::make('note')
                        ->label('Catatan (Opsional)')
                        ->maxLength(200),
                ])
                ->action(function (array $data, TokenService $tokenService): void {
                    $qty = max(1, min(50, (int) $data['quantity']));
                    $maxUses = (int) $data['max_uses'];
                    $expiresAt = ! empty($data['expires_at'])
                        ? Carbon::parse($data['expires_at'], 'Asia/Jakarta')
                        : null;
                    $metadata = ! empty($data['note']) ? ['note' => $data['note']] : null;

                    $codes = [];
                    for ($i = 0; $i < $qty; $i++) {
                        $codes[] = $tokenService->generate(
                            maxUses: $maxUses,
                            sourceTrigger: SourceTrigger::Manual,
                            expiresAt: $expiresAt,
                            metadata: $metadata,
                        )->code;
                    }

                    $preview = $qty === 1
                        ? "Token dibuat: {$codes[0]}"
                        : "{$qty} token baru berhasil dibuat.";

                    Notification::make()
                        ->title($preview)
                        ->success()
                        ->send();
                }),
        ];
    }
}
