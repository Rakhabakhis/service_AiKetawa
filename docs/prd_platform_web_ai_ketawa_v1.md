# Product Requirement Document (PRD): Platform Web "AI Ketawa" (v1)

## 1. Ringkasan Produk & Tujuan

**AI Ketawa** adalah platform hiburan berbasis web yang menggabungkan layanan generator jokes interaktif berbasis AI dengan konten hiburan terkurasi (jokes harian, kategori favorit, serta kuis/tantangan lucu). Platform ini dibangun menggunakan arsitektur **Full Laravel** dengan **PostgreSQL** dan **Redis** yang dioptimalkan untuk menangani potensi trafik tinggi, dilengkapi sistem kontrol kuota ketat (default: 1 token = 3 kali penggunaan), keamanan API Key terpusat di backend, *guardrail* konten berlapis, pemicu (*trigger*) otomatis yang fleksibel, serta **CMS terintegrasi** dengan dukungan multi-tipe kuis dan pengamanan dashboard ramah IP dinamis.

### Tujuan Utama

* Menyediakan pengalaman generator jokes AI yang cepat, lucu, aman dari konten sensitif, dan langsung ke inti tanpa percakapan bertele-tele.
* Menjamin keamanan kredensial API AI, integritas kuota pengguna bebas *race condition*, serta proteksi berlapis pada panel admin backend.
* Memastikan performa tetap responsif di bawah lonjakan trafik melalui strategi *caching*, *asynchronous logging*, *batch log pruning*, dan *indexing* database yang tepat.
* Memudahkan tim operasional mengelola konten statis, kategori, variasi kuis interaktif, dan konfigurasi AI melalui satu dashboard CMS tanpa perlu mengubah kode.
* Mendorong pertumbuhan organik dan evaluasi konversi melalui fitur berbagi konten yang rapi serta pelacakan *funnel* ringan.

## 2. Model Akses & Alur Pengguna (*User Flow*)

Platform mendukung kontrol akses berlapis yang dapat diubah sewaktu-waktu melalui CMS:

### A. Mode Akses Global

Admin dapat mengatur perilaku halaman utama melalui *toggle* di CMS:

* **Open Landing, Gated AI (Default):** Halaman beranda, FAQ, daftar kategori, dan konten berlabel *Publik* dapat diakses bebas tanpa token, sementara fitur "Tanya AI" dan konten eksklusif dikunci dengan token.
* **Full Token-Gated:** Seluruh halaman konten dan endpoint publik platform mewajibkan token aktif sejak awal kunjungan, **dengan pengecualian terbatas** untuk:
  * Halaman gerbang input token & informasi cara aktivasi paket/FAQ (agar pengunjung baru tahu cara memperoleh token).
  * *Meta tag* **Open Graph** dasar pada halaman *entry* agar tautan tetap menghasilkan pratinjau rapi saat dibagikan oleh crawler media sosial/WhatsApp.
  * Seluruh endpoint API konten publik wajib ikut memeriksa *toggle* mode akses global di server agar tidak bisa di-*bypass* langsung.

### B. Hak Akses Konten CMS (Kuis, Tantangan, & Jokes Khusus)

Setiap konten yang dibuat di CMS memiliki pengaturan `access_level` masing-masing:

* **`public` (Gratis):** Dapat diakses dan dimainkan oleh semua pengunjung tanpa token (selama mode global bukan `Full Token-Gated`). Di akhir kuis, sistem menampilkan tombol ajakan (*CTA*) menuju fitur "Tanya AI" serta tombol **Bagikan Hasil**.
* **`token_active` (Khusus Pemilik Token Aktif):** Hanya dapat diakses oleh pengguna yang memiliki sesi token berstatus `active` (belum kedaluwarsa, belum dicabut, atau belum habis masa berlakunya). **Aturan Penting:** Mengakses konten atau bermain kuis pada mode ini **tidak memotong kuota 3x generate AI**.

### C. Alur Utama Fitur "Tanya AI"

