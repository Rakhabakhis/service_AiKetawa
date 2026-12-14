# Architecture & Implementation Blueprint: Platform Web "AI Ketawa"

Dokumen ini adalah acuan teknis implementasi untuk [prd_platform_web_ai_ketawa_v1.md](./prd_platform_web_ai_ketawa_v1.md). Tujuannya menjaga konsistensi struktur kode, mencegah duplikasi logika (*Single Source of Truth*), memanfaatkan fitur bawaan Laravel/Filament, dan menghindari konflik konfigurasi selama pengerjaan Fase 0 hingga Fase 3.

> **Target Stack:** Laravel 11/12 + PHP 8.3+ + Filament + Laravel Octane (FrankenPHP/Swoole) + PostgreSQL 16+ + Redis + Laravel Horizon + Blade / Alpine.js / Tailwind CSS.

---

## 1. Struktur Folder & File

```text
service_aiketawa/
├── docs/
│   └── architecture_blueprint.md
├── bootstrap/
│   ├── app.php                          # Middleware (TrustProxies, cookie/CSRF, alias akses), exception handler
│   └── providers.php                    # Registrasi AppServiceProvider, AdminPanelProvider, HorizonServiceProvider
├── config/
│   ├── aiketawa.php                     # Seluruh config dari .env (ADMIN_PATH, AI timeout, limit prompt, Turnstile, webhook)
│   ├── octane.php                       # Konfigurasi Laravel Octane (FrankenPHP/Swoole)
│   └── horizon.php                      # Worker queues: token_logs, webhooks, default
├── database/
│   ├── migrations/
│   │   ├── 0001_create_categories_table.php
│   │   ├── 0002_create_static_jokes_table.php
│   │   ├── 0003_create_quizzes_table.php
│   │   ├── 0004_create_quiz_questions_table.php
│   │   ├── 0005_create_tokens_table.php         # UNIQUE(source_trigger, reference_id) & CHECK constraint
│   │   ├── 0006_create_token_logs_table.php
│   │   └── 0007_create_site_settings_table.php
│   └── seeders/
│       ├── SiteSettingSeeder.php        # Default System Prompt, blocklist awal, FAQ, & global access mode
│       └── CategorySeeder.php           # Kategori awal (Receh, Cinta, Kantor, Teman, Keluarga)
├── app/
│   ├── Enums/                           # Single Source of Truth konstanta domain
│   │   ├── AccessLevel.php              # public | token_active
│   │   ├── TokenStatus.php              # active | exhausted | expired | revoked
│   │   ├── QuizType.php                 # trivia | personality
│   │   └── SourceTrigger.php            # manual | payment_gateway | dcb | promo | registration
│   ├── Contracts/
│   │   └── AiProviderInterface.php      # Kontrak standar seluruh provider AI
│   ├── DTOs/
│   │   └── AiJokeResult.php             # Objek hasil terstruktur (content, provider, latencyMs, errorCode)
│   ├── Services/                        # Business logic terpusat (wajib stateless untuk Octane)
│   │   ├── Ai/
│   │   │   ├── AiProviderManager.php    # Orkestrasi primary -> fallback + baca config dinamis
│   │   │   ├── Providers/
│   │   │   │   ├── OpenAiProvider.php
│   │   │   │   └── GeminiProvider.php
│   │   │   └── ContentGuardrailService.php  # Satu-satunya pre-filter & post-filter (normalisasi + regex)
│   │   ├── Token/
│   │   │   ├── TokenService.php         # Generate, verify, reserveQuota, refundQuota, topUp, revoke
│   │   │   └── TokenSessionService.php  # Baca/tulis/hapus HttpOnly encrypted cookie token
│   │   └── Content/
│   │       ├── SiteSettingService.php   # Cache & getter typed untuk site_settings
│   │       ├── PublicContentCacheService.php # Cache konten publik + kalkulasi TTL dinamis published_at
│   │       └── ShareMetaService.php     # Penyusun teks WhatsApp & Open Graph meta dinamis
│   ├── Models/
│   │   ├── User.php                     # Admin Filament (+ 2FA)
│   │   ├── Category.php
│   │   ├── StaticJoke.php
│   │   ├── Quiz.php
│   │   ├── QuizQuestion.php
│   │   ├── Token.php
│   │   ├── TokenLog.php                 # Trait bawaan Laravel MassPrunable
│   │   └── SiteSetting.php
│   ├── Observers/                       # Satu pintu invalidasi cache saat data berubah
│   │   ├── CategoryObserver.php
│   │   ├── StaticJokeObserver.php
│   │   ├── QuizObserver.php
│   │   └── SiteSettingObserver.php
│   ├── Http/
│   │   ├── Middleware/
│   │   │   ├── EnsureGlobalAccessMode.php   # Cek toggle Open Landing vs Full Token-Gated
│   │   │   ├── EnsureActiveToken.php        # Validasi cookie/header token untuk fitur & konten gated
│   │   │   ├── VerifyWebhookSignature.php   # HMAC-SHA256 + timestamp tolerance ±5 menit
│   │   │   ├── VerifyTurnstile.php          # Wajib Turnstile jika gagal verify >3x
│   │   │   └── AdminSecurityHeaders.php     # X-Robots-Tag noindex, nofollow & proteksi header Cloudflare Access
│   │   ├── Requests/
│   │   │   ├── VerifyTokenRequest.php
│   │   │   ├── GenerateJokeRequest.php      # Validasi prompt maks 250–300 karakter & category
│   │   │   └── WebhookTokenTriggerRequest.php
│   │   └── Controllers/
│   │       ├── Web/                     # Halaman Blade SSR
│   │       │   ├── LandingController.php    # Beranda, FAQ/Info Paket, Kategori
│   │       │   ├── JokePageController.php   # /jokes/{slug} (halaman share & OG)
│   │       │   ├── QuizPageController.php   # /kuis/{slug} (termasuk ?hasil= untuk OG personality)
│   │       │   └── TokenGateController.php  # Gerbang input token saat Full Token-Gated aktif
│   │       └── Api/                     # JSON Endpoints
│   │           ├── PublicContentController.php
│   │           ├── JokeLikeController.php
│   │           ├── TokenAuthController.php  # verify & logout
│   │           ├── AiJokeController.php
│   │           └── WebhookTokenController.php
│   ├── Jobs/
│   │   ├── RecordTokenLogJob.php        # Queue: token_logs
│   │   └── ProcessWebhookTokenJob.php   # Queue: webhooks (pengiriman notifikasi asinkron)
│   ├── Notifications/
│   │   └── SystemHealthAlertNotification.php # Alert Telegram/Slack/Email jika AI down berturut-turut
│   ├── Console/Commands/
│   │   ├── SyncExpiredTokensCommand.php      # Sinkronisasi status active -> expired
│   │   ├── FlushJokeLikesCommand.php         # Flush likes:buffer:static_jokes ke PostgreSQL
│   │   ├── AnonymizeOldTokenLogsCommand.php  # IP masking log >7–14 hari
│   │   └── GenerateDailyFallbackJokeCommand.php # Fallback AI jika admin belum menjadwalkan joke hari ini
│   └── Filament/                        # Panel Admin & CMS (terisolasi dari frontend publik)
│       ├── Resources/
│       │   ├── TokenResource.php        # Generate Manual, Revoke, Top-up/Reset memanggil TokenService
│       │   ├── TokenLogResource.php     # Read-only log & filter is_fallback/error_code
│       │   ├── CategoryResource.php
│       │   ├── StaticJokeResource.php
│       │   └── QuizResource.php         # Termasuk RelationManager/Repeater QuizQuestion
│       ├── Pages/
│       │   └── SiteAndAiSettingsPage.php # Form kelola site_settings
│       └── Widgets/
│           └── TokenStatsOverview.php   # KPI Cards
├── resources/
│   ├── css/app.css                      # Tailwind CSS
│   ├── js/app.js                        # Alpine.js & helper fetch/share
│   └── views/
│       ├── layouts/app.blade.php        # Slot meta OG dinamis, navbar, modal token
│       ├── pages/
│       │   ├── home.blade.php
│       │   ├── joke-detail.blade.php
│       │   ├── quiz-play.blade.php
│       │   ├── token-gate.blade.php
│       │   └── faq.blade.php
│       └── components/
│           ├── ai-generator-box.blade.php
│           ├── token-modal.blade.php
│           ├── token-status-drawer.blade.php
│           ├── joke-card.blade.php
│           └── share-buttons.blade.php
├── routes/
│   ├── web.php                          # Rute SSR + rute jebakan 404 (/admin, /dashboard, /cms)
│   ├── api.php                          # Endpoint /api/*
│   └── console.php                      # Scheduler: prune, sync-expired, flush-likes, fallback joke, anonymize IP
└── tests/
    └── Feature/
        ├── TokenServiceConcurrencyTest.php
        ├── AiJokeEndpointTest.php
        ├── GlobalAccessModeTest.php
        └── WebhookIdempotencyTest.php
```

