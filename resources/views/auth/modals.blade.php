@php
    $authModalState = $authModalState ?? \App\Support\AuthModalState::resolve(request(), $errors);
    $isLoginAuth = $authModalState['isLogin'];
    $isRegisterAuth = $authModalState['isRegister'];
    $isForgotAuth = $authModalState['isForgot'];
    $isResetAuth = $authModalState['isReset'];
@endphp

@include('auth.partials.login-modal')
@include('auth.partials.register-modal')
@include('auth.partials.forgot-modal')
@include('auth.partials.reset-modal')

<script>
    function registerUsernameManager() {
        return {
            name: @js(old('_auth_form') === 'register' ? old('name') : ''),
            username: @js(old('_auth_form') === 'register' ? old('username') : ''),
            isEditing: false,
            isCustom: false,
            isChecking: false,
            isAvailable: true,
            feedbackMsg: '',

            init() {
                if (this.username) {
                    this.checkFromBackend(this.username);
                }
            },

            onNameBlur() {
                if (this.name && this.name.trim().length > 0) {
                    if (!this.username || !this.isCustom) {
                        this.generateFromBackend(this.name);
                    }
                }
            },

            startEditing() {
                this.isEditing = true;
                this.$nextTick(() => {
                    if (this.$refs.usernameInput) {
                        this.$refs.usernameInput.focus();
                    }
                });
            },

            generateUsername() {
                if (!this.name || this.name.trim().length === 0) {
                    this.feedbackMsg = 'Ketik nama lengkap terlebih dahulu.';
                    this.isAvailable = false;
                    return;
                }
                this.isCustom = false;
                this.feedbackMsg = '';
                this.generateFromBackend(this.name);
            },

            onUsernameInput() {
                this.isCustom = true;
                this.username = this.username.toLowerCase().replace(/[^a-z0-9_.]/g, '');
                this.isAvailable = false;
                this.feedbackMsg = '';
                this.isChecking = false;
            },

            confirmEditing() {
                this.isEditing = false;
                this.username = this.username.toLowerCase().replace(/[^a-z0-9_.]/g, '');

                if (this.username.length === 0) {
                    this.isAvailable = true;
                    this.feedbackMsg = '';
                    this.isChecking = false;
                    return;
                }

                if (this.username.length < 3) {
                    this.isAvailable = false;
                    this.feedbackMsg = 'Minimal 3 karakter.';
                    this.isChecking = false;
                    return;
                }

                if (this.username.length > 40) {
                    this.isAvailable = false;
                    this.feedbackMsg = 'Maksimal 40 karakter.';
                    this.isChecking = false;
                    return;
                }

                this.checkFromBackend(this.username);
            },

            generateFromBackend(name) {
                this.isChecking = true;
                this.feedbackMsg = '';
                fetch(`{{ route('users.check-username') }}?name=${encodeURIComponent(name)}`)
                    .then(r => r.json())
                    .then(d => {
                        this.username = d.username;
                        this.isAvailable = d.available;
                        this.feedbackMsg = d.message;
                    })
                    .catch(() => {
                        this.feedbackMsg = 'Gagal menghubungi server.';
                        this.isAvailable = false;
                    })
                    .finally(() => { this.isChecking = false; });
            },

            checkFromBackend(uname) {
                this.isChecking = true;
                this.feedbackMsg = '';
                fetch(`{{ route('users.check-username') }}?username=${encodeURIComponent(uname)}`)
                    .then(r => r.json())
                    .then(d => {
                        this.isAvailable = d.available;
                        this.feedbackMsg = d.message;
                    })
                    .catch(() => {
                        this.feedbackMsg = 'Gagal memeriksa username.';
                        this.isAvailable = false;
                    })
                    .finally(() => { this.isChecking = false; });
            }
        };
    }
</script>
