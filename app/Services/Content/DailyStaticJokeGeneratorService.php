<?php

namespace App\Services\Content;

use App\Enums\AccessLevel;
use App\Models\Category;
use App\Models\StaticJoke;
use App\Services\Ai\AiProviderManager;
use App\Services\Ai\ContentGuardrailService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Generates 1 unique, guardrail-verified static joke per category per day (WIB)
 * with 3-layer deduplication, 4-layer SARA/pornography protection, and dynamic publish/featured modes.
 */
class DailyStaticJokeGeneratorService
{
    private const int MAX_ATTEMPTS_PER_CATEGORY = 3;

    private const int RECENT_PROMPT_CONTEXT_LIMIT = 15;

    private const int RECENT_SIMILARITY_POOL_LIMIT = 60;

    public function __construct(
        private readonly AiProviderManager $aiManager,
        private readonly ContentGuardrailService $guardrail,
        private readonly SiteSettingService $settingService,
    ) {}

    /**
     * @return array{
     *     disabled: bool,
     *     publish_mode: string,
     *     featured_mode: string,
     *     created: int,
     *     skipped: int,
     *     failed: int,
     *     details: array<int, string>
     * }
     */
    public function generateForToday(bool $ignoreDisabledSetting = false): array
    {
        $nowWib = now('Asia/Jakarta');
        $todayDate = $nowWib->toDateString();
        $publishMode = $this->settingService->getAutoDailyJokesPublishMode();
        $featuredMode = $this->settingService->getAutoDailyJokesFeaturedMode();

        if (! $ignoreDisabledSetting && ! $this->settingService->isAutoDailyJokesEnabled()) {
            return [
                'disabled' => true,
                'publish_mode' => $publishMode,
                'featured_mode' => $featuredMode,
                'created' => 0,
                'skipped' => 0,
                'failed' => 0,
                'details' => ['Auto-generate harian sedang dinonaktifkan di Pengaturan Sistem & AI.'],
            ];
        }

        $lock = Cache::lock("daily_static_jokes_generate:{$todayDate}", 60);
        if (! $lock->get()) {
            return [
                'disabled' => false,
                'publish_mode' => $publishMode,
                'featured_mode' => $featuredMode,
                'created' => 0,
                'skipped' => 0,
                'failed' => 0,
                'details' => ['Proses generate harian masih berjalan di background.'],
            ];
        }

        try {
            $categories = Category::query()->orderBy('sort_order')->orderBy('id')->get();
            if ($categories->isEmpty()) {
                return [
                    'disabled' => false,
                    'publish_mode' => $publishMode,
                    'featured_mode' => $featuredMode,
                    'created' => 0,
                    'skipped' => 0,
                    'failed' => 0,
                    'details' => ['Belum ada kategori jokes untuk diproses.'],
                ];
            }

            $dbTimezone = (string) config('app.timezone', 'Asia/Jakarta');
            $todayStart = $nowWib->copy()->startOfDay()->setTimezone($dbTimezone);
            $todayEnd = $nowWib->copy()->endOfDay()->setTimezone($dbTimezone);

            $hasFeaturedAlreadyToday = StaticJoke::query()
                ->dailyFeatured()
                ->where(function ($query) use ($todayDate, $todayStart, $todayEnd): void {
                    $query->whereDate('generated_for_date', $todayDate)
                        ->orWhereBetween('published_at', [$todayStart, $todayEnd]);
                })
                ->exists();

            $featuredCategoryId = $this->resolveFeaturedCategoryId($categories, $featuredMode, $nowWib->dayOfYear);

            $created = 0;
            $skipped = 0;
            $failed = 0;
            $details = [];

            foreach ($categories as $category) {
                $alreadyExistsForCategory = StaticJoke::query()
                    ->where('category_id', $category->id)
                    ->where(function ($query) use ($todayDate, $todayStart, $todayEnd): void {
                        $query->whereDate('generated_for_date', $todayDate)
                            ->orWhereBetween('published_at', [$todayStart, $todayEnd]);
                    })
                    ->exists();

                if ($alreadyExistsForCategory) {
                    $skipped++;
                    $details[] = "{$category->name}: dilewati (sudah ada konten untuk {$todayDate}).";
                    continue;
                }

                $generated = $this->generateUniqueSafeJokeForCategory($category, $nowWib->dayOfYear);
                if ($generated === null) {
                    $failed++;
                    $details[] = "{$category->name}: gagal melewati guardrail/anti-duplikasi setelah " . self::MAX_ATTEMPTS_PER_CATEGORY . ' percobaan.';
                    continue;
                }

                $shouldBeFeatured = match ($featuredMode) {
                    'all_categories' => true,
                    'rotate_one', 'first_category' => ! $hasFeaturedAlreadyToday && $category->id === $featuredCategoryId,
                    default => false,
                };

                if ($shouldBeFeatured) {
                    $hasFeaturedAlreadyToday = true;
                }

                StaticJoke::query()->create([
                    'category_id' => $category->id,
                    'slug' => Str::slug("jokes-{$category->slug}-{$todayDate}") . '-' . Str::lower(Str::random(4)),
                    'content' => $generated['content'],
                    'access_level' => AccessLevel::Public,
                    'source_type' => 'ai_auto',
                    'ai_provider' => $generated['provider'],
                    'content_hash' => $generated['hash'],
                    'generated_for_date' => $todayDate,
                    'is_daily_featured' => $shouldBeFeatured,
                    'published_at' => $publishMode === 'draft_review' ? null : now(),
                ]);

                $created++;
                $modeText = $publishMode === 'draft_review' ? 'Draft' : 'Tayang';
                $featuredText = $shouldBeFeatured ? ' + Featured' : '';
                $details[] = "{$category->name}: berhasil dibuat ({$modeText}{$featuredText}).";
            }

            return [
                'disabled' => false,
                'publish_mode' => $publishMode,
                'featured_mode' => $featuredMode,
                'created' => $created,
                'skipped' => $skipped,
                'failed' => $failed,
                'details' => $details,
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Category>  $categories
     */
    private function resolveFeaturedCategoryId($categories, string $featuredMode, int $dayOfYear): ?int
    {
        if ($categories->isEmpty()) {
            return null;
        }

        return match ($featuredMode) {
            'first_category' => $categories->first()?->id,
            'rotate_one' => $categories->values()->get($dayOfYear % $categories->count())?->id,
            default => null,
        };
    }

    /**
     * @return array{content: string, hash: string, provider: string}|null
     */
    private function generateUniqueSafeJokeForCategory(Category $category, int $dayOfYear): ?array
    {
        $recentCategoryJokes = StaticJoke::query()
            ->where('category_id', $category->id)
            ->orderByDesc('id')
            ->limit(self::RECENT_SIMILARITY_POOL_LIMIT)
            ->get(['content', 'content_hash']);

        $recentForPrompt = $recentCategoryJokes
            ->take(self::RECENT_PROMPT_CONTEXT_LIMIT)
            ->pluck('content')
            ->all();

        $normalizedPool = $recentCategoryJokes
            ->pluck('content')
            ->map(static fn (string $text): string => StaticJoke::normalizeForComparison($text))
            ->filter()
            ->values()
            ->all();

        $styles = [
            'observasi kocak kehidupan sehari-hari di Indonesia',
            'tebak-tebakan singkat dengan punchline tidak terduga',
            'one-liner cerdas dan relatable untuk anak muda & pekerja',
            'situasi ringan yang bikin senyum di keluarga/tongkrongan',
        ];
        $baseStyle = $styles[($category->id + $dayOfYear) % count($styles)];

        $rejectedAttempts = [];
        $similarityThreshold = (float) config('aiketawa.ai.daily_similarity_threshold', 0.68);
        $systemPrompt = $this->buildStrictPublicSystemPrompt();

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS_PER_CATEGORY; $attempt++) {
            $promptLines = [
                "Buat tepat 1 jokes baru untuk kategori \"{$category->name}\" dengan gaya {$baseStyle}.",
                'Wajib orisinal, segar, ramah semua umur, dan bebas unsur SARA, pornografi, kata kasar, judi online, narkoba, maupun politik sensitif.',
            ];

            $avoidList = array_values(array_unique(array_merge($recentForPrompt, $rejectedAttempts)));
            if ($avoidList !== []) {
                $bulleted = implode("\n", array_map(
                    static fn (string $text): string => '- ' . Str::limit(trim($text), 110),
                    array_slice($avoidList, 0, 15),
                ));
                $promptLines[] = "Daftar jokes yang SUDAH ADA (DILARANG mengulang topik, setup, atau punchline yang mirip):\n{$bulleted}";
            }

            if ($attempt > 1) {
                $promptLines[] = "Percobaan #{$attempt}: pastikan sudut pandang dan objek lelucon benar-benar berbeda dari sebelumnya.";
            }

            $result = $this->aiManager->generateJoke(
                userPrompt: implode("\n\n", $promptLines),
                category: $category->name,
                extraOptions: [
                    'system_prompt' => $systemPrompt,
                    'strict_safety' => true,
                    'temperature' => min(1.0, 0.85 + (($attempt - 1) * 0.05)),
                ],
            );

            if (! $result->success || $result->content === null) {
                Log::warning('Daily auto joke generation failed from AI provider.', [
                    'category_id' => $category->id,
                    'attempt' => $attempt,
                    'error_code' => $result->errorCode,
                    'error_message' => $result->errorMessage,
                ]);
                continue;
            }

            $cleanContent = $this->sanitizeOutput($result->content);

            if (! $this->guardrail->isSafeForAutoGeneratedJoke($cleanContent)) {
                Log::warning('Daily auto joke rejected by safety guardrail.', [
                    'category_id' => $category->id,
                    'attempt' => $attempt,
                ]);
                $rejectedAttempts[] = $cleanContent;
                continue;
            }

            $hash = StaticJoke::computeContentHash($cleanContent);
            if ($hash === '' || StaticJoke::query()->where('content_hash', $hash)->exists()) {
                $rejectedAttempts[] = $cleanContent;
                continue;
            }

            $candidateNormalized = StaticJoke::normalizeForComparison($cleanContent);
            if ($this->isTooSimilar($candidateNormalized, $normalizedPool, $similarityThreshold)) {
                $rejectedAttempts[] = $cleanContent;
                continue;
            }

            return [
                'content' => $cleanContent,
                'hash' => $hash,
                'provider' => $result->provider,
            ];
        }

        return null;
    }

    private function buildStrictPublicSystemPrompt(): string
    {
        return implode("\n", [
            $this->settingService->getSystemPrompt(),
            'ATURAN KETAT KONTEN PUBLIK OTOMATIS (WAJIB DIPATUHI):',
            '- Konten harus ramah semua umur (family-friendly) dalam Bahasa Indonesia yang natural.',
            '- DILARANG KERAS mengandung unsur SARA (suku, agama, ras, antargolongan), penistaan, diskriminasi, atau body shaming.',
            '- DILARANG KERAS mengandung pornografi, nuansa seksual/mesum, atau kata umpatan kasar.',
            '- DILARANG mengandung politik partisan, kekerasan, judi online, atau narkotika.',
            '- Berikan hanya teks jokes murni tanpa tanda kutip pembungkus, tanpa salam, dan tanpa catatan tambahan.',
        ]);
    }

    private function sanitizeOutput(string $raw): string
    {
        $text = trim($raw);
        $text = preg_replace('/^[\"\'\x{201C}\x{201D}]+|[\"\'\x{201C}\x{201D}]+$/u', '', $text) ?? $text;
        $text = preg_replace('/^(jokes|joke)\s*:\s*/iu', '', $text) ?? $text;

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /**
     * @param  array<int, string>  $existingNormalizedList
     */
    private function isTooSimilar(string $candidate, array $existingNormalizedList, float $threshold): bool
    {
        if ($candidate === '') {
            return true;
        }

        $candidateTokens = $this->meaningfulTokens($candidate);

        foreach ($existingNormalizedList as $existing) {
            if ($existing === '' || $existing === $candidate) {
                return true;
            }

            similar_text($candidate, $existing, $percent);
            if (($percent / 100) >= $threshold) {
                return true;
            }

            if ($candidateTokens !== []) {
                $existingTokens = $this->meaningfulTokens($existing);
                if ($existingTokens !== []) {
                    $intersection = count(array_intersect($candidateTokens, $existingTokens));
                    $union = count(array_unique(array_merge($candidateTokens, $existingTokens)));
                    if ($union > 0 && ($intersection / $union) >= 0.55) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * @return array<int, string>
     */
    private function meaningfulTokens(string $normalizedText): array
    {
        $stopwords = [
            'yang', 'dan', 'di', 'ke', 'dari', 'ini', 'itu', 'untuk', 'pada', 'dengan',
            'kalau', 'karena', 'kenapa', 'apa', 'kok', 'aja', 'saja', 'lagi', 'jadi',
            'bisa', 'ada', 'tidak', 'nggak', 'gak', 'tapi', 'atau', 'sama', 'biar',
        ];

        $parts = preg_split('/\s+/u', $normalizedText) ?: [];

        return array_values(array_unique(array_filter(
            $parts,
            static fn (string $word): bool => mb_strlen($word) >= 3 && ! in_array($word, $stopwords, true),
        )));
    }
}