---

## 2. Aturan *Single Source of Truth* (Anti-Duplikasi)

1. **Mutasi Token Hanya Melalui `TokenService`:**
   * Dilarang membuat, merevisi status, atau mengubah `used_count`/`max_uses` langsung dari Filament Form/Controller/Command.
   * Filament Actions (*Generate Manual*, *Revoke*, *Top-up/Reset*), `WebhookTokenController`, dan `AiJokeController` seluruhnya memanggil `TokenService` agar generator *CSPRNG*, normalisasi kapital, `UNIQUE(source_trigger, reference_id)`, pemulihan `exhausted -> active`, serta pola *reserve-then-refund* konsisten di satu tempat.
2. **Orkestrasi AI Hanya Melalui `AiProviderManager`:**
   * Dipakai bersama oleh `AiJokeController` ("Tanya AI") dan `GenerateDailyFallbackJokeCommand` (*fallback* "Jokes Hari Ini"). Logika *timeout*, perpindahan provider cadangan, dan pembacaan parameter dari `SiteSettingService` tidak ditulis ulang di luar kelas ini.
3. **Filter Kata Terlarang Hanya Melalui `ContentGuardrailService`:**
   * *Pre-filter* input dan *post-filter* output menggunakan normalisasi anti-*leetspeak* dan pencocokan regex *word-boundary* yang sama dari sumber *blocklist* di `SiteSettingService`.
