<div x-show="authModal === 'reset'" x-transition:enter="transition ease-out duration-200"
    x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
    x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100"
    x-transition:leave-end="opacity-0" @click.self="authModal = null"
    style="display: none;"
    class="fixed inset-0 z-[9999] overflow-y-auto bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4 sm:p-6">

    <div x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 scale-95"
        x-transition:enter-end="opacity-100 scale-100" x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95"
        class="bg-white rounded-[28px] shadow-2xl border border-slate-100 p-8 sm:p-9 relative my-auto w-full max-w-[420px]">

        <button type="button" @click="authModal = null" title="Tutup"
            class="absolute top-5 right-5 w-8 h-8 rounded-full bg-slate-50 hover:bg-slate-100 text-slate-400 hover:text-slate-600 flex items-center justify-center transition cursor-pointer">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M6 6l12 12M18 6L6 18" stroke-width="2" stroke-linecap="round" />
            </svg>
        </button>

        <div class="flex justify-center mb-4">
            <div class="w-12 h-12 rounded-2xl bg-blue-600 flex items-center justify-center text-white font-black text-lg shadow-sm">
                Co
            </div>
        </div>

        <h2 class="text-2xl font-black text-slate-900 text-center tracking-tight mb-2">
            Atur kata sandi baru
        </h2>
        <p class="text-xs text-slate-500 text-center mb-6 leading-relaxed max-w-xs mx-auto">
            Silakan masukkan kata sandi baru untuk akun kamu.
        </p>

        <form method="POST" action="{{ route('password.store') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="_auth_form" value="reset">
            <input type="hidden" name="token" value="{{ request('token') }}">

            <div>
                <label for="modal_reset_email" class="block text-xs font-bold text-slate-700 mb-1.5">
                    Email
                </label>
                <input type="email" id="modal_reset_email" name="email" value="{{ old('email', request('email')) }}"
                    required autofocus placeholder="rizka@email.com"
                    class="w-full px-4 py-3 bg-white border border-slate-200 rounded-xl text-xs sm:text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 transition-colors {{ ($isResetAuth && $errors->has('email')) ? 'border-rose-500' : '' }}">
                @if($isResetAuth && $errors->has('email'))
                    <p class="mt-1 text-xs text-rose-600 font-medium">{{ $errors->first('email') }}</p>
                @endif
            </div>

            <div x-data="{ showPassword: false }"
                 @open-login.window="showPassword = false"
                 @open-register.window="showPassword = false"
                 @open-forgot.window="showPassword = false"
                 @close-auth.window="showPassword = false"
                 class="space-y-4">
                <div>
                    <label for="modal_reset_password" class="block text-xs font-bold text-slate-700 mb-1.5">
                        Kata sandi baru
                    </label>
                    <x-password-input
                        id="modal_reset_password"
                        name="password"
                        autocomplete="new-password"
                        :shared="true"
                        :has-error="$isResetAuth && $errors->has('password')" />
                    @if($isResetAuth && $errors->has('password'))
                        <p class="mt-1 text-xs text-rose-600 font-medium">{{ $errors->first('password') }}</p>
                    @endif
                </div>

                <div>
                    <label for="modal_reset_password_confirmation" class="block text-xs font-bold text-slate-700 mb-1.5">
                        Konfirmasi kata sandi baru
                    </label>
                    <x-password-input
                        id="modal_reset_password_confirmation"
                        name="password_confirmation"
                        autocomplete="new-password"
                        :shared="true"
                        :has-error="$isResetAuth && $errors->has('password_confirmation')" />
                    @if($isResetAuth && $errors->has('password_confirmation'))
                        <p class="mt-1 text-xs text-rose-600 font-medium">{{ $errors->first('password_confirmation') }}</p>
                    @endif
                </div>
            </div>

            <div class="pt-2">
                <button type="submit"
                    class="w-full py-3.5 px-4 bg-blue-600 hover:bg-blue-700 active:scale-[0.99] text-white font-bold text-sm rounded-2xl shadow-sm transition cursor-pointer">
                    Perbarui Kata Sandi
                </button>
            </div>

            <p class="text-center text-xs text-slate-600 pt-2">
                Sudah ingat kata sandi?
                <button type="button" @click="authModal = 'login'"
                    class="text-blue-600 font-bold hover:underline ml-0.5 cursor-pointer">
                    Masuk
                </button>
            </p>
        </form>
    </div>
</div>
