<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Admin Panel & Security Isolation
    |--------------------------------------------------------------------------
    */
    'admin_path' => trim((string) env('ADMIN_PATH', 'panel-ops-9x7k2'), '/'),
    'admin_domain' => env('ADMIN_DOMAIN'),
    'admin_mfa_required' => (bool) env('ADMIN_MFA_REQUIRED', true),
    'trusted_proxies' => env('TRUSTED_PROXIES', '127.0.0.1'),

    'cloudflare' => [
        'access_enabled' => (bool) env('CLOUDFLARE_ACCESS_ENABLED', false),
        'access_team_domain' => env('CLOUDFLARE_ACCESS_TEAM_DOMAIN'),
        'access_aud' => env('CLOUDFLARE_ACCESS_AUD'),
        'turnstile_enabled' => (bool) env('TURNSTILE_ENABLED', false),
        'turnstile_site_key' => env('TURNSTILE_SITE_KEY'),
        'turnstile_secret_key' => env('TURNSTILE_SECRET_KEY'),
        'turnstile_failure_threshold' => (int) env('TURNSTILE_FAILURE_THRESHOLD', 3),
    ],

    /*
    |--------------------------------------------------------------------------
    | Token & Quota Defaults
    |--------------------------------------------------------------------------
    */
    'token' => [
        'default_max_uses' => (int) env('TOKEN_DEFAULT_MAX_USES', 3),
        'default_expires_days' => (int) env('TOKEN_DEFAULT_EXPIRES_DAYS', 1),
        'code_length' => (int) env('TOKEN_CODE_LENGTH', 10),
        'alphabet' => 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789',
        'lock_ttl_seconds' => (int) env('TOKEN_LOCK_TTL_SECONDS', 40),
        'cookie_name' => env('TOKEN_COOKIE_NAME', 'aiketawa_token'),
        'cookie_ttl_minutes' => (int) env('TOKEN_COOKIE_TTL_MINUTES', 60 * 24 * 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | AI Engine & Guardrails
    |--------------------------------------------------------------------------
    */
    'ai' => [
        'primary_provider' => env('AI_PRIMARY_PROVIDER', 'gemini'),
        'fallback_provider' => env('AI_FALLBACK_PROVIDER', 'openai'),
        'timeout_seconds' => (int) env('AI_TIMEOUT_SECONDS', 15),
        'prompt_max_length' => (int) env('AI_PROMPT_MAX_LENGTH', 300),
        'default_max_tokens' => (int) env('AI_DEFAULT_MAX_TOKENS', 320),
        'default_temperature' => (float) env('AI_DEFAULT_TEMPERATURE', 0.85),
        'max_attempts_per_provider' => (int) env('AI_MAX_ATTEMPTS_PER_PROVIDER', 2),
        'key_cooldown_seconds' => (int) env('AI_KEY_COOLDOWN_SECONDS', 60),
        'daily_similarity_threshold' => (float) env('AI_DAILY_SIMILARITY_THRESHOLD', 0.68),
        'baseline_blocklist' => [
            // Pornografi / seksual eksplisit
            'pornografi', 'porno', 'bokep', 'jav', 'hentai', 'mesum', 'cabul', 'ngewe', 'ngentot',
            'entot', 'memek', 'kontol', 'ngocok', 'colmek', 'coli', 'masturbasi', 'onani', 'peju',
            'perkosa', 'pemerkosaan', 'bugil', 'telanjang', 'sange', 'horny', 'milf', 'bdsm', 'fetish',
            'open bo', 'perek', 'lonte', 'pelacur', 'psk', 'gigolo',
            // Umpatan kasar ekstrem
            'anjing', 'bangsat', 'bajingan', 'keparat', 'brengsek', 'jancok', 'jancuk', 'cukimai',
            'tai', 'pantek', 'puki', 'kimak', 'babi', 'kunyuk', 'pecun', 'asu',
            // SARA, ujaran kebencian & kekerasan ekstrem
            'kafir', 'murtad', 'penistaan agama', 'pribumi', 'nonpribumi', 'cina babi', 'antek aseng',
            'bunuh diri', 'bom bunuh diri', 'teroris', 'terorisme', 'bantai', 'pembantaian',
            // Judi online & narkotika
            'slot gacor', 'judol', 'judi online', 'togel', 'sbobet', 'zeus gacor', 'sabu', 'ganja', 'kokain', 'heroin',
        ],
        'providers' => [
            'gemini' => [
                'api_key' => env('GEMINI_API_KEY'),
                'api_keys' => env('GEMINI_API_KEYS'),
                'model' => env('GEMINI_MODEL', 'gemini-2.5-flash'),
                'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
            ],
            'openai' => [
                'api_key' => env('OPENAI_API_KEY'),
                'api_keys' => env('OPENAI_API_KEYS'),
                'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
                'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
            ],
        ],
        'history' => [
            'max_items' => (int) env('AI_HISTORY_MAX_ITEMS', 15),
            'ttl_days' => (int) env('AI_HISTORY_TTL_DAYS', 14),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Leaderboard & Subscriber Points
    |--------------------------------------------------------------------------
    */
    'leaderboard' => [
        'enabled' => (bool) env('LEADERBOARD_ENABLED', true),
        'points_per_ai_joke' => (int) env('LEADERBOARD_POINTS_AI_JOKE', 10),
        'points_per_token_issue' => (int) env('LEADERBOARD_POINTS_TOKEN_ISSUE', 25),
        'points_per_quiz' => (int) env('LEADERBOARD_POINTS_QUIZ', 15),
        'top_limit' => (int) env('LEADERBOARD_TOP_LIMIT', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhook & Log Retention
    |--------------------------------------------------------------------------
    */
    'webhook' => [
        'secret' => env('WEBHOOK_SECRET'),
        'timestamp_tolerance_seconds' => (int) env('WEBHOOK_TIMESTAMP_TOLERANCE', 300),
    ],

    'retention' => [
        'log_ip_anonymize_days' => (int) env('LOG_IP_ANONYMIZE_DAYS', 14),
        'log_prune_days' => (int) env('LOG_PRUNE_DAYS', 90),
    ],

    'alerting' => [
        'email' => env('ALERT_EMAIL'),
        'webhook_url' => env('ALERT_WEBHOOK_URL'),
        'throttle_seconds' => (int) env('ALERT_THROTTLE_SECONDS', 300),
    ],
];