4. **Invalidasi Cache Terpusat di `Observers` & `Scheduler`:**
   * Dilarang menaruh `Cache::forget(...)` berulang di Filament Resource/Pages. Perubahan dari Filament, Seeder, atau CLI otomatis memicu `Observers` yang memanggil `PublicContentCacheService`.
5. **Maksimalkan Fitur Bawaan Laravel (Jangan Buat Ulang):**
   * *Rate Limiting*: `RateLimiter::for(...)` di `AppServiceProvider`.
   * *Atomic Lock*: `Cache::lock("lock:token_use:{$code}", 40)` (bukan `Redis::setnx` manual).
   * *Log Pruning*: Trait `MassPrunable` pada `TokenLog` + `model:prune --chunk=2000`.
   * *Konstanta Domain*: PHP Backed `Enums` yang di-*cast* di Model, dipakai oleh Request Validation, `TokenService`, dan Filament.

---

## 3. Daftar Pencegahan Konflik Teknis

1. **Cookie `HttpOnly` pada `routes/api.php`:**
   * Secara default, grup `api` di Laravel tidak menjalankan `EncryptCookies` dan `AddQueuedCookiesToResponse`.
   * **Wajib:** Daftarkan middleware cookie (serta perlindungan CSRF untuk *first-party browser* via `<meta name="csrf-token">` + `SameSite=Lax`) pada endpoint token/konten di `bootstrap/app.php`.
2. **Isolasi Livewire Khusus Panel Admin:**
   * Frontend publik murni menggunakan **Blade + Alpine.js** (tanpa Livewire).
   * **Wajib:** Prefix rute internal Livewire ke `/{ADMIN_PATH}/livewire/...` (atau gunakan subdomain khusus admin) agar seluruh endpoint Livewire ikut terlindungi gerbang **Cloudflare Access**.
3. **Rute Jebakan (`/admin`, `/dashboard`, `/cms`) vs `ADMIN_PATH`:**
   * Rute jebakan yang mengembalikan `404` hanya didaftarkan jika `config('aiketawa.admin_path')` tidak sama dengan nama rute jebakan tersebut.
4. **Urutan & Prefix Route Slug Publik:**
   * Selalu gunakan prefix eksplisit (`/jokes/{slug}`, `/kuis/{slug}`), jangan mendaftarkan `/{slug}` di root agar tidak bentrok dengan `/faq`, `/token-gate`, `/api/*`, atau `/{ADMIN_PATH}`.
5. **Kepatuhan *Stateless* Laravel Octane:**
   * Dilarang membaca `env()` di luar `config/*.php`.
   * Dilarang menyimpan data dinamis (`site_settings`, token aktif) di properti static/singleton PHP; seluruh pembacaan dinamis wajib melalui Redis (`Cache::remember`).
6. **Sinkronisasi Versi Framework saat Inisialisasi:**
   * Kunci kompatibilitas versi **Laravel (11/12)** dan **Filament (v3/v4)** di `composer.json` pada Fase 0 sebelum men-generate Resource dan konfigurasi 2FA.
