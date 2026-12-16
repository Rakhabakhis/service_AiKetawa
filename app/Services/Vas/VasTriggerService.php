<?php

namespace App\Services\Vas;

use App\Enums\AccessLevel;
use App\Enums\SourceTrigger;
use App\Models\Category;
use App\Models\StaticJoke;
use App\Models\Token;
use App\Models\VasTrigger;
use App\Services\Ai\AiProviderManager;
use App\Services\Ai\ContentGuardrailService;
use App\Services\Content\SiteSettingService;
use App\Services\Token\TokenService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Orchestrates VAS trigger mapping, deterministic SHDC/MSISDN subscriber hashing,
 * 2-day renewal token lifecycle, UNREG revocation, and optional fast-fallback joke content.
 */
class VasTriggerService
{
    public function __construct(
        private readonly TokenService $tokenService,
        private readonly SiteSettingService $settingService,
        private readonly AiProviderManager $aiManager,
        private readonly ContentGuardrailService $guardrail,
    ) {}

    /**
     * Normalizes either an MSISDN (08.../628...) or a case-sensitive gateway token (e.g. SHDC-...)
     * into a deterministic HMAC-SHA256 hash and masked admin display label.
     *
     * @return array{normalized: string, hash: string, label: string}|null
     */
    public function normalizeSubscriberIdentity(?string $raw): ?array
    {
        if (! is_string($raw)) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^(?:\+?62|0)8[0-9\s\-]{7,15}$/', $trimmed) === 1) {
            $digits = preg_replace('/\D+/', '', $trimmed) ?? $trimmed;
            $normalized = str_starts_with($digits, '0')
                ? '62' . substr($digits, 1)
                : $digits;
        } else {
            $normalized = $trimmed;
        }

        $hash = hash_hmac('sha256', $normalized, (string) config('app.key'));
        $len = strlen($normalized);

        if (str_starts_with(strtoupper($normalized), 'SHDC-') && $len > 12) {
            $label = substr($normalized, 0, 9) . '••••' . substr($normalized, -4);
        } elseif ($len > 8) {
            $label = substr($normalized, 0, 5) . '••••' . substr($normalized, -4);
        } else {
            $label = str_repeat('•', max(4, $len));
        }

