# Panduan Deployment, Hardening & Operasional Produksi

Dokumen ini merangkum konfigurasi produksi untuk menjalankan **AI Ketawa** dengan **Laravel Octane (FrankenPHP)**, **PostgreSQL**, **Redis + Horizon**, dan **Cloudflare**.

## 1. Runtime & Process Supervisor
* **Web Server (Octane FrankenPHP):**
  ```sh
  php artisan config:cache
  php artisan route:cache
  php artisan view:cache
  php artisan octane:frankenphp --host=127.0.0.1 --port=8000 --workers=auto
  ```
* **Queue Worker (Horizon):**
  Jalankan `php artisan horizon` di bawah Supervisor / systemd untuk memproses queue `default`, `token_logs`, dan `webhooks`.
* **Task Scheduler:**
  Tambahkan 1 baris cron per menit:
  ```cron
  * * * * * cd /path/to/service_aiketawa && php artisan schedule:run >> /dev/null 2>&1
  ```

## 2. Redis Memory Policy
* Pastikan Redis menggunakan `maxmemory-policy noeviction` (atau pisahkan Redis cache dan Redis queue/lock) agar antrean Horizon dan *atomic lock* token tidak terhapus saat memori penuh.

## 3. Cloudflare Proxy, Cache Rules & Zero Trust
1. **Trusted Proxies:** Isi `TRUSTED_PROXIES` pada `.env` produksi dengan daftar CIDR IP resmi Cloudflare (jangan biarkan `*` bila origin server tidak di-firewall ketat ke IP Cloudflare).
2. **Cache Rules (Edge Caching):**
   * Cache penuh hanya untuk aset statis (`/build/*`, `/storage/*`, gambar/font).
   * Halaman HTML dinamis dan endpoint `/api/*` sudah mengirim `Cache-Control: private, no-store` melalui `PreventEdgeHtmlCaching` agar sesi token pengguna tidak pernah bocor di *edge cache*.
3. **Cloudflare Access (Zero Trust):**
   * Lindungi `/${ADMIN_PATH}/*` (termasuk `/${ADMIN_PATH}/livewire/*` dan `/${ADMIN_PATH}/horizon/*`) — atau gunakan `ADMIN_DOMAIN` subdomain terpisah — dengan kebijakan OTP email tim internal.
   * Set `CLOUDFLARE_ACCESS_ENABLED=true` di `.env` produksi agar akses langsung ke origin tanpa header `Cf-Access-Jwt-Assertion` langsung menerima `404`.
4. **Cloudflare Turnstile:**
   * Set `TURNSTILE_ENABLED=true`, `TURNSTILE_SITE_KEY`, dan `TURNSTILE_SECRET_KEY` untuk mengaktifkan tantangan bot otomatis setelah >3x gagal verifikasi token.

## 4. Backup Database PostgreSQL
* Jadwalkan `scripts/backup_postgres.sh` setiap hari lewat cron (dan sinkronkan hasil `.dump` terenkripsi ke *object storage* eksternal seperti S3/R2).
