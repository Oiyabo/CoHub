export function createCommunityNameChecker({
    initialName = '',
    currentName = '',
    checkUrl = '',
    currentId = null,
} = {}) {
    const normalizedCurrent = String(currentName || '').trim().toLowerCase();

    return {
        name: String(initialName || ''),
        checking: false,
        isAvailable: normalizedCurrent !== '' && String(initialName || '').trim().toLowerCase() === normalizedCurrent,
        isFormatValid: normalizedCurrent !== '' && String(initialName || '').trim().toLowerCase() === normalizedCurrent,
        statusCode: normalizedCurrent !== '' && String(initialName || '').trim().toLowerCase() === normalizedCurrent ? 'unchanged' : 'idle',
        statusText: normalizedCurrent !== '' && String(initialName || '').trim().toLowerCase() === normalizedCurrent ? 'Nama saat ini' : '',
        suggestion: null,
        _debounceTimer: null,
        _abortController: null,

        initNameChecker() {
            const val = this.name.trim().toLowerCase();
            if (val.length > 0 && val !== normalizedCurrent) {
                this.validateAndCheckName();
            }
        },

        onNameInput() {
            const normalized = this.name.toLowerCase().replace(/\s+/g, '-');
            if (normalized !== this.name) {
                this.name = normalized;
            }
            this.validateAndCheckName();
        },

        validateAndCheckName() {
            if (this._debounceTimer) {
                clearTimeout(this._debounceTimer);
                this._debounceTimer = null;
            }
            if (this._abortController) {
                this._abortController.abort();
                this._abortController = null;
            }

            const val = this.name.trim().toLowerCase();
            this.suggestion = null;

            if (val.length === 0) {
                this.checking = false;
                this.isAvailable = false;
                this.isFormatValid = false;
                this.statusCode = 'idle';
                this.statusText = '';
                return;
            }

            if (normalizedCurrent !== '' && val === normalizedCurrent) {
                this.checking = false;
                this.isAvailable = true;
                this.isFormatValid = true;
                this.statusCode = 'unchanged';
                this.statusText = 'Nama saat ini';
                return;
            }

            if (val.length < 3) {
                this.checking = false;
                this.isAvailable = false;
                this.isFormatValid = false;
                this.statusCode = 'too_short';
                this.statusText = `Minimal 3 karakter (${val.length}/3).`;
                return;
            }

            if (val.length > 50) {
                this.checking = false;
                this.isAvailable = false;
                this.isFormatValid = false;
                this.statusCode = 'too_long';
                this.statusText = 'Maksimal 50 karakter.';
                return;
            }

            if (!/^[a-z0-9_-]+$/.test(val)) {
                this.checking = false;
                this.isAvailable = false;
                this.isFormatValid = false;
                this.statusCode = 'invalid_format';
                this.statusText = 'Hanya huruf kecil, angka, strip (-), atau garis bawah (_).';
                return;
            }

            this.isFormatValid = true;
            this.isAvailable = false;
            this.checking = true;
            this.statusCode = 'checking';
            this.statusText = 'Memeriksa ketersediaan...';

            this._debounceTimer = setTimeout(() => {
                this._fetchCheck(val);
            }, 300);
        },

        _fetchCheck(val) {
            if (!checkUrl) {
                this.checking = false;
                return;
            }

            const controller = new AbortController();
            this._abortController = controller;

            const params = new URLSearchParams({ name: val });
            if (currentId !== null && currentId !== undefined && currentId !== '') {
                params.set('current_id', String(currentId));
            }

            fetch(`${checkUrl}?${params.toString()}`, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            })
                .then(async (res) => {
                    if (!res.ok) {
                        throw new Error('HTTP ' + res.status);
                    }
                    return res.json();
                })
                .then((data) => {
                    if (this.name.trim().toLowerCase() !== val) {
                        return;
                    }
                    this.isAvailable = Boolean(data.available);
                    this.isFormatValid = Boolean(data.valid ?? true);
                    this.statusCode = data.code || (data.available ? 'available' : 'taken');
                    this.statusText = data.message || (data.available ? 'Nama tersedia' : 'Nama sudah terpakai.');
                    this.suggestion = data.suggestion || null;
                })
                .catch((err) => {
                    if (err && err.name === 'AbortError') {
                        return;
                    }
                    this.isAvailable = false;
                    this.statusCode = 'error';
                    this.statusText = 'Gagal memeriksa ketersediaan nama.';
                    this.suggestion = null;
                })
                .finally(() => {
                    if (this._abortController === controller) {
                        this._abortController = null;
                        this.checking = false;
                    }
                });
        },

        applySuggestion() {
            if (!this.suggestion) return;
            this.name = this.suggestion;
            this.suggestion = null;
            this.validateAndCheckName();
        },
    };
}
