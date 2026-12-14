import Alpine from 'alpinejs';

window.Alpine = Alpine;

// Fallback for browsers without native <dialog closedby="any"> support (e.g. Safari)
function attachDialogLightDismissFallback() {
    if ('closedBy' in HTMLDialogElement.prototype) {
        return;
    }

    const isOutside = (event, dialog) => {
        const rect = dialog.getBoundingClientRect();

        return (
            event.clientX < rect.left ||
            event.clientX > rect.right ||
            event.clientY < rect.top ||
            event.clientY > rect.bottom
        );
    };

    for (const dialog of document.querySelectorAll('dialog[closedby="any"]')) {
        let pressedOutside = false;
        dialog.addEventListener('pointerdown', (event) => {
            pressedOutside = isOutside(event, dialog);
        });
        dialog.addEventListener('pointerup', (event) => {
            if (pressedOutside && isOutside(event, dialog)) {
                dialog.close();
            }
            pressedOutside = false;
        });
    }
}

document.addEventListener('alpine:init', () => {
    Alpine.data('aiKetawaApp', (initial = {}) => ({
        token: initial.token ?? null,
        promptMaxLength: initial.promptMaxLength ?? 300,
        packageActivationUrl: initial.packageActivationUrl ?? '/faq',
        selectedMood: 'Lucu',
        moods: ['Lucu', 'Santai', 'Romantis', 'Garing', 'Satir'],
        prompt: '',
        tokenInput: '',
        turnstileRequired: false,
        generating: false,
        verifying: false,
        loggingOut: false,
        jokeResult: null,
        aiError: null,
        tokenError: null,
        statusMessage: null,

        init() {
            attachDialogLightDismissFallback();
        },

        openTokenModal() {
            this.tokenError = null;
            this.$refs.tokenDialog?.showModal();
        },

        closeTokenModal() {
            this.$refs.tokenDialog?.close();
        },

        openStatusModal() {
            this.statusMessage = null;
            this.refreshTokenStatus();
            this.$refs.statusDialog?.showModal();
        },

        closeStatusModal() {
            this.$refs.statusDialog?.close();
        },

        async refreshTokenStatus() {
            try {
                const res = await fetch('/api/token/status', {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });
                const data = await res.json();
                this.token = data.authenticated ? data.token : null;
            } catch {
                // Keep existing state on transient network errors
            }
        },

        async submitToken(redirectTo = null) {
            this.tokenError = null;
            const code = this.tokenInput.trim();
            if (!code) {
                this.tokenError = 'Masukkan kode token terlebih dahulu.';
                return;
            }

            this.verifying = true;
            try {
                const res = await fetch('/api/token/verify', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        token_code: code,
                    }),
                });
                const data = await res.json();

                if (!res.ok || !data.valid) {
                    this.tokenError = data.message ?? 'Kode token tidak valid.';
                    this.turnstileRequired = Boolean(data.turnstile_required);
                    return;
                }

                this.token = data.token;
                this.tokenInput = '';
                this.turnstileRequired = false;

                if (redirectTo) {
                    window.location.href = redirectTo;
                    return;
                }

                this.closeTokenModal();
            } catch {
                this.tokenError = 'Gagal terhubung ke server. Coba lagi sebentar.';
            } finally {
                this.verifying = false;
            }
        },

        async logoutToken(redirectTo = null) {
            this.loggingOut = true;
            try {
                await fetch('/api/token/logout', {
                    method: 'POST',
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });
                this.token = null;
                this.statusMessage = 'Token telah dilepas dari sesi browser ini.';

                if (redirectTo) {
                    window.location.href = redirectTo;
                    return;
                }

                this.closeStatusModal();
            } finally {
                this.loggingOut = false;
            }
        },

        async submitAiJoke() {
            this.aiError = null;

            if (!this.token) {
                this.openTokenModal();
                return;
            }

            const trimmedPrompt = this.prompt.trim();
            if (trimmedPrompt.length < 2) {
                this.aiError = 'Tuliskan topik jokes minimal 2 karakter.';
                return;
            }

            this.generating = true;
            try {
                const res = await fetch('/api/ai/generate-joke', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        prompt: trimmedPrompt,
                        category: this.selectedMood,
                    }),
                });
                const data = await res.json();

                if (res.status === 401 || data.code === 'token_required') {
                    this.token = null;
                    this.openTokenModal();
                    return;
                }

                if (!res.ok) {
                    this.aiError = data.message ?? 'Gagal membuat jokes. Tenang, kuota tidak terpotong.';
                    if (['exhausted', 'expired', 'revoked'].includes(data.code)) {
                        await this.refreshTokenStatus();
                    }
                    return;
                }

                this.jokeResult = data.joke;
                if (data.quota && this.token) {
                    this.token = {
                        ...this.token,
                        used_count: data.quota.used_count,
                        max_uses: data.quota.max_uses,
                        remaining_uses: data.quota.remaining_uses,
                        status: data.quota.remaining_uses === 0 ? 'exhausted' : 'active',
                    };
                }
            } catch {
                this.aiError = 'Koneksi terputus. Tenang, jika request gagal kuota Anda aman.';
            } finally {
                this.generating = false;
            }
        },

        whatsappShareUrl(text) {
            const payload = `${text}\n\nBikin jokes kamu juga di AI Ketawa: ${window.location.origin}`;
            return `https://wa.me/?text=${encodeURIComponent(payload)}`;
        },
    }));
});

Alpine.start();
