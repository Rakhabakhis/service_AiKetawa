<?php

namespace App\Filament\Resources\StaticJokes\Tables;

use App\Enums\AccessLevel;
use App\Models\StaticJoke;
use App\Services\Content\PublicContentCacheService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class StaticJokesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->striped()
            ->paginated([15, 25, 50])
            ->defaultPaginationPageOption(25)
            ->recordUrl(null)
            ->recordActionsColumnLabel('AKSI')
            ->recordActionsAlignment('center')
            ->columns([
                TextColumn::make('category.name')
                    ->label('KATEGORI')
                    ->badge()
                    ->color('info')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->sortable(),
                TextColumn::make('content')
                    ->label('KONTEN')
                    ->limit(68)
                    ->tooltip(fn (StaticJoke $record): string => $record->content)
                    ->wrap(),
                TextColumn::make('source_type')
                    ->label('SUMBER')
                    ->badge()
                    ->alignCenter()
                    ->formatStateUsing(fn (?string $state): string => $state === 'ai_auto' ? 'ai_auto' : 'manual')
                    ->color(fn (?string $state): string => $state === 'ai_auto' ? 'warning' : 'gray')
                    ->tooltip(fn (StaticJoke $record): ?string => $record->source_type === 'ai_auto'
                        ? trim('AI Provider: '.($record->ai_provider ?? '-').($record->generated_for_date ? ' • '.$record->generated_for_date->format('Y-m-d') : ''))
                        : 'Input manual oleh admin')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap']),
                TextColumn::make('access_level')
                    ->label('AKSES')
                    ->badge()
                    ->alignCenter()
                    ->formatStateUsing(fn (AccessLevel $state): string => $state->label())
                    ->color(fn (AccessLevel $state): string => $state->color())
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap']),
                TextColumn::make('publish_state')
                    ->label('STATUS')
                    ->badge()
                    ->alignCenter()
                    ->state(function (StaticJoke $record): string {
                        if ($record->published_at === null) {
                            return 'DRAFT';
                        }

                        return $record->published_at->isFuture() ? 'TERJADWAL' : 'TAYANG';
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'TAYANG' => 'success',
                        'TERJADWAL' => 'info',
                        default => 'warning',
                    })
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap']),
                IconColumn::make('is_daily_featured')
                    ->label('HARIAN')
                    ->boolean()
                    ->alignCenter()
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap']),
                TextColumn::make('likes_count')
                    ->label('LIKES')
                    ->alignCenter()
                    ->fontFamily('mono')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->sortable(),
                TextColumn::make('published_at')
                    ->label('TAYANG_AT')
                    ->dateTime('d/m/y H:i')
                    ->timezone('Asia/Jakarta')
                    ->placeholder('Draft')
                    ->fontFamily('mono')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap aiketawa-compact-date'])
                    ->tooltip(fn (StaticJoke $record): ?string => $record->published_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s').($record->published_at ? ' WIB' : 'Belum dipublikasikan (Draft)'))
                    ->sortable(),
            ])
            ->recordActions([
                Action::make('toggle_publish')
                    ->label(fn (StaticJoke $record): string => $record->published_at === null ? 'Publish' : 'Jadikan Draft')
                    ->iconButton()
                    ->size('xs')
                    ->icon(fn (StaticJoke $record) => $record->published_at === null
                        ? Heroicon::OutlinedCheckCircle
                        : Heroicon::OutlinedEyeSlash)
                    ->color(fn (StaticJoke $record): string => $record->published_at === null ? 'success' : 'gray')
                    ->tooltip(fn (StaticJoke $record): string => $record->published_at === null
                        ? 'Publish joke ini ke halaman publik'
                        : 'Tarik ke Draft (sembunyikan dari publik)')
                    ->action(function (StaticJoke $record): void {
                        $publishing = $record->published_at === null;
                        $record->update([
                            'published_at' => $publishing ? now() : null,
                        ]);

                        Notification::make()
                            ->title($publishing ? 'Joke berhasil dipublikasikan.' : 'Joke dipindahkan ke Draft.')
                            ->success()
                            ->send();
                    }),
                Action::make('toggle_featured')
                    ->label(fn (StaticJoke $record): string => $record->is_daily_featured ? 'Lepas Harian' : 'Set Harian')
                    ->iconButton()
                    ->size('xs')
                    ->icon(fn (StaticJoke $record) => $record->is_daily_featured
                        ? Heroicon::Star
                        : Heroicon::OutlinedStar)
                    ->color(fn (StaticJoke $record): string => $record->is_daily_featured ? 'warning' : 'gray')
                    ->tooltip(fn (StaticJoke $record): string => $record->is_daily_featured
                        ? 'Lepas tanda Jokes Hari Ini'
                        : 'Tandai sebagai Jokes Hari Ini')
                    ->action(function (StaticJoke $record): void {
                        $nextState = ! $record->is_daily_featured;
                        $record->update(['is_daily_featured' => $nextState]);

                        Notification::make()
                            ->title($nextState ? 'Ditandai sebagai Jokes Hari Ini.' : 'Tanda Jokes Hari Ini dilepas.')
                            ->success()
                            ->send();
                    }),
                EditAction::make()
                    ->label('Ubah')
                    ->iconButton()
                    ->tooltip('Ubah Joke')
                    ->size('xs'),
                DeleteAction::make()
                    ->label('Hapus')
                    ->iconButton()
                    ->tooltip('Hapus Joke')
                    ->size('xs'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('publish_selected')
                        ->label('Publish yang dipilih')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->color('success')
                        ->requiresConfirmation()
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            $ids = $records->pluck('id')->all();
                            if ($ids === []) {
                                return;
                            }

                            StaticJoke::query()
                                ->whereIn('id', $ids)
                                ->whereNull('published_at')
                                ->update(['published_at' => now()]);

                            app(PublicContentCacheService::class)->invalidateJokes();

                            Notification::make()
                                ->title(count($ids).' joke terpilih berhasil dipublikasikan.')
                                ->success()
                                ->send();
                        }),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