        return [
            'normalized' => $normalized,
            'hash' => $hash,
            'label' => $label,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function execute(array $input, bool $dryRun = false): array
    {
        $isDryRun = $dryRun || (bool) ($input['dry_run'] ?? false);

        $triggerCode = filled($input['trigger_code'] ?? null)
            ? strtoupper(trim((string) $input['trigger_code']))
            : null;

        /** @var VasTrigger|null $trigger */
        $trigger = $triggerCode !== null
            ? VasTrigger::query()->with('category:id,name,slug')->where('trigger_code', $triggerCode)->first()
            : null;

        if ($triggerCode !== null && ! $trigger) {
            return [
                'ok' => false,
                'http_status' => 404,
                'code' => 'trigger_not_found',
                'message' => "Mapping trigger '{$triggerCode}' tidak ditemukan.",
            ];
        }

        if ($trigger && ! $trigger->is_active) {
            return [
                'ok' => false,
                'http_status' => 422,
                'code' => 'trigger_inactive',
                'message' => "Mapping trigger '{$triggerCode}' sedang dinonaktifkan di CMS.",
            ];
        }

        $rawSubscriber = $input['subscriber_id'] ?? $input['shdc_token'] ?? $input['msisdn'] ?? null;
        $subscriber = $this->normalizeSubscriberIdentity(is_string($rawSubscriber) ? $rawSubscriber : null);

        $eventType = strtolower(trim((string) ($input['event_type'] ?? $trigger?->event_type ?? 'reg')));
        $actionType = $trigger?->action_type ?? 'issue_token';
        $referenceId = trim((string) ($input['reference_id'] ?? ''));

        $sourceTriggerValue = (string) ($input['source_trigger'] ?? $trigger?->source_trigger?->value ?? SourceTrigger::Dcb->value);
        $sourceTrigger = SourceTrigger::from($sourceTriggerValue);

        $metadata = is_array($input['metadata'] ?? null) ? $input['metadata'] : [];
        if ($triggerCode !== null) {
            $metadata['vas_trigger_code'] = $triggerCode;
        }
        $metadata['event_type'] = $eventType;

        if ($trigger && ! $isDryRun) {
            $trigger->increment('hit_count');
            $trigger->forceFill(['last_triggered_at' => now()])->save();
        }

        // 1. Event UNREG / Churn: Revoke all active tokens owned by this subscriber_hash
        if ($eventType === 'unreg') {
            if ($subscriber === null) {
                return [
                    'ok' => false,
                    'http_status' => 422,
                    'code' => 'subscriber_required',
                    'message' => 'Event unreg wajib menyertakan subscriber_id / shdc_token / msisdn.',
                ];
            }

            if ($isDryRun) {
                $wouldRevoke = Token::query()
                    ->where('subscriber_hash', $subscriber['hash'])
                    ->where('status', 'active')
                    ->count();

                return [
                    'ok' => true,
                    'http_status' => 200,
                    'status' => 'ok',
                    'dry_run' => true,
                    'trigger_code' => $triggerCode,
                    'event_type' => $eventType,
                    'action_type' => 'revoke_subscriber',
                    'revoked_count' => $wouldRevoke,
                    'subscriber' => [
                        'label' => $subscriber['label'],
                        'hash_prefix' => substr($subscriber['hash'], 0, 12),
                    ],
                ];
            }

            $revokedCount = $this->tokenService->revokeActiveBySubscriber(
                subscriberHash: $subscriber['hash'],
                note: $triggerCode ? "UNREG via {$triggerCode} ({$referenceId})" : "UNREG ({$referenceId})",
            );

            return [
                'ok' => true,
                'http_status' => 200,
                'status' => 'ok',
                'trigger_code' => $triggerCode,
                'event_type' => $eventType,
                'action_type' => 'revoke_subscriber',
                'revoked_count' => $revokedCount,
                'subscriber' => [
                    'label' => $subscriber['label'],
                    'hash_prefix' => substr($subscriber['hash'], 0, 12),
                ],
            ];
        }

        // Resolve token parameters from explicit payload or VasTrigger defaults
        $maxUses = isset($input['max_uses']) && is_numeric($input['max_uses'])
            ? (int) $input['max_uses']
            : $trigger?->default_max_uses;

        $expiresInDays = isset($input['expires_in_days']) && is_numeric($input['expires_in_days'])
            ? (int) $input['expires_in_days']
            : ($trigger?->default_expires_in_days);

        $expiresAt = $expiresInDays !== null
            ? CarbonImmutable::now()->addDays(max(1, (int) $expiresInDays))
            : null;

        $renewalPolicy = strtolower(trim((string) ($input['renewal_policy'] ?? $trigger?->renewal_policy ?? 'issue_new')));
        $revokePrevious = $trigger ? (bool) $trigger->revoke_previous_on_issue : false;
        $includeMagicUrl = $trigger ? (bool) $trigger->include_magic_url : true;

        $tokenPayload = null;
        $idempotentReplay = false;
        $wasExtended = false;
        $httpStatus = 201;

        if (in_array($actionType, ['issue_token', 'token_and_content'], true)) {
            if ($isDryRun) {
                $resolvedMaxUses = $maxUses ?? $this->settingService->getDefaultTokenMaxUses();
                $sampleCode = 'DRYRUN-' . strtoupper(Str::random(4));
                $httpStatus = 200;

                $tokenPayload = [
                    'code' => $sampleCode,
                    'max_uses' => $resolvedMaxUses,
                    'used_count' => 0,
                    'remaining_uses' => $resolvedMaxUses,
                    'status' => 'active',
                    'source_trigger' => $sourceTrigger->value,
                    'reference_id' => $referenceId !== '' ? $referenceId : null,
                    'vas_trigger_code' => $triggerCode,
                    'event_type' => $eventType,
                    'expires_at' => $expiresAt?->toIso8601String(),
                    'renewal_policy' => $renewalPolicy,
                    'revoke_previous_on_issue' => $revokePrevious,
                    'dry_run' => true,
                ];

                if ($includeMagicUrl && $this->settingService->isVasMagicLinkAutoLoginEnabled()) {
                    $tokenPayload['magic_url'] = route('home', ['token' => $sampleCode]);
                }
            } else {
                if ($renewalPolicy === 'extend_existing' && $subscriber !== null) {
                    $res = $this->tokenService->extendOrIssueForSubscriber(
                        subscriberHash: $subscriber['hash'],
                        subscriberLabel: $subscriber['label'],
                        maxUses: $maxUses,
                        sourceTrigger: $sourceTrigger,
                        expiresAt: $expiresAt,
                        referenceId: $referenceId !== '' ? $referenceId : null,
                        vasTriggerCode: $triggerCode,
                        eventType: $eventType,
                        metadata: $metadata !== [] ? $metadata : null,
                    );

                    /** @var Token $token */
                    $token = $res['token'];
                    $idempotentReplay = (bool) $res['idempotent_replay'];
                    $wasExtended = (bool) $res['extended'];
                    $httpStatus = ($idempotentReplay || $wasExtended) ? 200 : 201;
                } else {
                    $existedBefore = $referenceId !== '' && Token::query()
                        ->where('source_trigger', $sourceTrigger)
                        ->where('reference_id', $referenceId)
                        ->exists();

                    $token = $this->tokenService->generate(
                        maxUses: $maxUses,
                        sourceTrigger: $sourceTrigger,
                        expiresAt: $expiresAt,
                        referenceId: $referenceId !== '' ? $referenceId : null,
                        metadata: $metadata !== [] ? $metadata : null,
                        subscriberHash: $subscriber['hash'] ?? null,
                        subscriberLabel: $subscriber['label'] ?? null,
                        vasTriggerCode: $triggerCode,
                        eventType: $eventType,
                        revokePreviousForSubscriber: $revokePrevious,
                    );

                    $idempotentReplay = $existedBefore;
                    $httpStatus = $existedBefore ? 200 : 201;
                }

                $tokenPayload = [
                    'code' => $token->code,
                    'max_uses' => $token->max_uses,
                    'used_count' => $token->used_count,
                    'remaining_uses' => $token->remainingUses(),
                    'status' => $token->status->value,
                    'source_trigger' => $token->source_trigger->value,
                    'reference_id' => $token->reference_id,
                    'vas_trigger_code' => $token->vas_trigger_code,
                    'event_type' => $token->event_type,
                    'expires_at' => $token->expires_at?->toIso8601String(),
                    'extended_existing' => $wasExtended,
                ];

                if ($includeMagicUrl && $this->settingService->isVasMagicLinkAutoLoginEnabled()) {
                    $tokenPayload['magic_url'] = route('home', ['token' => $token->code]);
                }
            }
        }

        $contentPayload = null;
        if (in_array($actionType, ['generate_content', 'token_and_content'], true)) {
            $contentPayload = $isDryRun
                ? $this->previewVasContent($trigger, $input)
                : $this->generateVasContent($trigger, $input);

            if ($actionType === 'generate_content' || $isDryRun) {
                $httpStatus = 200;
            }
        }

        $response = [
            'ok' => true,
            'http_status' => $httpStatus,
            'status' => 'ok',
            'dry_run' => $isDryRun,
            'delivery_mode' => 'sync',
            'trigger_code' => $triggerCode,
            'event_type' => $eventType,
            'action_type' => $actionType,
            'idempotent_replay' => $idempotentReplay,
        ];

        if ($subscriber !== null) {
            $response['subscriber'] = [
                'label' => $subscriber['label'],
                'hash_prefix' => substr($subscriber['hash'], 0, 12),
            ];
        }

        if ($tokenPayload !== null) {
            $response['token'] = $tokenPayload;
        }

        if ($contentPayload !== null) {
            $response['content'] = $contentPayload;
        }

        return $response;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{text: string, category: ?string, source: string, joke_slug: ?string}
     */
    private function generateVasContent(?VasTrigger $trigger, array $input): array
    {
        $categoryName = $trigger?->category?->name;
        $categoryId = $trigger?->category_id;

        if (filled($input['category'] ?? null)) {
            $requestedCategory = Category::query()
                ->where('slug', strtolower(trim((string) $input['category'])))
                ->orWhere('name', 'ilike', trim((string) $input['category']))
                ->first(['id', 'name']);

            if ($requestedCategory) {
                $categoryId = $requestedCategory->id;
                $categoryName = $requestedCategory->name;
            } else {
                $categoryName = trim((string) $input['category']);
            }
        }

        $maxChars = isset($input['max_content_chars']) && is_numeric($input['max_content_chars'])
            ? max(60, min(600, (int) $input['max_content_chars']))
            : ($trigger?->max_content_chars ? max(60, min(600, $trigger->max_content_chars)) : null);

        $customPrompt = trim((string) ($input['content_prompt'] ?? $trigger?->content_prompt ?? ''));
        $basePrompt = $customPrompt !== ''
            ? $customPrompt
            : 'Buat 1 jokes Indonesia yang segar, sopan, dan menghibur.';

        if ($maxChars !== null) {
            $basePrompt .= " Wajib ringkas maksimal {$maxChars} karakter.";
        }

        $systemPrompt = implode("\n", [
            $this->settingService->getSystemPrompt(),
            'ATURAN KETAT LAYANAN VAS: Bebas SARA, pornografi, umpatan kasar, politik sensitif, dan tautan eksternal. Berikan teks jokes langsung tanpa salam atau kutip.',
        ]);

        $aiResult = $this->aiManager->generateJoke(
            userPrompt: $basePrompt,
            category: $categoryName,
            extraOptions: [
                'system_prompt' => $systemPrompt,
                'strict_safety' => true,
            ],
        );

        if ($aiResult->success && $aiResult->content !== null) {
            $clean = trim(preg_replace('/^[\"\'\x{201C}\x{201D}]+|[\"\'\x{201C}\x{201D}]+$/u', '', trim($aiResult->content)) ?? $aiResult->content);
            if ($this->guardrail->isSafeForAutoGeneratedJoke($clean)) {
                $text = $maxChars !== null ? Str::limit($clean, $maxChars, '...') : $clean;

                return [
                    'text' => $text,
                    'category' => $categoryName,
                    'source' => 'ai_generated',
                    'joke_slug' => null,
                ];
            }
        }

        $useFallback = $trigger ? (bool) $trigger->fast_fallback_from_bank : true;
        if ($useFallback) {
            $bankJoke = StaticJoke::query()
                ->with('category:id,name')
                ->published()
                ->where('access_level', AccessLevel::Public)
                ->when($categoryId !== null, fn ($q) => $q->where('category_id', $categoryId))
                ->when($maxChars !== null, fn ($q) => $q->whereRaw('CHAR_LENGTH(content) <= ?', [$maxChars]))
                ->inRandomOrder()
                ->first();

            if (! $bankJoke) {
                $bankJoke = StaticJoke::query()
                    ->with('category:id,name')
                    ->published()
                    ->where('access_level', AccessLevel::Public)
                    ->when($categoryId !== null, fn ($q) => $q->where('category_id', $categoryId))
                    ->orderByDesc('published_at')
                    ->first();
            }

            if ($bankJoke) {
                $text = $maxChars !== null ? Str::limit($bankJoke->content, $maxChars, '...') : $bankJoke->content;

                return [
                    'text' => $text,
                    'category' => $bankJoke->category?->name ?? $categoryName,
                    'source' => 'static_bank',
                    'joke_slug' => $bankJoke->slug,
                ];
            }
        }

        return [
            'text' => 'Hidup memang kadang seperti rapat hari Senin, maunya singkat tapi selalu ada lanjutannya.',
            'category' => $categoryName ?? 'Receh',
            'source' => 'emergency_default',
            'joke_slug' => null,
        ];
    }

    /**
     * Dry-run preview returns a safe bank sample without invoking external paid AI APIs.
     *
     * @param  array<string, mixed>  $input
     * @return array{text: string, category: ?string, source: string, joke_slug: ?string}
     */
    private function previewVasContent(?VasTrigger $trigger, array $input): array
    {
        $categoryId = $trigger?->category_id;
        $categoryName = $trigger?->category?->name;

        $maxChars = isset($input['max_content_chars']) && is_numeric($input['max_content_chars'])
            ? max(60, min(600, (int) $input['max_content_chars']))
            : ($trigger?->max_content_chars ? max(60, min(600, $trigger->max_content_chars)) : null);

        $sample = StaticJoke::query()
            ->with('category:id,name')
            ->published()
            ->where('access_level', AccessLevel::Public)
            ->when($categoryId !== null, fn ($q) => $q->where('category_id', $categoryId))
            ->orderByDesc('published_at')
            ->first();

        $rawText = $sample?->content
            ?? 'Contoh konten preview AI Ketawa untuk simulasi koneksi trigger VAS (dry-run).';

        return [
            'text' => $maxChars !== null ? Str::limit($rawText, $maxChars, '...') : $rawText,
            'category' => $sample?->category?->name ?? $categoryName ?? 'Receh',
            'source' => 'dry_run_preview',
            'joke_slug' => $sample?->slug,
        ];
    }
}
