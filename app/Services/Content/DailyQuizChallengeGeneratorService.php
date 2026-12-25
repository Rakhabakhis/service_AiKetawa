<?php

namespace App\Services\Content;

use App\Enums\AccessLevel;
use App\Enums\QuizType;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Services\Ai\AiProviderManager;
use App\Services\Ai\ContentGuardrailService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Generates 1 curated Trivia challenge quiz package per day (default 10 questions)
 * using the configured AI provider pool, strict JSON validation, guardrail checks,
 * and configurable CMS publish mode (auto_publish vs draft_review).
 */
class DailyQuizChallengeGeneratorService
{
    private const int MAX_GENERATION_ATTEMPTS = 2;

    /**
     * @return array<int, string>
     */
    private const array THEMES = [
        'Pengetahuan Umum & Nusantara',
        'Sains Populer & Teknologi',
        'Sejarah Indonesia & Dunia',
        'Geografi & Keajaiban Dunia',
        'Kuliner, Budaya & Bahasa Indonesia',
        'Logika Ringan & Tebak Fakta Unik',
        'Olahraga & Rekor Dunia',
        'Alam Semesta & Antariksa',
    ];

    public function __construct(
        private readonly AiProviderManager $aiManager,
        private readonly ContentGuardrailService $guardrail,
        private readonly SiteSettingService $settingService,
        private readonly PublicContentCacheService $cacheService,
    ) {}

