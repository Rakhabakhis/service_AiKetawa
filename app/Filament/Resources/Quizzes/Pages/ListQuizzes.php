<?php

namespace App\Filament\Resources\Quizzes\Pages;

use App\Filament\Resources\Quizzes\QuizResource;
use App\Services\Content\DailyQuizChallengeGeneratorService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListQuizzes extends ListRecords
{
    protected static string $resource = QuizResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generate_daily_quiz')
                ->label('Generate Paket Challenge AI')
                ->icon(Heroicon::OutlinedSparkles)
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading('Generate Paket Challenge Kuis AI (10 Soal)')
                ->modalDescription('AI akan membuat 1 paket kuis baru sesuai pengaturan mode publikasi (Langsung Tampil atau Draft Review) di Pengaturan Sistem & AI.')
                ->action(function (DailyQuizChallengeGeneratorService $generator): void {
                    $result = $generator->generateForToday(ignoreDisabledSetting: true, forceAdditional: true);

                    if ($result['quiz_id'] === null) {
                        Notification::make()
                            ->title('Generate Paket Kuis Gagal')
                            ->body($result['message'])
                            ->danger()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title('Paket Challenge Berhasil Dibuat')
                        ->body($result['message'])
                        ->success()
                        ->send();
                }),
            CreateAction::make(),
        ];
    }
}
