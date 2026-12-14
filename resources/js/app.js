import Alpine from 'alpinejs';

window.Alpine = Alpine;

window.trackAiKetawaEvent = function trackAiKetawaEvent(eventName, props = {}) {
    try {
        if (typeof window.plausible === 'function') {
            window.plausible(eventName, { props });
        }
        if (window.umami && typeof window.umami.track === 'function') {
            window.umami.track(eventName, props);
        }
        if (typeof window.gtag === 'function') {
            window.gtag('event', eventName, props);
        }
    } catch {
        // Never break UX if third-party analytics is blocked
    }
};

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
            if (window.location.pathname === '/') {
                window.trackAiKetawaEvent('home_visit');
            }
        },

        openTokenModal() {
            this.tokenError = null;
            window.trackAiKetawaEvent('token_modal_opened');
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
                window.trackAiKetawaEvent('token_verified');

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
            window.trackAiKetawaEvent('ai_joke_clicked', { mood: this.selectedMood });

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
                window.trackAiKetawaEvent('ai_joke_generated', { mood: this.selectedMood });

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

    Alpine.data('jokeLikeButton', (jokeId, initialCount = 0) => ({
        count: initialCount,
        liked: false,
        loading: false,

        async toggleLike() {
            if (this.loading || this.liked) {
                return;
            }

            this.loading = true;
            try {
                const res = await fetch(`/api/jokes/${jokeId}/like`, {
                    method: 'POST',
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });
                if (!res.ok) {
                    return;
                }
                const data = await res.json();
                this.count = data.likes_count ?? this.count;
                this.liked = true;
            } finally {
                this.loading = false;
            }
        },
    }));

    Alpine.data('quizPlayer', (quiz) => ({
        quiz,
        currentIndex: 0,
        answers: [],
        finished: false,
        finalResult: null,
        scoreText: null,

        get currentQuestion() {
            return this.quiz.questions[this.currentIndex] ?? null;
        },

        get progressPercent() {
            const total = this.quiz.questions.length;
            if (!total) return 0;
            return Math.round(((this.currentIndex + 1) / total) * 100);
        },

        selectOption(option) {
            this.answers[this.currentIndex] = option;

            if (this.currentIndex < this.quiz.questions.length - 1) {
                this.currentIndex += 1;
                return;
            }

            this.finishQuiz();
        },

        finishQuiz() {
            this.finished = true;
            const results = Array.isArray(this.quiz.results_json) ? this.quiz.results_json : [];

            if (this.quiz.is_personality) {
                const tally = {};
                for (const opt of this.answers) {
                    const key = opt?.result_key;
                    if (!key) continue;
                    const weight = Number(opt?.weight ?? 1);
                    tally[key] = (tally[key] ?? 0) + (Number.isNaN(weight) ? 1 : weight);
                }

                let topKey = null;
                let topScore = -Infinity;
                for (const [key, score] of Object.entries(tally)) {
                    if (score > topScore) {
                        topScore = score;
                        topKey = key;
                    }
                }

                this.finalResult = results.find((item) => item.key === topKey) ?? results[0] ?? {
                    key: topKey ?? 'unik',
                    title: 'Selera Humormu Unik!',
                    description: 'Kombinasi jawabanmu bikin AI kami ikutan mikir.',
                    punchline: 'Coba lempar topikmu sendiri ke Tanya AI!',
                };
            } else {
                const total = this.quiz.questions.length;
                const score = this.answers.filter((opt) => Boolean(opt?.is_correct)).length;
                this.scoreText = `${score}/${total}`;

                this.finalResult = results.find((item) => {
                    const min = Number(item.min_score ?? 0);
                    const max = Number(item.max_score ?? total);
                    return score >= min && score <= max;
                }) ?? {
                    title: `Skor Kamu ${score}/${total}`,
                    description: 'Terima kasih sudah bermain kuis di AI Ketawa!',
                    punchline: 'Masih kurang receh? Lanjut ke Tanya AI yuk.',
                };
            }

            window.trackAiKetawaEvent('quiz_completed', {
                quiz_slug: this.quiz.slug,
                quiz_type: this.quiz.quiz_type,
            });
        },

        restart() {
            this.currentIndex = 0;
            this.answers = [];
            this.finished = false;
            this.finalResult = null;
            this.scoreText = null;
        },

        shareUrl() {
            const base = `${window.location.origin}/kuis/${this.quiz.slug}`;
            if (this.quiz.is_personality && this.finalResult?.key) {
                return `${base}?hasil=${encodeURIComponent(this.finalResult.key)}`;
            }
            return base;
        },

        whatsappShareUrl() {
            const title = this.finalResult?.title ?? this.quiz.title;
            const extra = this.scoreText ? ` (Skor: ${this.scoreText})` : '';
            const text = `Aku baru main "${this.quiz.title}" dan hasilnya: ${title}${extra}!\n\nCoba juga di AI Ketawa: ${this.shareUrl()}`;
            return `https://wa.me/?text=${encodeURIComponent(text)}`;
        },
    }));
});

Alpine.start();