1. Pengguna mengetik permintaan jokes (dibatasi maksimal **250–300 karakter**) atau memilih kategori/*mood* (*Lucu, Santai, Romantis, Garing, Satir*) pada kotak "Tanya AI".
2. Jika belum ada sesi token aktif, sistem memunculkan modal input kode token atau tombol **Aktivasi Paket** (pada v1, tombol ini mengarahkan pengguna ke halaman info paket/partner eksternal seperti DCB/telco atau *payment gateway* yang terhubung ke webhook).
3. Frontend mengirim `{ prompt, category }` ke Backend Proxy, sementara identifikasi token dikirim melalui *HttpOnly encrypted cookie* sesi (atau header `X-Access-Token` bila diperlukan; dilarang mengirim token via URL *query string*).
4. Backend memvalidasi status & masa berlaku token, memeriksa *pre-filter* kata terlarang, melakukan reservasi kuota aman, dan meneruskan permintaan ke API AI.
5. Backend memeriksa *post-filter* pada hasil AI, lalu mengembalikan 1 hasil jokes beserta informasi sisa kuota (contoh: **Sisa kuota: 2/3**).

### D. Persistensi Sesi Token & Fitur "Cek Status"

* **Penyimpanan Sesi Aman (`HttpOnly` Cookie):** Setelah kode token berhasil diverifikasi via `POST /api/token/verify`, server menyimpan kode token di **`HttpOnly`, `Secure`, `SameSite=Lax` Encrypted Cookie** (sesi Laravel) — bukan di `localStorage`. Pendekatan ini mencegah pencurian token via XSS sekaligus memungkinkan *Server-Side Rendering* (Blade) memvalidasi hak akses sebelum me-render halaman tanpa *flicker*.
* **Menu "Cek Status" & Keluar/Ganti Token:** Tersedia di navigasi utama agar pengguna dapat memeriksa informasi token yang sedang aktif (sisa kuota AI, status aktif, dan masa berlaku) serta opsi keluar/ganti kode token baru melalui endpoint `POST /api/token/logout`.

## 3. Spesifikasi Fungsional (*Functional Requirements*)

### A. Mesin Generator Jokes AI (*One-Shot Mode*)

* **Mode *Stateless*:** Tidak mengirimkan riwayat percakapan (*chat history*) ke API AI agar hemat biaya token dan mencegah AI mengajak mengobrol.
* **Batasan Input Pengguna:** Input `prompt` dibatasi maksimal **250–300 karakter** untuk mencegah *prompt injection* panjang dan pembengkakan biaya *input token*.
* **System Prompt Dinamis di Backend:** Instruksi sistem disisipkan otomatis di server (dapat diedit melalui CMS) dengan aturan dasar: bahasa Indonesia, langsung memberikan 1 jokes (*setup* dan *punchline*), tanpa salam pembuka, penjelasan tambahan, atau pertanyaan balik.
* **Guardrail Konten Berlapis (Anti-SARA & Anti-*Prompt Injection*):**
  * **Pre-Filter *Blocklist* di Backend:** Memeriksa input pengguna sebelum dikirim ke API AI menggunakan normalisasi teks (anti-*leetspeak*, spasi/tanda baca berlebih) dan pencocokan *word-boundary* regex agar terhindar dari *false positive*. Jika terblokir, sistem menampilkan pesan jelas bahwa topik tidak diizinkan dan **kuota tidak terpotong**.
  * **Proteksi *Prompt Injection*:** Aturan tegas di *System Prompt* agar AI menolak permintaan di luar pembuatan jokes (misal: meminta esai, kode, atau mengabaikan instruksi sistem) dengan balasan singkat yang sopan.
  * **Post-Filter Output AI:** Memeriksa hasil respons AI terhadap *blocklist* / filter keamanan sebelum ditampilkan ke pengguna. Jika output AI melanggar, respons ditahan, kuota di-*refund*, dan pengguna mendapat pesan ramah untuk mencoba topik lain.
* **Konfigurasi Parameter AI:** Mendukung pengaturan `max_tokens` (disarankan **250–400** untuk mengakomodasi tokenisasi Bahasa Indonesia dan mencegah *punchline* terpotong; nonaktifkan/batasi *thinking budget* bila memakai model *reasoning*) serta `temperature` (kisaran **0.8–0.9**) langsung dari dashboard.
* **Abstraksi Provider & Mekanisme *Fallback* (`AiProviderInterface`):**
  * Pemanggilan API AI dibungkus dalam *interface* terpisah agar pergantian model/penyedia AI di masa depan tidak mengganggu logika inti.
  * Mendukung **model/provider cadangan (*fallback*)** yang otomatis dipanggil apabila model utama mengalami *timeout* atau *rate limit*.
  * Jika seluruh provider tetap gagal, antarmuka menampilkan pesan error bergaya santai disertai pemberitahuan jelas bahwa **kuota token pengguna tidak terpotong**.

### B. Sistem Token & *Trigger-Agnostic* Generator

* **Layanan Inti Terpusat (`TokenService`):** Pembuatan token dipisahkan dari logika bisnis/pembayaran dengan parameter dinamis (`max_uses`, `source_trigger`, `expires_at`, `reference_id`, `metadata`).
* **Dukungan Multi-Trigger & Pengiriman Token:** Siap dipicu oleh generate manual admin, *webhook* pembayaran (*Direct Carrier Billing*/pulsa atau *payment gateway*), klaim promo, atau registrasi pengguna. Endpoint webhook mendukung:
  * **Mode Sinkron:** Langsung membuat token dan mengembalikan `{ token_code, max_uses, expires_at }` di respons HTTP webhook untuk ditampilkan oleh sistem partner/halaman sukses bayar.
  * **Mode Asinkron:** Memproses *queue* untuk mengirim kode token ke pengguna melalui kanal notifikasi eksternal (WhatsApp/SMS/Email) bila partner memakai pola *callback*.
