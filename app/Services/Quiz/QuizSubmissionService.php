<?php

namespace App\Services\Quiz;

use App\Enums\QuizType;
use App\Models\QuizAttempt;
use App\Models\Token;
use App\Services\Leaderboard\LeaderboardService;
use Illuminate\Support\Facades\DB;

/**
 * Performs tamper-proof server-side grading (default 1 point per correct answer),
 * builds per-question review feedback, and enforces 1 point claim per quiz per subscriber_hash.
 */
class QuizSubmissionService
{
    public function __construct(
        private readonly LeaderboardService $leaderboardService,
    ) {}

    /**
     * @param  array<string, mixed>  $quizDetail
     * @param  array<int|string, int|string>  $submittedAnswers  Map of question_id => selected_option_index
     * @return array<string, mixed>
     */
    public function submit(array $quizDetail, array $submittedAnswers, ?Token $token = null): array
    {
        $questions = is_array($quizDetail['questions'] ?? null) ? $quizDetail['questions'] : [];
        $totalQuestions = count($questions);
        $isPersonality = ($quizDetail['quiz_type'] ?? '') === QuizType::Personality->value;
        $pointsPerCorrect = max(1, (int) ($quizDetail['points_per_correct'] ?? 1));
        $resultsJson = is_array($quizDetail['results_json'] ?? null) ? $quizDetail['results_json'] : [];

        $normalizedAnswers = [];
        foreach ($submittedAnswers as $qId => $optIdx) {
            if (is_numeric($qId) && is_numeric($optIdx)) {
                $normalizedAnswers[(int) $qId] = (int) $optIdx;
            }
        }

        $correctCount = 0;
        $review = [];
        $personalityTally = [];

        foreach ($questions as $question) {
            $qId = (int) $question['id'];
            $options = is_array($question['options_json'] ?? null) ? array_values($question['options_json']) : [];
            $selectedIndex = $normalizedAnswers[$qId] ?? null;
            $selectedOpt = ($selectedIndex !== null && isset($options[$selectedIndex])) ? $options[$selectedIndex] : null;

            if ($isPersonality) {
                $resKey = is_array($selectedOpt) ? ($selectedOpt['result_key'] ?? null) : null;
                if (is_string($resKey) && $resKey !== '') {
                    $weight = is_numeric($selectedOpt['weight'] ?? null) ? (int) $selectedOpt['weight'] : 1;
                    $personalityTally[$resKey] = ($personalityTally[$resKey] ?? 0) + $weight;
                }
                continue;
            }

            $correctIndex = null;
            $correctLabel = null;
            foreach ($options as $idx => $opt) {
                if (! empty($opt['is_correct'])) {
                    $correctIndex = (int) $idx;
                    $correctLabel = (string) ($opt['label'] ?? '');
                    break;
                }
            }

            $isCorrect = $selectedIndex !== null && $correctIndex !== null && $selectedIndex === $correctIndex;
            if ($isCorrect) {
                $correctCount++;
            }

            $review[] = [
                'question_id' => $qId,
                'question_text' => (string) ($question['question_text'] ?? ''),
                'selected_index' => $selectedIndex,
                'selected_label' => is_array($selectedOpt) ? (string) ($selectedOpt['label'] ?? '') : null,
                'correct_index' => $correctIndex,
                'correct_label' => $correctLabel,
                'is_correct' => $isCorrect,
            ];
        }

        if ($isPersonality) {
            arsort($personalityTally);
            $topKey = array_key_first($personalityTally);
            $matched = collect($resultsJson)->firstWhere('key', $topKey) ?? ($resultsJson[0] ?? [
                'key' => $topKey ?? 'unik',
                'title' => 'Selera Humormu Unik!',
                'description' => 'Kombinasi jawabanmu bikin AI kami ikutan mikir.',
                'punchline' => 'Lanjutkan ke challenge lainnya untuk kumpulkan poin!',
            ]);
            $earnedPoints = $pointsPerCorrect;
            $scoreText = null;
        } else {
            $earnedPoints = $correctCount * $pointsPerCorrect;
            $scoreText = "{$correctCount}/{$totalQuestions}";

            $matched = collect($resultsJson)->first(function ($item) use ($correctCount, $totalQuestions): bool {
                $min = (int) ($item['min_score'] ?? 0);
                $max = (int) ($item['max_score'] ?? $totalQuestions);

                return $correctCount >= $min && $correctCount <= $max;
            }) ?? [
                'title' => "Skor Kamu {$correctCount}/{$totalQuestions}!",
                'description' => $correctCount >= (int) ceil($totalQuestions * 0.7)
                    ? 'Mantap! Pengetahuanmu luas dan tajam.'
                    : 'Lumayan banget! Coba paket challenge berikutnya untuk tambahan poin.',
                'punchline' => "Kamu meraih {$earnedPoints} poin dari paket ini.",
            ];
        }

        $awardedNow = 0;
        $alreadyCompleted = false;
        $previousPoints = null;
        $reason = 'no_subscriber_identity';

        if ($token && filled($token->subscriber_hash) && $this->leaderboardService->isEnabled()) {
            $quizId = (int) $quizDetail['id'];
            $subHash = (string) $token->subscriber_hash;
            $subLabel = $token->subscriber_label;

            $outcome = DB::transaction(function () use (
                $quizId,
                $subHash,
                $subLabel,
                $correctCount,
                $totalQuestions,
                $earnedPoints,
                $normalizedAnswers,
            ): array {
                $existing = QuizAttempt::query()
                    ->where('quiz_id', $quizId)
                    ->where('subscriber_hash', $subHash)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    return [
                        'already_completed' => true,
                        'awarded' => 0,
                        'previous_points' => $existing->points_awarded,
                    ];
                }

                QuizAttempt::query()->create([
                    'quiz_id' => $quizId,
                    'subscriber_hash' => $subHash,
                    'correct_count' => $correctCount,
                    'total_questions' => $totalQuestions,
                    'points_awarded' => $earnedPoints,
                    'answers_json' => $normalizedAnswers,
                    'completed_at' => now(),
                ]);

                DB::afterCommit(function () use ($subHash, $subLabel, $earnedPoints): void {
                    $this->leaderboardService->awardPoints(
                        subscriberHash: $subHash,
                        subscriberLabel: $subLabel,
                        points: $earnedPoints,
                        quizzesCompletedDelta: 1,
                    );
                });

                return [
                    'already_completed' => false,
                    'awarded' => $earnedPoints,
                    'previous_points' => null,
                ];
            });

            $alreadyCompleted = (bool) $outcome['already_completed'];
            $awardedNow = (int) $outcome['awarded'];
            $previousPoints = $outcome['previous_points'];
            $reason = $alreadyCompleted ? 'already_completed' : ($awardedNow > 0 ? 'awarded' : 'zero_score');
        }

        return [
            'ok' => true,
            'correct_count' => $correctCount,
            'total_questions' => $totalQuestions,
            'points_per_correct' => $pointsPerCorrect,
            'earned_points' => $earnedPoints,
            'awarded' => $awardedNow > 0,
            'points_awarded' => $awardedNow,
            'already_completed' => $alreadyCompleted,
            'previous_points' => $previousPoints,
            'reason' => $reason,
            'score_text' => $scoreText,
            'final_result' => $matched,
            'review' => $review,
            'leaderboard_summary' => ($token && filled($token->subscriber_hash))
                ? $this->leaderboardService->getSubscriberSummary((string) $token->subscriber_hash)
                : null,
        ];
    }
}
