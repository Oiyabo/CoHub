const ALLOWED_VIDEO_EXTENSIONS = ['mp4', 'webm', 'mov'];
const ALLOWED_VIDEO_MIME_TYPES = ['video/mp4', 'video/webm', 'video/quicktime'];
const DEFAULT_MAX_VIDEO_BYTES = 50 * 1024 * 1024;

export function createPostVideoUpload({
    presignUrl,
    discardUrl,
    maxBytes = DEFAULT_MAX_VIDEO_BYTES,
    initialPath = '',
    initialMimeType = '',
    initialSize = '',
    initialToken = '',
    defaultAction = 'publish',
} = {}) {
    const normalizeExtension = (filename) => {
        const parts = String(filename || '').split('.');
        return parts.length > 1 ? parts.pop().toLowerCase() : '';
    };

    const formatBytes = (bytes) => {
        const num = Number(bytes);
        if (!num || num <= 0) return '';
        if (num >= 1048576) return (num / 1048576).toFixed(1) + ' MB';
        if (num >= 1024) return Math.round(num / 1024) + ' KB';
        return num + ' B';
    };

    const getCsrfToken = () =>
        document.querySelector('meta[name="csrf-token"]')?.content || '';

    return {
        videoFile: null,
        videoPreviewUrl: '',
        videoFileName: initialPath ? String(initialPath).split('/').pop() : '',
        videoFileSizeText: initialSize ? formatBytes(initialSize) : '',
        videoPath: initialPath || '',
        videoMimeType: initialMimeType || '',
        videoSize: initialSize ? String(initialSize) : '',
        videoUploadToken: initialToken || '',
        videoError: '',
        isDraggingVideo: false,
        isUploadingVideo: false,
        uploadProgress: 0,
        activeVideoXhr: null,
        submitting: false,
        submitAction: defaultAction,

        validateVideo(file) {
            const ext = normalizeExtension(file.name);
            const mime = String(file.type || '').toLowerCase().split(';')[0].trim();

            if (!ALLOWED_VIDEO_EXTENSIONS.includes(ext)) {
                return {
                    valid: false,
                    message: 'Format video harus MP4, WebM, atau MOV.',
                };
            }

            if (mime && mime !== 'application/octet-stream' && !ALLOWED_VIDEO_MIME_TYPES.includes(mime)) {
                return {
                    valid: false,
                    message: 'Format video harus MP4, WebM, atau MOV.',
                };
            }

            if (file.size <= 0) {
                return {
                    valid: false,
                    message: 'File video tidak boleh kosong.',
                };
            }

            if (file.size > maxBytes) {
                return {
                    valid: false,
                    message: 'Ukuran video maksimal 50 MB.',
                };
            }

            return { valid: true };
        },

        setVideoFile(file) {
            if (!file) return;

            const check = this.validateVideo(file);
            if (!check.valid) {
                this.videoError = check.message;
                if (this.$refs.videoFile) {
                    this.$refs.videoFile.value = '';
                }
                return;
            }

            if (this.videoPath && this.videoUploadToken) {
                this.discardUploadedVideo();
            }

            if (this.videoPreviewUrl) {
                URL.revokeObjectURL(this.videoPreviewUrl);
            }

            this.videoFile = file;
            this.videoPreviewUrl = URL.createObjectURL(file);
            this.videoFileName = file.name;
            this.videoFileSizeText = formatBytes(file.size);
            this.videoPath = '';
            this.videoMimeType = '';
            this.videoSize = '';
            this.videoUploadToken = '';
            this.videoError = '';
            this.uploadProgress = 0;
        },

        pickVideo(event) {
            const file = event.target.files?.[0];
            this.setVideoFile(file);
        },

        dropVideo(event) {
            this.isDraggingVideo = false;
            const file = event.dataTransfer?.files?.[0];
            this.setVideoFile(file);
        },

        removeVideo() {
            if (this.isUploadingVideo && this.activeVideoXhr) {
                this.activeVideoXhr.abort();
            }

            if (this.videoPreviewUrl) {
                URL.revokeObjectURL(this.videoPreviewUrl);
            }

            if (this.videoPath && this.videoUploadToken) {
                this.discardUploadedVideo();
            }

            this.videoFile = null;
            this.videoPreviewUrl = '';
            this.videoFileName = '';
            this.videoFileSizeText = '';
            this.videoPath = '';
            this.videoMimeType = '';
            this.videoSize = '';
            this.videoUploadToken = '';
            this.videoError = '';
            this.uploadProgress = 0;

            if (this.$refs.videoFile) {
                this.$refs.videoFile.value = '';
            }
        },

        cancelVideoUpload() {
            if (this.activeVideoXhr) {
                this.activeVideoXhr.abort();
            }
            this.isUploadingVideo = false;
            this.submitting = false;
            this.uploadProgress = 0;
            this.videoError = 'Unggahan video dibatalkan.';
        },

        discardUploadedVideo() {
            if (!discardUrl || !this.videoPath || !this.videoUploadToken) {
                return;
            }

            fetch(discardUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    video_path: this.videoPath,
                    video_upload_token: this.videoUploadToken,
                }),
                credentials: 'same-origin',
            }).catch(() => {});
        },

        async uploadVideoToBackblaze(file) {
            const presignResponse = await fetch(presignUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    filename: file.name,
                    content_type: file.type || '',
                    size: file.size,
                }),
                credentials: 'same-origin',
            });

            const presignData = await presignResponse.json().catch(() => ({}));

            if (!presignResponse.ok) {
                const validationErrors = presignData.errors
                    ? Object.values(presignData.errors).flat().join(' ')
                    : '';
                throw new Error(
                    validationErrors || presignData.message || 'Gagal menyiapkan unggahan video.'
                );
            }

            await new Promise((resolve, reject) => {
                const xhr = new XMLHttpRequest();
                this.activeVideoXhr = xhr;

                xhr.open('PUT', presignData.upload_url, true);

                const headers = presignData.headers || {};
                for (const [key, value] of Object.entries(headers)) {
                    if (key.toLowerCase() === 'host' || !value) continue;
                    xhr.setRequestHeader(key, value);
                }

                xhr.upload.onprogress = (event) => {
                    if (event.lengthComputable && event.total > 0) {
                        this.uploadProgress = Math.min(
                            99,
                            Math.round((event.loaded / event.total) * 100)
                        );
                    }
                };

                xhr.onload = () => {
                    this.activeVideoXhr = null;
                    if (xhr.status >= 200 && xhr.status < 300) {
                        this.uploadProgress = 100;
                        resolve();
                    } else {
                        reject(
                            new Error(
                                `Gagal mengunggah video ke Backblaze B2 (HTTP ${xhr.status}). Pastikan konfigurasi CORS bucket sudah sesuai.`
                            )
                        );
                    }
                };

                xhr.onerror = () => {
                    this.activeVideoXhr = null;
                    reject(
                        new Error(
                            'Gagal terhubung ke Backblaze B2 saat mengunggah video. Periksa koneksi atau konfigurasi CORS bucket.'
                        )
                    );
                };

                xhr.onabort = () => {
                    this.activeVideoXhr = null;
                    const err = new Error('Unggahan video dibatalkan.');
                    err.aborted = true;
                    reject(err);
                };

                xhr.send(file);
            });

            return presignData;
        },

        async handlePostSubmit(event) {
            if (this.submitting) {
                event.preventDefault();
                return;
            }

            const form = event.currentTarget;
            const submitter = event.submitter || null;
            this.submitAction = submitter?.dataset?.submitAction || defaultAction;

            if (!this.videoFile) {
                setTimeout(() => {
                    this.submitting = true;
                }, 0);
                return;
            }

            event.preventDefault();
            this.submitting = true;
            this.isUploadingVideo = true;
            this.uploadProgress = 0;
            this.videoError = '';

            try {
                const uploaded = await this.uploadVideoToBackblaze(this.videoFile);

                this.videoPath = uploaded.path;
                this.videoMimeType = uploaded.mime_type;
                this.videoSize = String(uploaded.size);
                this.videoUploadToken = uploaded.upload_token;

                if (this.$refs.videoPathInput) this.$refs.videoPathInput.value = this.videoPath;
                if (this.$refs.videoMimeTypeInput) this.$refs.videoMimeTypeInput.value = this.videoMimeType;
                if (this.$refs.videoSizeInput) this.$refs.videoSizeInput.value = this.videoSize;
                if (this.$refs.videoUploadTokenInput) this.$refs.videoUploadTokenInput.value = this.videoUploadToken;

                if (this.videoPreviewUrl) {
                    URL.revokeObjectURL(this.videoPreviewUrl);
                }
                this.videoFile = null;
                this.videoPreviewUrl = '';
                if (this.$refs.videoFile) {
                    this.$refs.videoFile.value = '';
                }

                this.isUploadingVideo = false;
                this.submitting = false;

                await this.$nextTick();

                if (submitter && typeof form.requestSubmit === 'function') {
                    form.requestSubmit(submitter);
                } else if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit();
                } else {
                    form.submit();
                }
            } catch (error) {
                this.isUploadingVideo = false;
                this.submitting = false;
                this.uploadProgress = 0;

                if (!error?.aborted) {
                    this.videoError = error?.message || 'Gagal mengunggah video.';
                }
            }
        },
    };
}