* **Format Kode Token:** Kombinasi **10–12 karakter** alfanumerik kapital acak tanpa karakter ambigu (`0`, `O`, `1`, `I`) yang dihasilkan dengan *CSPRNG* (`random_int()`). Input pengguna dinormalisasi menjadi huruf kapital (*uppercase*) saat verifikasi.
* **Integritas Kuota (Pola *Reserve-then-Refund*) & Anti-*Race Condition*:**
  * **Redis Atomic Lock (`lock:token_use:{token_code}`):** Dipasang di lapis awal dengan TTL **35–45 detik** (harus lebih besar dari total akumulasi *timeout* provider utama + *fallback*) dan wajib dilepas di blok `finally`.
  * **Database Transaction Singkat (<5 ms) Tanpa HTTP Call:** Di dalam transaksi PostgreSQL (`lockForUpdate()`), sistem memvalidasi `status === 'active'`, `expires_at` belum lewat, dan `used_count < max_uses`, lalu **langsung mereservasi kuota (`used_count + 1`)** dan melakukan *commit* sebelum memanggil API AI. Koneksi database **tidak boleh** ditahan saat menunggu respons HTTP API AI.
  * **Transaksi Kompensasi (*Refund*):** Jika provider utama maupun *fallback* gagal atau hasil terblokir *post-filter*, backend mengeksekusi transaksi kompensasi (`used_count - 1`) sehingga kuota tetap utuh.
  * **Database Constraint:** Tabel `tokens` dilindungi *constraint* `CHECK (used_count >= 0 AND used_count <= max_uses)` sebagai pengaman terakhir.
* **Sinkronisasi Status Kedaluwarsa & Top-Up:**
  * Validasi di `TokenService` selalu memeriksa `expires_at` secara *real-time* (mengubah status ke `expired` secara otomatis jika sudah lewat batas waktu) dan didukung *scheduled job* harian agar metrik KPI di dashboard tetap akurat.
  * Jika admin melakukan *Reset / Top-up Kuota* pada token berstatus `exhausted`, status otomatis dikembalikan menjadi `active` (selama belum `expired` atau `revoked`).
* **Idempotensi Webhook:** Menyimpan pasangan **`UNIQUE(source_trigger, reference_id)`** (dengan `reference_id = NULL` untuk generate manual) untuk mencegah pembuatan token ganda akibat *webhook* berulang sekaligus menghindari bentrok ID antar-partner berbeda.

### C. Dashboard Monitoring & CMS Terintegrasi

Dibangun dalam satu panel admin backend menggunakan **Filament**:

* **Monitoring Token, Log & Alerting:**
  * *KPI Cards*: Total token diterbitkan, token aktif vs. habis (*exhausted*) vs. kedaluwarsa (*expired*), serta persentase pemakaian (*redemption rate*).
  * *Manajemen Token*: Tabel daftar token, progres kuota (`used_count / max_uses`), status (`active`, `exhausted`, `expired`, `revoked`), sumber *trigger*, filter, serta aksi cepat (*Generate Manual*, *Revoke*, *Reset/Top-up Kuota*).
  * *Log Aktivitas*: Riwayat pemakaian AI (waktu, kode token, topik, IP, provider yang digunakan, penanda *fallback*, status/kode error respons, dan *latency*).
  * *Real-Time Alerting*: Notifikasi otomatis (Telegram/Slack/Email) jika provider AI utama & *fallback* gagal beruntun (misal saldo/limit API habis) atau *worker* Horizon berhenti.
* **Manajemen Kategori, Jokes & Jadwal Harian:**
  * CRUD **Kategori** (*Receh, Cinta, Kantor, Teman, Keluarga*, dll.) termasuk unggah gambar/ikon kategori dan urutan tampil.
  * CRUD jokes statis, penandaan **Jokes Hari Ini**, jadwal tayang (`published_at`), serta pengaturan `access_level` (`public` / `token_active`).
  * **Aturan Prioritas "Jokes Hari Ini":** Konten kurasi admin yang ditandai *daily featured* untuk tanggal aktif menjadi prioritas utama; *Task Scheduler* AI harian hanya bertugas sebagai **cadangan (*fallback*)** apabila admin belum menjadwalkan konten untuk hari tersebut.
