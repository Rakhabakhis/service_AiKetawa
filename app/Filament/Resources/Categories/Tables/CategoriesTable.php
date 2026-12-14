<?php

namespace App\Filament\Resources\Categories\Tables;

use App\Models\Category;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CategoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            // Filament v4 tetap merender trigger ini saat reorderable aktif, jadi sembunyikan via atribut + CSS sheet.
            ->reorderRecordsTriggerAction(
                fn (Action $action): Action => $action->extraAttributes([
                    'hidden' => true,
                    'aria-hidden' => 'true',
                    'tabindex' => '-1',
                    'class' => '!hidden',
                ], merge: true)
            )
            ->striped()
            ->paginated([15, 25, 50])
            ->defaultPaginationPageOption(25)
            ->recordUrl(null)
            ->recordActionsColumnLabel('AKSI')
            ->recordActionsAlignment('center')
            ->columns([
                TextColumn::make('sort_order')
                    ->label('URUTAN')
                    ->alignCenter()
                    ->fontFamily('mono')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->sortable(),
                ImageColumn::make('image_path')
                    ->label('IKON')
                    ->disk('public')
                    ->imageSize(28)
                    ->circular()
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap']),
                TextColumn::make('name')
                    ->label('NAMA_KATEGORI')
                    ->weight('bold')
                    ->color('primary'),
                TextColumn::make('slug')
                    ->label('SLUG')
                    ->fontFamily('mono')
                    ->copyable(),
                TextColumn::make('static_jokes_count')
                    ->label('JML_JOKES')
                    ->counts('staticJokes')
                    ->badge()
                    ->alignCenter()
                    ->formatStateUsing(fn (int|string $state): string => ((int) $state).' jokes')
                    ->color(fn (int|string $state): string => (int) $state > 0 ? 'success' : 'warning')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap']),
                TextColumn::make('updated_at')
                    ->label('DIPERBARUI')
                    ->dateTime('d/m/y H:i')
                    ->timezone('Asia/Jakarta')
                    ->fontFamily('mono')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap aiketawa-compact-date'])
                    ->tooltip(fn (Category $record): ?string => $record->updated_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s').' WIB')
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make()
                    ->label('Ubah')
                    ->iconButton()
                    ->tooltip('Ubah Kategori')
                    ->size('xs'),
                DeleteAction::make()
                    ->label('Hapus')
                    ->iconButton()
                    ->tooltip('Hapus Kategori')
                    ->size('xs')
                    ->modalDescription(function (Category $record): string {
                        $jokesCount = $record->staticJokes()->count();
                        if ($jokesCount > 0) {
                            return "Kategori \"{$record->name}\" memiliki {$jokesCount} jokes statis. Menghapus kategori akan melepaskan keterkaitan kategori pada jokes tersebut. Lanjutkan?";
                        }

                        return "Yakin ingin menghapus kategori \"{$record->name}\"?";
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