    /**
     * @return array{
     *     disabled: bool,
     *     skipped: bool,
     *     publish_mode: string,
     *     quiz_id: ?int,
     *     title: ?string,
     *     questions_count: int,
     *     message: string
     * }
     */
    public function generateForToday(bool $ignoreDisabledSetting = false, bool $forceAdditional = false): array
    {
        $nowWib = now('Asia/Jakarta');
        $todayDate = $nowWib->toDateString();
        $publishMode = $this->settingService->getAutoDailyQuizPublishMode();
        $questionTarget = $this->settingService->getAutoDailyQuizQuestionsCount();
        $pointsPerCorrect = $this->settingService->getAutoDailyQuizPointsPerCorrect();

        if (! $ignoreDisabledSetting && ! $this->settingService->isAutoDailyQuizEnabled()) {
            return [
                'disabled' => true,
                'skipped' => false,
                'publish_mode' => $publishMode,
                'quiz_id' => null,
                'title' => null,
                'questions_count' => 0,
                'message' => 'Auto-generate kuis harian sedang dinonaktifkan di Pengaturan Sistem & AI.',
            ];
        }

        $lock = Cache::lock("daily_quiz_generate:{$todayDate}", 90);
        if (! $lock->get()) {
            return [
                'disabled' => false,
                'skipped' => true,
                'publish_mode' => $publishMode,
                'quiz_id' => null,
                'title' => null,
                'questions_count' => 0,
                'message' => 'Proses generate kuis harian masih berjalan.',
            ];
        }

        try {
            if (! $forceAdditional) {
                $existing = Quiz::query()
                    ->whereDate('generated_for_date', $todayDate)
                    ->where('is_auto_generated', true)
                    ->first();

                if ($existing) {
                    return [
                        'disabled' => false,
                        'skipped' => true,
                        'publish_mode' => $publishMode,
                        'quiz_id' => $existing->id,
                        'title' => $existing->title,
                        'questions_count' => $existing->questions()->count(),
                        'message' => "Paket kuis untuk tanggal {$todayDate} sudah tersedia ({$existing->title}).",
                    ];
                }
            }

            $existingCount = Quiz::query()->where('is_auto_generated', true)->count();
            $challengeNumber = $existingCount + 1;
            $theme = self::THEMES[($nowWib->dayOfYear + $existingCount) % count(self::THEMES)];

            $recentTitles = Quiz::query()
                ->orderByDesc('id')
                ->limit(15)
                ->pluck('title')
                ->all();

            $recentQuestions = QuizQuestion::query()
                ->orderByDesc('id')
                ->limit(40)
                ->pluck('question_text')
                ->all();

            $payload = null;
            $lastFailureReason = 'Format JSON atau guardrail AI tidak terpenuhi.';
            for ($attempt = 1; $attempt <= self::MAX_GENERATION_ATTEMPTS; $attempt++) {
                $attemptResult = $this->requestQuizPackageFromAi(
                    theme: $theme,
                    challengeNumber: $challengeNumber,
                    questionTarget: $questionTarget,
                    recentTitles: $recentTitles,
                    recentQuestions: $recentQuestions,
                );

                if ($attemptResult['payload'] !== null) {
                    $payload = $attemptResult['payload'];
                    break;
                }

                if ($attemptResult['error'] !== null) {
                    $lastFailureReason = $attemptResult['error'];
                }
            }

            if ($payload === null) {
                return [
                    'disabled' => false,
                    'skipped' => false,
                    'publish_mode' => $publishMode,
                    'quiz_id' => null,
                    'title' => null,
                    'questions_count' => 0,
                    'message' => "Gagal menghasilkan paket kuis: {$lastFailureReason}",
                ];
            }

            $isPublished = $publishMode === 'auto_publish';

            $quiz = DB::transaction(function () use (
                $payload,
                $todayDate,
                $theme,
                $pointsPerCorrect,
                $questionTarget,
                $isPublished,
                $challengeNumber,
            ): Quiz {
                $baseSlug = Str::slug("challenge-{$challengeNumber}-{$payload['theme']}-{$todayDate}");
                $slug = Str::limit($baseSlug, 150, '') . '-' . Str::lower(Str::random(4));

                $halfScore = max(1, (int) floor($questionTarget * 0.5));
                $highScore = max($halfScore + 1, (int) ceil($questionTarget * 0.8));

                $quiz = Quiz::query()->create([
                    'slug' => $slug,
                    'title' => $payload['title'],
                    'theme' => $payload['theme'] ?: $theme,
                    'description' => $payload['description'],
                    'quiz_type' => QuizType::Trivia,
                    'points_per_correct' => $pointsPerCorrect,
                    'access_level' => AccessLevel::TokenActive,
                    'is_published' => $isPublished,
                    'is_auto_generated' => true,
                    'generated_for_date' => $todayDate,
                    'results_json' => [
                        [
                            'min_score' => 0,
                            'max_score' => max(0, $halfScore - 1),
                            'title' => 'Masih Pemanasan!',
                            'description' => 'Tidak apa-apa, setiap jawaban benar tetap menambah poin Leaderboard kamu.',
                            'punchline' => 'Lanjutkan ke paket Challenge lainnya!',
                        ],
                        [
                            'min_score' => $halfScore,
                            'max_score' => max($halfScore, $highScore - 1),
                            'title' => 'Cerdas & Seru!',
                            'description' => 'Pengetahuanmu sudah di atas rata-rata!',
                            'punchline' => 'Tinggal sedikit lagi tembus peringkat teratas!',
                        ],
                        [
                            'min_score' => $highScore,
                            'max_score' => $questionTarget,
                            'title' => 'Juara Challenge Hari Ini!',
                            'description' => 'Skor hampir sempurna! Wawasanmu benar-benar top.',
                            'punchline' => 'Bagikan pencapaianmu ke teman-teman!',
                        ],
                    ],
                ]);

                foreach ($payload['questions'] as $idx => $q) {
                    QuizQuestion::query()->create([
                        'quiz_id' => $quiz->id,
                        'question_text' => $q['question'],
                        'options_json' => $q['options'],
                        'order_index' => $idx + 1,
                    ]);
                }

                return $quiz;
            });

            $this->cacheService->invalidateQuiz($quiz->slug);

            $statusText = $isPublished ? 'Langsung Tayang (Auto-Publish)' : 'Masuk Draft (Menunggu Approval Admin)';

            return [
                'disabled' => false,
                'skipped' => false,
                'publish_mode' => $publishMode,
                'quiz_id' => $quiz->id,
                'title' => $quiz->title,
                'questions_count' => $questionTarget,
                'message' => "Paket '{$quiz->title}' ({$questionTarget} soal) berhasil dibuat [{$statusText}].",
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  array<int, string>  $recentTitles
     * @param  array<int, string>  $recentQuestions
     * @return array{
     *     payload: ?array{title: string, theme: string, description: string, questions: list<array{question: string, options: list<array{label: string, is_correct: bool}>}>},
     *     error: ?string
     * }
     */
    private function requestQuizPackageFromAi(
        string $theme,
        int $challengeNumber,
        int $questionTarget,
        array $recentTitles,
        array $recentQuestions,
    ): array {
        $systemPrompt = implode("\n", [
            'Kamu adalah pembuat soal kuis pengetahuan umum & hiburan Indonesia yang akurat, faktual, sopan, dan ramah keluarga.',
            'ATURAN WAJIB:',
            '1. Kembalikan HANYA objek JSON valid tanpa teks pengantar atau penutup.',
            '2. Bebas SARA, ujaran kebencian, pornografi, umpatan, judi, narkoba, dan politik sensitif.',
            '3. Pastikan seluruh fakta dan kunci jawaban benar-benar akurat dan tidak ambigu.',
        ]);

        $avoidQuestions = implode("\n", array_map(
            static fn (string $q): string => '- ' . Str::limit(trim($q), 100),
            array_slice($recentQuestions, 0, 20),
        ));

        $userPrompt = implode("\n\n", array_filter([
            "Buat tepat {$questionTarget} soal kuis pilihan ganda berbahasa Indonesia untuk paket \"Challenge #{$challengeNumber}: {$theme}\".",
            "Format JSON WAJIB:\n" . json_encode([
                'title' => "Challenge #{$challengeNumber}: {$theme}",
                'theme' => $theme,
                'description' => "Uji wawasanmu dengan {$questionTarget} pertanyaan seru seputar {$theme}!",
                'questions' => [
                    [
                        'question' => 'Teks pertanyaan singkat dan jelas?',
                        'options' => [
                            ['label' => 'Jawaban benar', 'is_correct' => true],
                            ['label' => 'Pilihan salah 1', 'is_correct' => false],
                            ['label' => 'Pilihan salah 2', 'is_correct' => false],
                            ['label' => 'Pilihan salah 3', 'is_correct' => false],
                        ],
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            'Aturan ketat setiap soal: tepat 4 opsi jawaban singkat, tepat 1 opsi memiliki "is_correct": true, acak posisi jawaban benar di antara A/B/C/D.',
            $recentTitles !== [] ? ('Judul paket yang sudah ada: ' . implode(', ', array_slice($recentTitles, 0, 10))) : null,
            $avoidQuestions !== '' ? "DILARANG mengulang pertanyaan berikut:\n{$avoidQuestions}" : null,
        ]));

        $result = $this->aiManager->generateJoke(
            userPrompt: $userPrompt,
            category: $theme,
            extraOptions: [
                'system_prompt' => $systemPrompt,
                'strict_safety' => true,
                'max_tokens' => 3500,
                'temperature' => 0.65,
                'timeout_seconds' => 45,
            ],
        );

        if (! $result->success || $result->content === null) {
            Log::warning('Daily quiz generation AI call failed.', [
                'error_code' => $result->errorCode,
                'error_message' => $result->errorMessage,
            ]);

            $code = $result->errorCode ?: 'unknown';
            $msg = trim((string) $result->errorMessage);

            return [
                'payload' => null,
                'error' => $msg !== '' ? "Provider AI gagal ({$code}: {$msg})." : "Provider AI gagal ({$code}).",
            ];
        }

        return $this->parseAndValidatePayload($result->content, $theme, $challengeNumber, $questionTarget);
    }

    /**
     * @return array{
     *     payload: ?array{title: string, theme: string, description: string, questions: list<array{question: string, options: list<array{label: string, is_correct: bool}>}>},
     *     error: ?string
     * }
     */
    private function parseAndValidatePayload(
        string $raw,
        string $defaultTheme,
        int $challengeNumber,
        int $questionTarget,
    ): array {
        $cleaned = trim($raw);
        if (preg_match('/```(?:json)?\s*(\{.*\})\s*```/s', $cleaned, $matches) === 1) {
            $cleaned = $matches[1];
        } elseif (preg_match('/(\{.*\})/s', $cleaned, $matches) === 1) {
            $cleaned = $matches[1];
        }

        $decoded = json_decode($cleaned, true);
        if (! is_array($decoded) || ! is_array($decoded['questions'] ?? null)) {
            Log::warning('Daily quiz generation failed JSON parsing.', [
                'json_error' => json_last_error_msg(),
                'raw_length' => mb_strlen($raw),
            ]);

            return [
                'payload' => null,
                'error' => 'Format JSON dari AI tidak valid atau terpotong.',
            ];
        }

        $title = mb_substr(trim((string) ($decoded['title'] ?? "Challenge #{$challengeNumber}: {$defaultTheme}")), 0, 190);
        $theme = mb_substr(trim((string) ($decoded['theme'] ?? $defaultTheme)), 0, 80) ?: $defaultTheme;
        $description = mb_substr(trim((string) ($decoded['description'] ?? "Kuis {$questionTarget} soal bertema {$theme}.")), 0, 300);

        if (! $this->guardrail->isSafeForAutoGeneratedText($title . ' ' . $description, minLength: 5, maxLength: 650)) {
            Log::warning('Daily quiz generation rejected title/description by guardrail.');

            return [
                'payload' => null,
                'error' => 'Judul atau deskripsi kuis ditolak oleh filter keamanan konten.',
            ];
        }

        $validatedQuestions = [];
        $seenQuestions = [];
        foreach ($decoded['questions'] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $qText = trim((string) ($item['question'] ?? ''));
            $rawOpts = is_array($item['options'] ?? null) ? $item['options'] : [];

            if ($qText === '' || count($rawOpts) < 3) {
                continue;
            }

            $qKey = mb_strtolower($qText);
            if (isset($seenQuestions[$qKey])) {
                continue;
            }

            if (! $this->guardrail->isSafeForAutoGeneratedText($qText, minLength: 6, maxLength: 400)) {
                continue;
            }

            $cleanOptions = [];
            $correctCount = 0;

            foreach (array_slice($rawOpts, 0, 4) as $opt) {
                if (! is_array($opt)) {
                    continue;
                }
                $label = trim((string) ($opt['label'] ?? ''));
                if ($label === '' || ! $this->guardrail->isSafeForAutoGeneratedText($label, minLength: 1, maxLength: 160)) {
                    continue;
                }
                $isCorrect = filter_var($opt['is_correct'] ?? false, FILTER_VALIDATE_BOOLEAN);
                if ($isCorrect) {
                    $correctCount++;
                }
                $cleanOptions[] = [
                    'label' => mb_substr($label, 0, 160),
                    'is_correct' => $isCorrect,
                ];
            }

            if (count($cleanOptions) >= 3 && $correctCount === 1) {
                $seenQuestions[$qKey] = true;
                $validatedQuestions[] = [
                    'question' => mb_substr($qText, 0, 400),
                    'options' => $cleanOptions,
                ];
            }

            if (count($validatedQuestions) >= $questionTarget) {
                break;
            }
        }

        if (count($validatedQuestions) < $questionTarget) {
            $validCount = count($validatedQuestions);
            Log::warning('Daily quiz generation produced insufficient valid questions.', [
                'valid_count' => $validCount,
                'target_count' => $questionTarget,
                'raw_count' => count($decoded['questions']),
            ]);

            return [
                'payload' => null,
                'error' => "Soal valid yang dihasilkan kurang dari target ({$validCount}/{$questionTarget}).",
            ];
        }

        return [
            'payload' => [
                'title' => $title,
                'theme' => $theme,
                'description' => $description,
                'questions' => array_slice($validatedQuestions, 0, $questionTarget),
            ],
            'error' => null,
        ];
    }
}