* **Manajemen Kuis & Tantangan (Multi-Tipe):** CRUD judul kuis, *slug*, daftar pertanyaan, opsi jawaban, *toggle* `access_level` (`public` / `token_active`), serta pilihan **Jenis Tipe Kuis (`quiz_type`)** yang dapat ditentukan admin per kuis:
  1. **Tipe Trivia / Tebak-Tebakan Lucu (`trivia`):** Setiap pertanyaan memiliki kunci jawaban benar (atau jawaban paling *nyeleneh*). Di akhir kuis, sistem menghitung skor akhir (misal: `4/5`) dan menampilkan pesan *punchline* sesuai rentang skor yang diatur di CMS.
  2. **Tipe Kepribadian / Mood (`personality`):** Tidak ada jawaban benar atau salah. Setiap opsi jawaban memetakan poin ke kategori hasil tertentu (misal: *"Tipe Jokes Kamu: Satir Kantoran"*), lalu menampilkan kartu hasil akhir yang dilengkapi tombol **Bagikan Hasil** ke WhatsApp atau media sosial.
  * *Pemrosesan Ringan (Non-Hadiah):* Seluruh data soal dan pemetaan hasil dikirim sekaligus dari *cache* Redis ke frontend, sehingga perpindahan soal dan perhitungan hasil berjalan instan di browser tanpa memanggil API AI. *(Catatan: Mode client-side ini khusus untuk kuis hiburan tanpa hadiah/undian; jika di masa depan ada kuis berhadiah, validasi skor wajib dipindahkan ke backend).*
* **Pengaturan Sistem & AI (*Site & AI Config*):** Form untuk mengubah *System Prompt*, parameter AI, konfigurasi model utama & *fallback*, daftar kata terlarang (*blocklist*), teks FAQ, detail harga/paket langganan, dan *toggle* mode akses global.

### D. Pertumbuhan Organik (*Viral Share Loop*) & Analitik *Funnel*

* **Fitur Bagikan & Open Graph (OG):**
  * Tombol **Bagikan** otomatis menyusun teks siap kirim (termasuk ke WhatsApp) beserta tautan kembali ke platform.
  * **Jokes Statis & Kuis:** Menggunakan URL publik ber-`slug` (`/jokes/{slug}`, `/kuis/{slug}`) dengan *meta tag* Open Graph dinamis. Untuk hasil kuis *personality*, tautan dapat menyertakan parameter hasil (misal `/kuis/{slug}?hasil={result_key}`) agar pratinjau OG menampilkan kartu hasil kepribadiannya.
  * **Hasil Jokes AI (*Stateless*):** Membagikan teks jokes hasil AI beserta tautan ke halaman beranda / "Tanya AI" tanpa menyimpan atau mempublikasikan riwayat *prompt* pengguna ke URL publik.
* **Pelacakan *Funnel* Konversi Ringan:** Integrasi alat analitik ringan (seperti Plausible, Umami, atau Google Analytics 4) untuk mencatat *event* kunci: kunjungan beranda, klik fitur **Tanya AI**, kemunculan modal input token, keberhasilan verifikasi token, penyelesaian kuis, dan klik tombol aktivasi paket.

## 4. Arsitektur Teknis, Performa & Keamanan

### A. Tech Stack Inti (Full Laravel + PostgreSQL + Redis)

| Lapisan | Teknologi Pilihan | Peran & Alasan Pemilihan |
| :--- | :--- | :--- |
| **Backend & Framework** | **PHP 8.3+ & Laravel** (versi stabil terbaru) | Fondasi *monolith* terstruktur yang mempercepat pengembangan API, *business logic*, dan automasi *scheduler*. |
| **Application Runtime** | **Laravel Octane** (FrankenPHP / Swoole) | Menjaga aplikasi tetap berjalan di memori (*in-memory*) untuk *throughput* tinggi. Seluruh variabel `.env` wajib dibaca lewat `config()` dan layanan inti (`TokenService`, provider AI, *settings*) wajib *stateless* antar-*request*. |
| **Frontend Publik & UI** | **Blade + Alpine.js + Tailwind CSS** *(opsi alternatif: Inertia.js + Vue/React)* | Ringan dan cepat untuk halaman konten publik, modal token, serta interaksi kuis di sisi browser. |
| **Admin & CMS** | **Filament** | Panel admin dan CMS terintegrasi langsung dengan model, *observer*, dan *cache* Laravel tanpa server CMS terpisah. |
| **Database Utama** | **PostgreSQL** (disarankan v16+) | Tangguh menangani *concurrency* tinggi (*MVCC* & *row-level locking*), mendukung tipe **`JSONB`**, *check constraint*, dan `timestamptz` untuk akurasi zona waktu. |
| **Cache, Rate Limit, Lock & Queue** | **Redis + Laravel Horizon** | Menangani *application caching*, *rate limiting* berbasis IP, *atomic lock*, sesi aplikasi, buffer *like*, dan antrean log asinkron. |
| **CDN & Proteksi Jaringan** | **Cloudflare** (Proxy/Edge Caching + Zero Trust Access + Turnstile) | *Edge caching* khusus aset statis (bukan HTML dinamis berbasis cookie), gerbang *Zero Trust* admin, serta konfigurasi wajib `TrustProxies` (`CF-Connecting-IP`) di Laravel. |
| **Analitik *Funnel*** | **Plausible / Umami / GA4** | Memantau alur konversi pengunjung secara ringan tanpa membebani database aplikasi. |

