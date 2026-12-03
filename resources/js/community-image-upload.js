const MAX_IMAGE_BYTES = 2 * 1024 * 1024;
const ALLOWED_IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/jpg', 'image/webp'];

export function createCommunityVisualUpload({
    initialAvatar = null,
    initialBanner = null,
    avatarInputRef = 'avatarInput',
    bannerInputRef = 'bannerInput',
} = {}) {
    return {
        initialAvatar: initialAvatar || null,
        avatarPreview: initialAvatar || null,
        avatarFileName: '',
        avatarFileSize: '',
        avatarError: '',
        isDraggingAvatar: false,

        initialBanner: initialBanner || null,
        bannerPreview: initialBanner || null,
        bannerFileName: '',
        bannerFileSize: '',
        bannerError: '',
        isDraggingBanner: false,

        validateImage(file) {
            if (!ALLOWED_IMAGE_TYPES.includes(file.type)) {
                return { valid: false, message: 'Format harus PNG, JPG, JPEG, atau WEBP.' };
            }
            if (file.size > MAX_IMAGE_BYTES) {
                return { valid: false, message: 'Ukuran file maksimal 2 MB.' };
            }
            return { valid: true };
        },

        assignFileToInput(refName, files, file) {
            const input = this.$refs[refName];
            if (!input) return;

            try {
                const dt = new DataTransfer();
                dt.items.add(file);
                input.files = dt.files;
            } catch (e) {
                input.files = files;
            }
        },

        setPreview(kind, file) {
            const previewKey = `${kind}Preview`;
            const initialKey = `initial${kind.charAt(0).toUpperCase() + kind.slice(1)}`;
            if (this[previewKey] && this[previewKey] !== this[initialKey]) {
                URL.revokeObjectURL(this[previewKey]);
            }
            this[previewKey] = URL.createObjectURL(file);
            this[`${kind}FileName`] = file.name;
            this[`${kind}FileSize`] = (file.size / (1024 * 1024)).toFixed(2) + ' MB';
        },

        handleAvatarSelect(event) {
            const file = event.target.files?.[0];
            if (!file) return;

            const check = this.validateImage(file);
            if (!check.valid) {
                this.avatarError = check.message;
                if (!this.initialAvatar) this.clearAvatar();
                return;
            }
            this.avatarError = '';
            this.setPreview('avatar', file);
        },

        handleAvatarDrop(event) {
            this.isDraggingAvatar = false;
            const files = event.dataTransfer?.files;
            if (!files || files.length === 0) return;

            const file = files[0];
            const check = this.validateImage(file);
            if (!check.valid) {
                this.avatarError = check.message;
                if (!this.initialAvatar) this.clearAvatar();
                return;
            }
            this.avatarError = '';
            this.assignFileToInput(avatarInputRef, files, file);
            this.setPreview('avatar', file);
        },

        clearAvatar() {
            if (this.avatarPreview && this.avatarPreview !== this.initialAvatar) {
                URL.revokeObjectURL(this.avatarPreview);
            }
            this.avatarPreview = null;
            this.avatarFileName = '';
            this.avatarFileSize = '';
            this.avatarError = '';
            if (this.$refs[avatarInputRef]) {
                this.$refs[avatarInputRef].value = '';
            }
        },

        handleBannerSelect(event) {
            const file = event.target.files?.[0];
            if (!file) return;

            const check = this.validateImage(file);
            if (!check.valid) {
                this.bannerError = check.message;
                if (!this.initialBanner) this.clearBanner();
                return;
            }
            this.bannerError = '';
            this.setPreview('banner', file);
        },

        handleBannerDrop(event) {
            this.isDraggingBanner = false;
            const files = event.dataTransfer?.files;
            if (!files || files.length === 0) return;

            const file = files[0];
            const check = this.validateImage(file);
            if (!check.valid) {
                this.bannerError = check.message;
                if (!this.initialBanner) this.clearBanner();
                return;
            }
            this.bannerError = '';
            this.assignFileToInput(bannerInputRef, files, file);
            this.setPreview('banner', file);
        },

        clearBanner() {
            if (this.bannerPreview && this.bannerPreview !== this.initialBanner) {
                URL.revokeObjectURL(this.bannerPreview);
            }
            this.bannerPreview = null;
            this.bannerFileName = '';
            this.bannerFileSize = '';
            this.bannerError = '';
            if (this.$refs[bannerInputRef]) {
                this.$refs[bannerInputRef].value = '';
            }
        },
    };
}
