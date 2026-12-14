<?php

namespace App\Enums;

enum QuizType: string
{
    case Trivia = 'trivia';
    case Personality = 'personality';

    public function label(): string
    {
        return match ($this) {
            self::Trivia => 'Trivia / Tebak-Tebakan',
            self::Personality => 'Kepribadian / Mood',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Trivia => 'info',
            self::Personality => 'primary',
        };
    }
}