### B. Arsitektur & Pola Penggunaan Redis

Redis digunakan sebagai tulang punggung performa (*in-memory store*) dengan mengaktifkan `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, dan `SESSION_DRIVER=redis` agar server aplikasi tetap *stateless* dan ringan:

* **Kebijakan Memori Redis (`maxmemory-policy`):** Wajib disetel ke **`noeviction`** dengan alokasi RAM yang cukup, pemantauan penggunaan memori, serta TTL tegas pada seluruh key *cache* — atau memisahkan koneksi/instance Redis khusus `cache` (`allkeys-lru`) dari Redis `queue/lock/session` (`noeviction`) agar *job* Horizon dan *atomic lock* tidak pernah terhapus diam-diam saat memori penuh.

| Fungsi Redis | Contoh Pola *Key* | Strategi *TTL* & Invalidasi | Peran Spesifik |
| :--- | :--- | :--- | :--- |
| **Application Caching** | `jokes:public:daily`, `categories:list`, `quizzes:detail:{id}`, `settings:site` | TTL 1–24 jam (atau dihitung dinamis hingga waktu `published_at` terjadwal berikutnya); *auto-invalidate* lewat **Model Observer** & *Scheduler*. | Menahan >80% trafik baca publik agar tidak membebani PostgreSQL. |
| **Rate Limiting** | `throttle:token_verify:{ip}`, `throttle:ai_gen:{ip}`, `throttle:joke_like:{ip}`, `throttle:admin_login:{ip}` | *Sliding window* 1 menit (blokir sementara 15–30 menit untuk login admin) menggunakan IP asli dari `CF-Connecting-IP`. | Mencegah *brute-force* token, *spam* API AI, *spam like*, dan percobaan login ilegal. |
| **Atomic Lock** | `lock:token_use:{token_code}` | TTL **35–45 detik** (lebih besar dari akumulasi *timeout* primary + *fallback*), dilepas otomatis di blok `finally`. | Mencegah klik ganda bersamaan di level memori sebelum reservasi kuota di PostgreSQL. |
| **Like Buffer** | `likes:buffer:static_jokes` | *Flush* berkala ke PostgreSQL tiap 1–5 menit via *Scheduler*. | Mencegah *write spike* dan menghindari invalidasi cache berulang saat banyak klik *like*. |
| **Asynchronous Queue** | `queues:token_logs`, `queues:webhooks` | Dikelola oleh **Laravel Horizon** dengan mekanisme *retry* otomatis jika gagal. | Memindahkan `INSERT` log & notifikasi webhook asinkron ke latar belakang agar respons utama cepat. |
| **Session Store** | `session:{session_id}` | Sesuai konfigurasi *session lifetime* Laravel. | Menyimpan sesi login admin Filament dan sesi token pengguna (*HttpOnly cookie*) secara terpusat. |

### C. Optimasi Performa, Retensi Data & Backup

* **Kebijakan Retensi Data (*Batch Log Pruning*) & Privasi:** Menggunakan *Laravel Mass Prunable* terjadwal secara **batch/chunk** (misal 1.000–5.000 baris per eksekusi) untuk meringkas metrik harian lalu membersihkan/mengarsipkan baris mentah di `token_logs` yang usianya >60–90 hari (untuk mencegah *table bloat* dan lonjakan *autovacuum* PostgreSQL). Disarankan melakukan *masking/anomisasi* `ip_address` pada log berusia >7–14 hari demi kepatuhan privasi data (UU PDP).
* **Timeout Koneksi AI:** Menerapkan batas *timeout* ketat pada HTTP Client (**10–15 detik** per provider) saat memanggil API AI agar *worker* server tidak tersandera ketika penyedia AI sedang lambat.
* **Otomasi Konten Harian (*Fallback*):** *Laravel Task Scheduler* berjalan 1 kali sehari untuk memeriksa ketersediaan "Jokes Hari Ini"; hanya memanggil API AI sebagai cadangan apabila admin belum menjadwalkan konten kurasi untuk tanggal tersebut.
* **Backup Database Otomatis:** Backup PostgreSQL terenkripsi harian (misal `pg_dump` / *point-in-time recovery* ke *object storage*) karena tabel `tokens` bernilai komersial.

### D. Keamanan API & Dashboard Admin (Kompatibel IP Dinamis)

* **Backend Proxy Pattern:** Seluruh API Key AI disimpan di file `.env` server. Frontend dilarang mengakses endpoint penyedia AI secara langsung.
* **Trusted Proxies (`CF-Connecting-IP`):** Middleware `TrustProxies` wajib membaca IP asli pengunjung dari header Cloudflare agar *rate limiting* dan audit log akurat serta tidak memblokir seluruh pengguna sekaligus.
* **Isolasi Rute Admin (`ADMIN_PATH` & Subdomain/Livewire Prefix):**
  * Rute standar (`/admin`, `/dashboard`, `/cms`) dinonaktifkan. URL panel admin menggunakan path acak via `config('app.admin_path')` (dari `.env`, misal `ADMIN_PATH=panel-ops-9x7k2`), **atau lebih disarankan menggunakan subdomain terpisah** khusus admin (misal `ops-9x7k2.domain.com`).
  * Rute internal Livewire (`/livewire/update`, `/livewire/upload-file`) wajib diprefix di bawah `/{ADMIN_PATH}/livewire/...` agar ikut terlindungi oleh gerbang Cloudflare Access dan tidak terbuka di rute publik.
* **Anti-Indeksing & Respon `404`:** Tidak mencantumkan rute admin di `robots.txt`. Server mengirim header `X-Robots-Tag: noindex, nofollow` pada rute admin dan mengembalikan `404 Not Found` untuk rute jebakan (`/admin`, `/dashboard`, `/cms`) serta akses langsung ke *origin* tanpa header Cloudflare Access yang valid.
* **Gerbang *Zero Trust* (Cloudflare Access):** Memasang verifikasi OTP berbasis email terdaftar di sisi Cloudflare sebelum trafik masuk ke rute/subdomain admin, sehingga tetap aman diakses dari jaringan IP dinamis.
* **Penguncian Level Aplikasi & Anti-Bot:** Wajib **2FA** (*Google Authenticator / Authy*), menonaktifkan rute registrasi admin publik, *rate limiting* login ketat (3–5 percobaan/menit per IP), serta **Cloudflare Turnstile** pada modal verifikasi token apabila terjadi >3x kegagalan verifikasi beruntun.
* **Keamanan Webhook:** Verifikasi *HMAC-SHA256 signature* disertai validasi **header timestamp** (toleransi maks ±5 menit) untuk mencegah *replay attack*.

### E. Skema Database & Strategi Indexing (PostgreSQL)

Seluruh kolom waktu menggunakan tipe `timestamptz` (*timestamp with time zone*) agar pengecekan masa berlaku token dan jadwal tayang konten konsisten, sementara data terstruktur dinamis pada kuis dan metadata menggunakan tipe **`JSONB`** bawaan PostgreSQL.

| Tabel | Kolom Utama & Tipe Khusus PostgreSQL | Indexing & Constraint Utama | Fungsi |
| :--- | :--- | :--- | :--- |
| **`tokens`** | `id`, `code` (`VARCHAR`), `max_uses` (default 3), `used_count` (default 0), `status`, `source_trigger`, `reference_id` (nullable), `metadata` (`JSONB`, nullable), `last_used_at` (`timestamptz`, nullable), `expires_at` (`timestamptz`, nullable), `created_at` (`timestamptz`) | `UNIQUE(code)`, `UNIQUE(source_trigger, reference_id)`, `INDEX(status, expires_at)`, `CHECK (used_count >= 0 AND used_count <= max_uses)` | Master data token, reservasi & validasi kuota instan dengan *row locking*. |
| **`token_logs`** | `id`, `token_id` (FK), `prompt_topic`, `category`, `ip_address` (`INET`/`VARCHAR`), `ai_provider`, `is_fallback` (`BOOLEAN`), `ai_status`, `error_code` (nullable), `response_time_ms`, `created_at` (`timestamptz`) | `INDEX(token_id)`, `INDEX(created_at)` | Audit trail pemakaian AI dan monitoring kesehatan provider (dengan *batch pruning*). |
| **`categories`** | `id`, `name`, `slug` (`VARCHAR`), `image_path` (nullable), `sort_order`, `created_at` (`timestamptz`), `updated_at` (`timestamptz`) | `UNIQUE(slug)`, `INDEX(sort_order)` | Master data kategori jokes beserta aset gambar/ikon untuk CMS. |
| **`static_jokes`** | `id`, `category_id` (FK), `slug` (`VARCHAR`), `content`, `access_level`, `is_daily_featured` (`BOOLEAN`), `likes_count` (default 0), `published_at` (`timestamptz`), `created_at` (`timestamptz`), `updated_at` (`timestamptz`) | `UNIQUE(slug)`, `INDEX(access_level, is_daily_featured, published_at)`, `INDEX(category_id, published_at)` | Penyimpanan konten jokes statis, favorit, dan terjadwal. |
| **`quizzes`** | `id`, `slug` (`VARCHAR`), `title`, `description`, `quiz_type` (`trivia`/`personality`), `results_json` (**`JSONB`**), `access_level`, `is_published` (`BOOLEAN`), `created_at` (`timestamptz`) | `UNIQUE(slug)`, `INDEX(access_level, is_published)` | Master data kuis, tipe permainan, dan pemetaan hasil akhir. |
| **`quiz_questions`** | `id`, `quiz_id` (FK), `question_text`, `options_json` (**`JSONB`**), `order_index` | `INDEX(quiz_id, order_index)` | Daftar pertanyaan, opsi jawaban, dan kunci/bobot hasil. |
| **`site_settings`** | `id`, `key`, `value`, `updated_at` (`timestamptz`) | `UNIQUE(key)` | Penyimpanan *System Prompt*, parameter & *fallback* AI, *blocklist* kata terlarang, FAQ, dan *toggle* akses. |

### F. Daftar Endpoint API Inti

| Method & Endpoint | Akses | Fungsi |
| :--- | :--- | :--- |
| `GET /api/content/public` | Publik / Sesuai Mode Global (*Redis Cached*) | Mengambil "Jokes Hari Ini", "Konten Favorit", daftar kategori, dan daftar kuis `public` (mematuhi *toggle* mode akses global). |
| `GET /api/content/quizzes/{slug}` | Publik / Wajib Token Aktif (Cookie/Header) | Mengambil detail kuis, tipe kuis, soal, dan pemetaan hasil (tanpa memotong kuota AI). |
| `POST /api/jokes/{id}/like` | Publik / Sesuai Mode Global (*Rate-limited*) | Mencatat *like* ke buffer Redis untuk pembaruan `likes_count` "Konten Favorit" secara aman tanpa *write spike*. |
| `POST /api/token/verify` | Publik (*Rate-limited* + Turnstile) | Mengecek validitas token (normalisasi kapital), menyetel *HttpOnly encrypted cookie*, dan mengembalikan status + sisa kuota (termasuk untuk fitur **Cek Status**). |
| `POST /api/token/logout` | Sesi Token Aktif | Menghapus *HttpOnly cookie* token dari browser pengguna (keluar atau ganti token). |
| `POST /api/ai/generate-joke` | Wajib Token (Kuota > 0, via Cookie/Header) | Memvalidasi input (maks 250–300 karakter) & *pre-filter*, reservasi kuota (*Redis Lock 35–45s* + DB transaction singkat), memanggil AI + *fallback*, *post-filter* output, refund jika gagal, dan kirim log ke Redis Queue. |
| `POST /api/webhooks/token-trigger` | Internal / Signed HMAC + Timestamp | Endpoint penerima *trigger* otomatis untuk men-generate token baru secara *idempotent* `(source_trigger, reference_id)`. |

## 5. Roadmap Implementasi

Estimasi durasi pada tabel di bawah ini bersifat indikatif (umumnya untuk tim 1–2 developer Full-Stack Laravel) dan dapat disesuaikan dengan kapasitas tim serta prioritas peluncuran.

| Fase | Fokus Utama | Estimasi Indikatif | Target Keluaran (*Definition of Done*) |
| :--- | :--- | :--- | :--- |
| **Fase 0: Fondasi & Keamanan Dasar** | Setup arsitektur, skema PostgreSQL, konfigurasi Redis/Octane/Proxy, dan penguncian admin. | 3–5 hari kerja | Repositori siap, seluruh tabel PostgreSQL (`categories`, `JSONB`, `CHECK`, *composite unique*) termigrasi, `TrustProxies` & Redis `noeviction` aktif, panel Filament + Livewire terisolasi & terlindungi 2FA. |
| **Fase 1: MVP Core Engine** | Sistem token (*reserve-then-refund*), AI Proxy (*pre/post-filter* & *fallback*), UI utama, CMS inti, dan *automated test*. | 1–2 minggu | Pengguna dapat melihat beranda, verifikasi token (*HttpOnly cookie*), cek status/logout, dan memakai 1 token untuk 3x generate jokes AI; *concurrency & mock test* lulus. |
| **Fase 2: Kuis, Kategori, Caching & Growth** | Kuis multi-tipe, kategori, *like buffer*, *caching* dinamis, *viral share*, analitik, dan scheduler *fallback*. | 1–2 minggu | Kuis `trivia` & `personality` aktif dengan kontrol akses dinamis; konten publik dilayani dari Redis dengan TTL sadar jadwal; tombol *like*, bagikan + OG, & analitik aktif. |
| **Fase 3: Scale, Webhook & Hardening** | *Trigger* otomatis, optimasi Octane/Horizon, *alerting*, *batch pruning*, backup, dan uji beban. | 1 minggu | *Webhook* HMAC + *timestamp* teruji *idempotent*, Cloudflare Access & Turnstile aktif, backup & *alerting* berjalan, serta sistem lulus uji beban dan uji keamanan. |

### Rincian Pekerjaan per Fase

#### Fase 0: Fondasi, Skema & Keamanan Awal

1. Inisialisasi proyek Laravel, koneksi **PostgreSQL** dan **Redis** (`CACHE_STORE`, `QUEUE_CONNECTION`, `SESSION_DRIVER`, kebijakan `noeviction`), konfigurasi `TrustProxies` (`CF-Connecting-IP`), serta instalasi **Filament** dan **Tailwind CSS**.
2. Pembuatan seluruh *database migration* PostgreSQL lengkap dengan tabel `categories`, tipe `JSONB`, `timestamptz`, *CHECK constraint* kuota pada `tokens`, `UNIQUE(source_trigger, reference_id)`, dan seluruh *composite index*.
3. Konfigurasi keamanan dashboard awal: rute admin dinamis via `config('app.admin_path')` (atau subdomain khusus), mengarahkan rute Livewire ke bawah prefix admin, menonaktifkan registrasi publik, mengaktifkan **2FA**, memasang header `X-Robots-Tag: noindex, nofollow`, dan respon `404` untuk rute jebakan/akses origin langsung.
4. Menyiapkan kontrak antarmuka `AiProviderInterface` agar integrasi model AI utama dan *fallback* terpisah dari logika bisnis serta *stateless* untuk Laravel Octane.

#### Fase 1: MVP Core Engine & Manajemen Token

1. Membangun `TokenService` (generator *CSPRNG* 10–12 karakter tanpa `0/O/1/I`, validasi status & `expires_at`, pola *reserve-then-refund* dengan *Redis Atomic Lock* 35–45 detik + transaksi singkat `lockForUpdate()`, serta pemulihan status `active` saat *top-up*).
2. Membangun endpoint `POST /api/token/verify` (dengan *HttpOnly encrypted cookie*) dan `POST /api/token/logout`, serta endpoint `POST /api/ai/generate-joke` (mode *stateless*, batas input 250–300 karakter, *pre-filter* normalisasi + regex, *post-filter* output, `max_tokens` 250–400, *timeout* 10–15 detik/provider, mekanisme *fallback*, dan refund otomatis saat gagal).
3. Menerapkan *Rate Limiting* berbasis Redis pada endpoint verifikasi token & AI, serta *Job Queue* Redis untuk pencatatan `token_logs` (termasuk `is_fallback` dan `error_code`) secara asinkron.
4. Membangun antarmuka pengguna utama (Beranda, Jokes Hari Ini, Kategori, Modal Input Token, menu **Cek Status** + keluar/ganti token, tombol Aktivasi Paket, dan kotak Tanya AI beserta indikator sisa kuota).
5. Membangun modul Filament tahap 1: KPI Cards, Manajemen Token (*Generate Manual*, *Revoke*, *Top-up*), Log Aktivitas, CRUD Kategori & Jokes Statis, dan halaman *Site & AI Config*.
6. Menulis *automated feature & concurrency tests* (dengan *mock* `AiProviderInterface`) untuk memverifikasi integritas kuota, mekanisme refund, dan filter konten.

#### Fase 2: Kuis Multi-Tipe, Optimasi Cache & Pertumbuhan Organik

1. Membangun modul CMS Kuis di Filament (`trivia` dan `personality`) beserta `slug` unik dan *toggle* `access_level` (`public` vs. `token_active`).
2. Membangun antarmuka permainan kuis di frontend (kalkulasi instan non-hadiah di browser, layar hasil akhir, tombol CTA ke "Tanya AI", dan tombol **Bagikan Hasil**), serta fitur *Like* pada jokes statis via `POST /api/jokes/{id}/like` dengan *Redis buffer* dan *rate limit*.
3. Mengaktifkan *Application Caching* Redis untuk seluruh konten publik (mematuhi *toggle* mode akses global), dipadukan dengan *Model Observer* serta perhitungan TTL dinamis mengikuti waktu `published_at` terdekat.
4. Mengimplementasikan *Viral Share Loop* (teks berbagi + *meta tag* **Open Graph** dinamis untuk jokes statis, kuis, dan parameter hasil *personality*), *Task Scheduler* harian (*fallback* Jokes Hari Ini + pembaruan status token kedaluwarsa), serta pelacakan *funnel* konversi ringan.

#### Fase 3: Integrasi Otomasi Trigger, Hardening & Load Testing

1. Membangun endpoint `POST /api/webhooks/token-trigger` dengan verifikasi *HMAC signature* + *timestamp* anti-replay dan pengecekan `UNIQUE(source_trigger, reference_id)` untuk mode respons sinkron maupun pengiriman asinkron via `queues:webhooks`.
2. Mengaktifkan **Laravel Octane** (memastikan kepatuhan *stateless* & `config()`), **Laravel Horizon** dengan *real-time alerting*, *Laravel Mass Prunable* berbasis *batch* + *IP masking* pada `token_logs`, serta penjadwalan backup otomatis PostgreSQL harian.
3. Menghubungkan domain ke **Cloudflare** (*Edge Caching* khusus aset statis, **Cloudflare Access** pada panel/subdomain admin, serta **Turnstile** pada modal token saat gagal verifikasi berulang).
4. Melakukan pengujian beban (*load testing* dengan k6/Locust) untuk mensimulasikan lonjakan trafik sekaligus uji penetrasi (simulasi klik ganda bersamaan pada kuota 3x, *bypass* mode `Full Token-Gated`, *replay webhook*, dan uji *prompt injection*).
