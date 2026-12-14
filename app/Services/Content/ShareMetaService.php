<?php

namespace App\Services\Content;

use App\Enums\QuizType;
use App\Models\Quiz;
use App\Models\StaticJoke;
use Illuminate\Support\Str;

class ShareMetaService
{
    /**
     * @return array{title: string, description: string, url: string, whatsapp_url: string}
     */
    public function forStaticJoke(StaticJoke $joke): array
    {
        $url = route('jokes.show', ['slug' => $joke->slug]);
        $snippet = Str::limit(trim($joke->content), 130);
        $categoryName = $joke->category?->name ?? 'Umum';
        $shareText = "{$joke->content}\n\nBaca jokes {$categoryName} lainnya di AI Ketawa: {$url}";

        return [
            'title' => "Jokes {$categoryName} — AI Ketawa",
            'description' => $snippet,
            'url' => $url,
            'whatsapp_url' => 'https://wa.me/?text=' . urlencode($shareText),
        ];
    }

    /**
     * @param  Quiz|array<string, mixed>  $quiz
     * @return array{title: string, description: string, url: string, whatsapp_url: string, matched_result: array<string, mixed>|null}
     */
    public function forQuiz(Quiz|array $quiz, ?string $resultKey = null): array
    {
        $slug = is_array($quiz) ? (string) $quiz['slug'] : $quiz->slug;
        $quizTitle = is_array($quiz) ? (string) $quiz['title'] : $quiz->title;
        $quizDescription = is_array($quiz) ? ($quiz['description'] ?? null) : $quiz->description;
        $quizType = is_array($quiz) ? (string) $quiz['quiz_type'] : $quiz->quiz_type->value;
        $resultsJson = is_array($quiz) ? (array) ($quiz['results_json'] ?? []) : (array) ($quiz->results_json ?? []);

        $baseUrl = route('quizzes.play', ['slug' => $slug]);
        $matchedResult = null;

        if ($quizType === QuizType::Personality->value && filled($resultKey)) {
            foreach ($resultsJson as $item) {
                if (($item['key'] ?? null) === $resultKey) {
                    $matchedResult = $item;
                    break;
                }
            }
        }

        if ($matchedResult !== null) {
            $url = $baseUrl . '?hasil=' . urlencode((string) $resultKey);
            $title = "{$matchedResult['title']} — {$quizTitle} | AI Ketawa";
            $description = trim((string) ($matchedResult['punchline'] ?? $matchedResult['description'] ?? $quizDescription ?? 'Ikuti kuis seru di AI Ketawa!'));
            $shareText = "Hasil kuis \"{$quizTitle}\" aku: {$matchedResult['title']}! {$description}\n\nCoba juga di AI Ketawa: {$url}";

            return [
                'title' => $title,
                'description' => $description,
                'url' => $url,
                'whatsapp_url' => 'https://wa.me/?text=' . urlencode($shareText),
                'matched_result' => $matchedResult,
            ];
        }

        $title = "{$quizTitle} — Kuis AI Ketawa";
        $description = trim((string) ($quizDescription ?? 'Mainkan kuis lucu dan temukan hasilnya di AI Ketawa!'));
        $shareText = "Yuk main kuis \"{$quizTitle}\" di AI Ketawa: {$baseUrl}";

        return [
            'title' => $title,
            'description' => $description,
            'url' => $baseUrl,
            'whatsapp_url' => 'https://wa.me/?text=' . urlencode($shareText),
            'matched_result' => null,
        ];
    }
}
