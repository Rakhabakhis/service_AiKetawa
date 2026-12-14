<?php

namespace App\Services\Ai;

use App\Services\Content\SiteSettingService;

/**
 * Single source of truth for pre-filter (user input) and post-filter (AI output) content guardrails.
 */
class ContentGuardrailService
{
    public function __construct(
        private readonly SiteSettingService $settingService,
    ) {}

    public function passesPreFilter(string $input): bool
    {
        return ! $this->containsBlockedTerm($input);
    }

    public function passesPostFilter(string $output): bool
    {
        return ! $this->containsBlockedTerm($output);
    }

    private function containsBlockedTerm(string $text): bool
    {
        $blocklist = $this->settingService->getBlocklist();
        if ($blocklist === []) {
            return false;
        }

        $candidates = [
            $this->normalizeBasic($text),
            $this->normalizeLeetspeak($text),
        ];

        foreach ($blocklist as $term) {
            $normalizedTerm = $this->normalizeBasic($term);
            if ($normalizedTerm === '') {
                continue;
            }

            $quoted = preg_quote($normalizedTerm, '/');
            $pattern = "/(^|[^\\p{L}\\p{N}]){$quoted}([^\\p{L}\\p{N}]|$)/u";

            foreach ($candidates as $candidate) {
                if (preg_match($pattern, $candidate) === 1) {
                    return true;
                }
            }
        }

        return false;
    }

    private function normalizeBasic(string $text): string
    {
        $lower = mb_strtolower($text);
        $cleaned = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $lower) ?? $lower;
        $cleaned = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $cleaned) ?? $cleaned;

        return trim(preg_replace('/\s+/u', ' ', $cleaned) ?? $cleaned);
    }

    private function normalizeLeetspeak(string $text): string
    {
        $lower = mb_strtolower($text);
        $cleaned = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $lower) ?? $lower;
        $mapped = strtr($cleaned, [
            '0' => 'o',
            '1' => 'i',
            '3' => 'e',
            '4' => 'a',
            '5' => 's',
            '7' => 't',
            '@' => 'a',
            '$' => 's',
            '!' => 'i',
        ]);
        $mapped = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $mapped) ?? $mapped;

        return trim(preg_replace('/\s+/u', ' ', $mapped) ?? $mapped);
    }
}
