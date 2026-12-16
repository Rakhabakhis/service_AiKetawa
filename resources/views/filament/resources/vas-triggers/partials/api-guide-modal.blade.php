<div class="space-y-4 text-xs text-slate-700">
    <div class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-3.5 space-y-1.5">
        <div class="font-bold text-emerald-950">1. Endpoint Tes Koneksi Inbound (Dari Dashboard VAS &rarr; AI Ketawa)</div>
        <p><strong>URL Ping:</strong> <code class="rounded bg-white px-1.5 py-0.5 font-mono text-[#00236f] border border-emerald-200">POST {{ $pingUrl ?? url('/api/vas/ping') }}</code></p>
        <p class="text-[11px] text-emerald-900">
            Menguji kecocokan secret HMAC-SHA256, sinkronisasi timestamp, IP allowlist, PostgreSQL, &amp; Redis tanpa menerbitkan token asli. Opsional kirim <code class="font-mono">{"trigger_code": "RENEW_2D"}</code> untuk cek status rule. Anda juga bisa kirim <code class="font-mono">"dry_run": true</code> ke <code class="font-mono">/api/vas/trigger</code>.
        </p>
    </div>

    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 space-y-1.5">
        <div class="font-bold text-slate-900">2. Endpoint Trigger &amp; Signature HMAC-SHA256</div>
        <p><strong>URL Trigger:</strong> <code class="rounded bg-white px-1.5 py-0.5 font-mono text-[#00236f] border border-slate-200">POST {{ $endpointUrl }}</code></p>
        <p>
            <strong>Status Secret:</strong>
            @if ($hasSecret)
                <span class="font-bold text-emerald-700">Terpasang (CMS / .env WEBHOOK_SECRET)</span>
            @else
                <span class="font-bold text-rose-700">Belum diset — atur di Pengaturan Sistem &amp; AI atau .env WEBHOOK_SECRET</span>
            @endif
            &nbsp;|&nbsp;
            <strong>Callback URL Outbound:</strong>
            <span class="font-mono text-[11px]">{{ $callbackUrl ?: 'Belum diset (opsional di Pengaturan Sistem & AI)' }}</span>
        </p>
        <pre class="overflow-x-auto rounded-lg bg-slate-900 p-3 font-mono text-[11px] text-slate-100">$timestamp = time();
$rawBody   = json_encode($payload);
$signature = 'sha256=' . hash_hmac('sha256', "{$timestamp}.{$rawBody}", $secret);
// Header: X-Webhook-Timestamp: $timestamp | X-Webhook-Signature: $signature</pre>
    </div>

    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 space-y-1.5">
        <div class="font-bold text-slate-900">3. Contoh Payload REG / RENEWAL 2 Hari (Token SHDC)</div>
        <pre class="overflow-x-auto rounded-lg bg-slate-900 p-3 font-mono text-[11px] text-slate-100">{
  "trigger_code": "RENEW_2D",
  "reference_id": "TRX-20261215-009182",
  "subscriber_id": "SHDC-TNedTGM4LyHJx6t",
  "delivery_mode": "sync",
  "dry_run": false,
  "metadata": {
    "telco": "id_tsel",
    "shortcode": "98788"
  }
}</pre>
        <p class="text-[11px] text-slate-600">
            Field <code class="font-mono">subscriber_id</code> (atau <code class="font-mono">shdc_token</code> / <code class="font-mono">msisdn</code>) otomatis di-hash deterministik sehingga seluruh token lintas siklus renewal tetap terhubung ke pelanggan yang sama.
        </p>
    </div>

    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 space-y-1.5">
        <div class="font-bold text-slate-900">4. Contoh Payload UNREG &amp; Outbound Callback Header</div>
        <pre class="overflow-x-auto rounded-lg bg-slate-900 p-3 font-mono text-[11px] text-slate-100">{
  "trigger_code": "UNREG_2D",
  "event_type": "unreg",
  "reference_id": "UNREG-20261215-00999",
  "subscriber_id": "SHDC-TNedTGM4LyHJx6t"
}</pre>
        <p class="text-[11px] text-slate-600">
            Saat AI Ketawa mengirim ping/callback balik ke <code class="font-mono">vas_callback_url</code>, request membawa header <code class="font-mono">X-AiKetawa-Event</code>, <code class="font-mono">X-Webhook-Timestamp</code>, dan <code class="font-mono">X-Webhook-Signature</code> dengan format HMAC yang sama.
        </p>
    </div>
</div>
