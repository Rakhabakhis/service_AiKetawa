<?php

namespace App\Filament\Resources\Quizzes\Schemas;

use App\Enums\AccessLevel;
use App\Enums\QuizType;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class QuizForm
{
    public static function configure(Schema $schema): Schema
    {
        $isTrivia = static fn (mixed $raw): bool => ($raw instanceof QuizType ? $raw->value : (string) $raw) === QuizType::Trivia->value;
        $isPersonality = static fn (mixed $raw): bool => ($raw instanceof QuizType ? $raw->value : (string) $raw) === QuizType::Personality->value;

        return $schema->components([
            Section::make('Informasi Kuis')
                ->columns(2)
                ->schema([
                    TextInput::make('title')
                        ->label('Judul Kuis / Challenge')
                        ->required()
                        ->maxLength(200)
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (Set $set, ?string $state) => $set('slug', Str::slug((string) $state))),
                    TextInput::make('slug')
                        ->label('Slug URL')
                        ->required()
                        ->maxLength(160)
                        ->unique(ignoreRecord: true),
                    TextInput::make('theme')
                        ->label('Tema / Topik Paket')
                        ->placeholder('Contoh: Pengetahuan Umum, Sains, Nusantara')
                        ->maxLength(80),
                    TextInput::make('points_per_correct')
                        ->label('Poin per Jawaban Benar')
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(10)
                        ->default(1)
                        ->suffix('poin/soal')
                        ->required(),
                    Select::make('quiz_type')
                        ->label('Tipe Kuis')
                        ->options(collect(QuizType::cases())->mapWithKeys(fn (QuizType $case) => [$case->value => $case->label()])->all())
                        ->default(QuizType::Trivia->value)
                        ->live()
                        ->required(),
                    Select::make('access_level')
                        ->label('Hak Akses')
                        ->options(collect(AccessLevel::cases())->mapWithKeys(fn (AccessLevel $case) => [$case->value => $case->label()])->all())
                        ->default(AccessLevel::TokenActive->value)
                        ->required(),
                    Textarea::make('description')
                        ->label('Deskripsi Singkat')
                        ->rows(2)
                        ->columnSpanFull(),
                    Toggle::make('is_published')
                        ->label('Publikasikan Kuis')
                        ->default(false),
                ]),

            Section::make('Pemetaan Hasil Akhir')
                ->description('Atur pesan hasil berdasarkan rentang skor (Trivia) atau kunci kepribadian (Personality).')
                ->schema([
                    Repeater::make('results_json')
                        ->label('Daftar Hasil Akhir')
                        ->columns(2)
                        ->defaultItems(1)
                        ->schema([
                            TextInput::make('key')
                                ->label('Kunci Hasil (Personality)')
                                ->placeholder('Contoh: satir-kantoran')
                                ->visible(fn (Get $get): bool => $isPersonality($get('../../quiz_type')))
                                ->required(fn (Get $get): bool => $isPersonality($get('../../quiz_type'))),
                            TextInput::make('min_score')
                                ->label('Skor Minimal (Trivia)')
                                ->numeric()
                                ->default(0)
                                ->visible(fn (Get $get): bool => $isTrivia($get('../../quiz_type')))
                                ->required(fn (Get $get): bool => $isTrivia($get('../../quiz_type'))),
                            TextInput::make('max_score')
                                ->label('Skor Maksimal (Trivia)')
                                ->numeric()
                                ->default(5)
                                ->visible(fn (Get $get): bool => $isTrivia($get('../../quiz_type')))
                                ->required(fn (Get $get): bool => $isTrivia($get('../../quiz_type'))),
                            TextInput::make('title')
                                ->label('Judul Hasil')
                                ->required()
                                ->maxLength(150),
                            Textarea::make('description')
                                ->label('Deskripsi Hasil')
                                ->rows(2)
                                ->columnSpanFull(),
                            TextInput::make('punchline')
                                ->label('Punchline Penutup')
                                ->columnSpanFull()
                                ->maxLength(250),
                        ]),
                ]),

            Section::make('Daftar Pertanyaan & Opsi Jawaban')
                ->schema([
                    Repeater::make('questions')
                        ->label('Pertanyaan')
                        ->relationship('questions')
                        ->orderColumn('order_index')
                        ->defaultItems(1)
                        ->schema([
                            Textarea::make('question_text')
                                ->label('Teks Pertanyaan')
                                ->rows(2)
                                ->required(),
                            Repeater::make('options_json')
                                ->label('Opsi Jawaban')
                                ->columns(3)
                                ->minItems(2)
                                ->defaultItems(2)
                                ->schema([
                                    TextInput::make('label')
                                        ->label('Teks Jawaban')
                                        ->required()
                                        ->columnSpan(2),
                                    Toggle::make('is_correct')
                                        ->label('Jawaban Benar (Trivia)')
                                        ->default(false)
                                        ->visible(fn (Get $get): bool => $isTrivia($get('../../../../quiz_type'))),
                                    TextInput::make('result_key')
                                        ->label('Kunci Hasil (Personality)')
                                        ->placeholder('satir-kantoran')
                                        ->visible(fn (Get $get): bool => $isPersonality($get('../../../../quiz_type'))),
                                    TextInput::make('weight')
                                        ->label('Bobot Poin')
                                        ->numeric()
                                        ->default(1)
                                        ->visible(fn (Get $get): bool => $isPersonality($get('../../../../quiz_type'))),
                                ]),
                        ]),
                ]),
        ]);
    }
}
