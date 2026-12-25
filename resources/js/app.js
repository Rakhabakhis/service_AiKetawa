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
        aiHistory: Array.isArray(initial.aiHistory) ? initial.aiHistory : [],
        leaderboardSummary: initial.leaderboardSummary ?? null,
        entryPopup: initial.entryPopup ?? { mode: 'off', delay_seconds: 0, frequency: 'once_per_session', strict: false },
        publicJokeQuota: initial.publicJokeQuota ?? null,
        publicCategoryQuota: initial.publicCategoryQuota ?? null,
        historyOpen: false,
        premiumReason: null,
        nicknameInput: initial.leaderboardSummary?.display_name ?? '',
        savingNickname: false,
        nicknameMessage: null,
        nicknameError: false,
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
            this.maybeScheduleEntryPopup();
        },

        maybeScheduleEntryPopup() {
            if (this.token || !this.entryPopup || this.entryPopup.mode === 'off') {
                return;
            }
            if (window.location.pathname === '/token-gate') {
                return;
            }

            const freq = this.entryPopup.frequency ?? 'once_per_session';
            const today = new Date().toISOString().slice(0, 10);

            try {
                if (!this.entryPopup.strict) {
                    if (freq === 'once_per_session' && sessionStorage.getItem('ak_entry_popup_seen') === '1') {
                        return;
                    }
                    if (freq === 'once_per_day' && localStorage.getItem('ak_entry_popup_seen_date') === today) {
                        return;
                    }
                }
            } catch {
                // Ignore storage errors in private browsers
            }

            const delayMs = Math.max(0, Number(this.entryPopup.delay_seconds ?? 0)) * 1000;
            setTimeout(() => {
                if (this.token) return;

                try {
                    if (freq === 'once_per_session') {
                        sessionStorage.setItem('ak_entry_popup_seen', '1');
                    } else if (freq === 'once_per_day') {
                        localStorage.setItem('ak_entry_popup_seen_date', today);
                    }
                } catch {}

                if (this.entryPopup.mode === 'token_prompt') {
                    this.openTokenModal();
                } else if (this.entryPopup.mode === 'premium_popup') {
                    this.openPremiumModal();
                }
            }, delayMs);
        },

        openPremiumModal(reason = null) {
            this.premiumReason = reason;
            window.trackAiKetawaEvent('premium_popup_opened', { reason: reason ?? 'default' });
            this.$refs.premiumDialog?.showModal();
        },

        closePremiumModal() {
            if (this.entryPopup?.strict && !this.token) {
                return;
            }
            this.$refs.premiumDialog?.close();
        },

        openTokenModal() {
            this.tokenError = null;
            window.trackAiKetawaEvent('token_modal_opened');
            this.$refs.tokenDialog?.showModal();
        },

        closeTokenModal() {
            if (this.entryPopup?.strict && !this.token) {
                return;
            }
            this.$refs.tokenDialog?.close();
        },

        openStatusModal() {
            this.statusMessage = null;
            this.nicknameMessage = null;
            this.nicknameError = false;
            this.nicknameInput = this.leaderboardSummary?.display_name ?? '';
            this.refreshTokenStatus();
            this.$refs.statusDialog?.showModal();
        },

        closeStatusModal() {
            this.$refs.statusDialog?.close();
        },

        async saveNickname() {
            this.nicknameMessage = null;
            this.nicknameError = false;
            const trimmed = (this.nicknameInput ?? '').trim();
            if (trimmed.length < 3 || trimmed.length > 20) {
                this.nicknameError = true;
                this.nicknameMessage = 'Nickname harus 3–20 karakter.';
                return;
            }

            this.savingNickname = true;
            try {
                const res = await fetch('/api/leaderboard/nickname', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ display_name: trimmed }),
                });
                const data = await res.json();
                if (!res.ok) {
                    this.nicknameError = true;
                    this.nicknameMessage = data.message ?? 'Gagal menyimpan nickname.';
                    return;
                }
                if (data.leaderboard_summary) {
                    this.leaderboardSummary = data.leaderboard_summary;
                    this.nicknameInput = data.leaderboard_summary.display_name ?? trimmed;
                }
                this.nicknameMessage = data.message ?? 'Nickname berhasil diperbarui.';
                window.dispatchEvent(new CustomEvent('aiketawa:leaderboard-updated'));
            } catch {
                this.nicknameError = true;
                this.nicknameMessage = 'Gagal terhubung ke server.';
            } finally {
                this.savingNickname = false;
            }
        },

        async unlockPublicJoke(item) {
            if (!item || item._unlocking) return;
            item._unlocking = true;
            try {
                const res = await fetch(`/api/public/jokes/${item.id}/unlock`, {
                    method: 'POST',
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });
                const data = await res.json();
                if (data.quota !== undefined && data.quota !== null) {
                    this.publicJokeQuota = data.quota;
                }
                if (!res.ok) {
                    const reason = data.code === 'token_required' ? 'token_only' : 'joke_limit';
                    this.openPremiumModal(reason);
                    return;
                }
                if (data.joke) {
                    item.content = data.joke.content;
                    item.detail_url = data.joke.detail_url;
                    item.share_url = data.joke.share_url;
                    item.locked = false;
                }
            } catch {
                this.openPremiumModal('joke_limit');
            } finally {
                item._unlocking = false;
            }
        },

        async refreshTokenStatus() {
            try {
                const res = await fetch('/api/token/status', {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });
                const data = await res.json();
                this.token = data.authenticated ? data.token : null;
                this.aiHistory = data.authenticated && Array.isArray(data.ai_history) ? data.ai_history : [];
                this.leaderboardSummary = data.authenticated ? (data.leaderboard_summary ?? null) : null;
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
                this.aiHistory = Array.isArray(data.ai_history) ? data.ai_history : [];
                this.leaderboardSummary = data.leaderboard_summary ?? null;
                this.nicknameInput = data.leaderboard_summary?.display_name ?? '';
                this.publicJokeQuota = null;
                this.tokenInput = '';
                this.turnstileRequired = false;
                window.trackAiKetawaEvent('token_verified');
                window.dispatchEvent(new CustomEvent('aiketawa:leaderboard-updated'));

                if (redirectTo) {
                    window.location.href = redirectTo;
                    return;
                }

                this.closeTokenModal();
                window.location.reload();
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
                this.aiHistory = [];
                this.leaderboardSummary = null;
                this.historyOpen = false;
                this.statusMessage = 'Token telah dilepas dari sesi browser ini.';

                if (redirectTo) {
                    window.location.href = redirectTo;
                    return;
                }

                this.closeStatusModal();
                window.location.reload();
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
                if (Array.isArray(data.ai_history)) {
                    this.aiHistory = data.ai_history;
                } else if (data.history_item) {
                    this.aiHistory = [data.history_item, ...this.aiHistory].slice(0, 15);
                }
                if (data.leaderboard_summary !== undefined) {
                    this.leaderboardSummary = data.leaderboard_summary;
                }
                window.trackAiKetawaEvent('ai_joke_generated', { mood: this.selectedMood });
                window.dispatchEvent(new CustomEvent('aiketawa:leaderboard-updated'));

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

        openHistoryItem(item) {
            if (!item || !item.joke) {
                return;
            }
            this.jokeResult = item.joke;
            if (item.category) {
                this.selectedMood = item.category;
            }
            this.historyOpen = false;
            this.closeStatusModal();
            const hero = document.getElementById('tanya-ai-hero');
            if (hero) {
                hero.scrollIntoView({ behavior: 'smooth', block: 'start' });
            } else {
                window.location.href = '/#tanya-ai-hero';
            }
        },

        whatsappShareUrl(text) {
            const payload = `${text}\n\nBikin jokes kamu juga di AI Ketawa: ${window.location.origin}`;
            return `https://wa.me/?text=${encodeURIComponent(payload)}`;
        },

        formatExpiry(iso) {
            if (!iso) {
                return 'Tanpa batas';
            }
            const date = new Date(iso);
            if (Number.isNaN(date.getTime())) {
                return 'Tanpa batas';
            }
            return date.toLocaleString('id-ID', {
                day: '2-digit',
                month: 'short',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
            });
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
        answersById: {},
        submitting: false,
        finished: false,
        finalResult: null,
        scoreText: null,
        pointsNotice: null,
        review: [],

        get currentQuestion() {
            return this.quiz.questions[this.currentIndex] ?? null;
        },

        get progressPercent() {
            const total = this.quiz.questions.length;
            if (!total) return 0;
            return Math.round(((this.currentIndex + 1) / total) * 100);
        },

        selectOption(optionIndex) {
            if (this.submitting || !this.currentQuestion) {
                return;
            }

            this.answersById[this.currentQuestion.id] = optionIndex;

            if (this.currentIndex < this.quiz.questions.length - 1) {
                this.currentIndex += 1;
                return;
            }

            this.finishQuiz();
        },

        async finishQuiz() {
            this.submitting = true;
            this.pointsNotice = null;
            this.review = [];

            try {
                const res = await fetch(`/api/quizzes/${encodeURIComponent(this.quiz.slug)}/submit`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        answers: this.answersById,
                    }),
                });

                const data = await res.json();
                if (res.ok && data.ok) {
                    this.scoreText = data.score_text ?? null;
                    this.finalResult = data.final_result ?? {
                        title: 'Challenge Selesai!',
                        description: 'Terima kasih sudah bermain kuis di AI Ketawa!',
                        punchline: '',
                    };
                    this.review = Array.isArray(data.review) ? data.review : [];

                    if (data.already_completed) {
                        this.pointsNotice = `Mode latihan: paket ini sudah selesai sebelumnya (+${data.previous_points ?? 0} poin tercatat).`;
                    } else if (data.awarded && data.points_awarded > 0) {
                        const rankText = data.leaderboard_summary?.rank
                            ? ` (Peringkat #${data.leaderboard_summary.rank})`
                            : '';
                        this.pointsNotice = `+${data.points_awarded} poin Leaderboard tercatat${rankText}!`;
                    } else if (!this.quiz.is_personality) {
                        this.pointsNotice = 'Belum ada poin baru diraih di paket ini.';
                    }

                    window.trackAiKetawaEvent('quiz_completed', {
                        quiz_slug: this.quiz.slug,
                        quiz_type: this.quiz.quiz_type,
                    });
                    window.dispatchEvent(new CustomEvent('aiketawa:leaderboard-updated'));
                    this.finished = true;
                    return;
                }

                this.finalResult = {
                    title: 'Gagal Memproses Jawaban',
                    description: data.message ?? 'Silakan coba kirim ulang jawabanmu.',
                    punchline: '',
                };
                this.finished = true;
            } catch {
                this.finalResult = {
                    title: 'Koneksi Terputus',
                    description: 'Gagal mengirim jawaban ke server. Silakan coba mainkan ulang.',
                    punchline: '',
                };
                this.finished = true;
            } finally {
                this.submitting = false;
            }
        },

        restart() {
            this.currentIndex = 0;
            this.answersById = {};
            this.submitting = false;
            this.finished = false;
            this.finalResult = null;
            this.scoreText = null;
            this.pointsNotice = null;
            this.review = [];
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
