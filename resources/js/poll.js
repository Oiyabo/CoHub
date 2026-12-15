export function createPollForm(initial = {}) {
    const seedOptions = Array.isArray(initial.options) && initial.options.length >= 2
        ? initial.options
        : ['', ''];

    let nextUid = 1;

    return {
        enabled: Boolean(initial.enabled ?? false),
        removePoll: Boolean(initial.removePoll ?? false),
        question: String(initial.question ?? ''),
        allowMultiple: Boolean(initial.allowMultiple ?? false),
        duration: String(initial.duration ?? 'none'),
        lockedOptions: Boolean(initial.lockedOptions ?? false),
        options: seedOptions.map((text) => ({
            uid: nextUid++,
            text: String(text ?? ''),
        })),

        init() {
            window.addEventListener('open-create-post', (event) => {
                if (event.detail && typeof event.detail.withPoll === 'boolean') {
                    this.enabled = event.detail.withPoll;
                    this.removePoll = false;
                    window.dispatchEvent(new CustomEvent('poll-form-toggled', {
                        detail: { active: this.enabled && !this.removePoll },
                    }));
                }
            });

            window.addEventListener('toggle-create-poll', () => {
                this.toggleEnabled();
            });
        },

        toggleEnabled() {
            this.enabled = !this.enabled;
            if (this.enabled) {
                this.removePoll = false;
                if (this.options.length < 2) {
                    while (this.options.length < 2) {
                        this.options.push({ uid: nextUid++, text: '' });
                    }
                }
            }
            window.dispatchEvent(new CustomEvent('poll-form-toggled', {
                detail: { active: this.enabled && !this.removePoll },
            }));
        },

        closePoll() {
            this.enabled = false;
            window.dispatchEvent(new CustomEvent('poll-form-toggled', {
                detail: { active: false },
            }));
        },

        addOption() {
            if (this.lockedOptions || this.options.length >= 8) {
                return;
            }
            this.options.push({ uid: nextUid++, text: '' });
        },

        removeOption(index) {
            if (this.lockedOptions || this.options.length <= 2) {
                return;
            }
            this.options.splice(index, 1);
        },
    };
}

export function createPollCard(initialPoll, isAuthenticated = false) {
    return {
        poll: initialPoll,
        isAuthenticated: Boolean(isAuthenticated),
        submitting: false,
        loadingVoters: false,
        togglingClose: false,
        votersModalOpen: false,
        votersOptions: [],
        errorMsg: '',
        errorTimeout: null,

        showError(message) {
            this.errorMsg = message || 'Gagal memproses polling.';
            if (this.errorTimeout) {
                clearTimeout(this.errorTimeout);
            }
            this.errorTimeout = setTimeout(() => {
                this.errorMsg = '';
            }, 3500);
        },

        async vote(optionId) {
            if (!this.isAuthenticated) {
                window.dispatchEvent(new CustomEvent('open-login'));
                return;
            }

            if (this.submitting || this.poll.is_closed) {
                return;
            }

            this.submitting = true;
            this.errorMsg = '';

            try {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
                const res = await fetch(`/polls/${this.poll.id}/vote`, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ option_id: optionId }),
                });

                if (res.status === 401) {
                    window.dispatchEvent(new CustomEvent('open-login'));
                    return;
                }

                const data = await res.json();
                if (res.ok && data.success && data.poll) {
                    this.poll = data.poll;
                } else {
                    this.showError(data.message || 'Tidak dapat memberikan suara.');
                }
            } catch (err) {
                this.showError('Terjadi kesalahan jaringan saat memilih opsi.');
            } finally {
                this.submitting = false;
            }
        },

        async openVoters() {
            if (this.loadingVoters) {
                return;
            }

            this.votersModalOpen = true;
            this.loadingVoters = true;
            this.votersOptions = [];

            try {
                const res = await fetch(`/polls/${this.poll.id}/voters`, {
                    headers: {
                        Accept: 'application/json',
                    },
                    credentials: 'same-origin',
                });

                const data = await res.json();
                if (res.ok && data.success && data.poll) {
                    this.poll = data.poll;
                    this.votersOptions = data.poll.options || [];
                } else {
                    this.votersModalOpen = false;
                    this.showError(data.message || 'Gagal memuat daftar pemilih.');
                }
            } catch (err) {
                this.votersModalOpen = false;
                this.showError('Terjadi kesalahan jaringan saat memuat pemilih.');
            } finally {
                this.loadingVoters = false;
            }
        },

        async toggleClose() {
            if (!this.isAuthenticated || !this.poll.can_manage || this.togglingClose) {
                return;
            }

            this.togglingClose = true;

            try {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
                const res = await fetch(`/polls/${this.poll.id}/toggle-close`, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        Accept: 'application/json',
                    },
                    credentials: 'same-origin',
                });

                const data = await res.json();
                if (res.ok && data.success && data.poll) {
                    this.poll = data.poll;
                } else {
                    this.showError(data.message || 'Gagal mengubah status polling.');
                }
            } catch (err) {
                this.showError('Terjadi kesalahan jaringan.');
            } finally {
                this.togglingClose = false;
            }
        },

        summaryText() {
            const voters = Number(this.poll.unique_voters || 0);
            const votes = Number(this.poll.total_votes || 0);

            if (votes === 0) {
                return 'Belum ada suara';
            }

            if (this.poll.allow_multiple) {
                return `${voters} pemilih · ${votes} suara`;
            }

            return `${votes} suara`;
        },

        optionBarClass(index) {
            const palette = [
                'bg-blue-500',
                'bg-emerald-500',
                'bg-violet-500',
                'bg-amber-500',
                'bg-rose-500',
                'bg-cyan-500',
            ];
            return palette[index % palette.length];
        },
    };
}
