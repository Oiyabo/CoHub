<div x-show="authModal === 'register'" x-transition:enter="transition ease-out duration-200"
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

        <h2 class="text-2xl font-black text-slate-900 text-center tracking-tight mb-6">
            Buat akunmu
        </h2>

        <form method="POST" action="{{ route('register') }}" x-data="registerUsernameManager()" class="space-y-4">
            @csrf
            <input type="hidden" name="_auth_form" value="register">

            <div>
                <label for="modal_register_name" class="block text-xs font-bold text-slate-700 mb-1.5">
                    Nama lengkap
                </label>
                <input type="text" id="modal_register_name" name="name" x-model="name" @blur="onNameBlur()"
                    @keydown.enter.prevent="document.getElementById('modal_register_email')?.focus()" required autofocus
                    placeholder="Rizka Aprilia"
                    class="w-full px-4 py-3 bg-white border border-slate-200 rounded-xl text-xs sm:text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 transition-colors {{ ($isRegisterAuth && $errors->has('name')) ? 'border-rose-500' : '' }}">
                @if($isRegisterAuth && $errors->has('name'))
                    <p class="mt-1 text-xs text-rose-600 font-medium">{{ $errors->first('name') }}</p>
                @endif

                <div class="mt-1.5 px-0.5">
                    <div x-show="!isEditing" class="flex items-center justify-between text-xs py-0.5 text-slate-500">
                        <div class="flex items-center gap-1 min-w-0">
                            <span class="text-slate-400 font-medium text-[11px]">Username:</span>
                            <span class="font-bold text-slate-700 text-xs truncate" x-show="username"
                                x-text="'@' + username"></span>
                            <span class="text-slate-400 italic text-[11px] truncate" x-show="!username">(otomatis
                                terisi)</span>
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            <button type="button" @click="generateUsername()" :disabled="isChecking"
                                title="Generate ulang username dari nama"
                                class="text-slate-400 hover:text-blue-600 active:scale-95 disabled:opacity-40 transition-colors cursor-pointer p-0.5 flex items-center justify-center">
                                <svg x-show="!isChecking" class="w-3.5 h-3.5 transition-transform hover:rotate-12"
                                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M13 10V3L4 14h7v7l9-11h-7z" />
                                </svg>
                                <svg x-show="isChecking" style="display: none;"
                                    class="w-3.5 h-3.5 animate-spin text-blue-600" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                        stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                                </svg>
                            </button>

                            <button type="button" @click="startEditing()" title="Ubah username"
                                class="text-slate-400 hover:text-slate-700 active:scale-95 transition-colors cursor-pointer p-0.5 flex items-center justify-center">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <div x-show="isEditing" style="display: none;" class="relative flex items-center mt-1">
                        <span class="absolute left-2.5 text-slate-400 font-bold text-xs select-none">@</span>
                        <input type="text" id="modal_register_username" x-ref="usernameInput" x-model="username"
                            @input="onUsernameInput" @keydown.enter.prevent="confirmEditing()"
                            placeholder="nama_pengguna"
                            class="w-full pl-6 pr-14 py-1.5 bg-slate-50 hover:bg-white focus:bg-white border border-slate-200 focus:border-blue-500 rounded-lg text-xs font-semibold text-slate-800 placeholder-slate-400 focus:outline-none transition-colors {{ ($isRegisterAuth && $errors->has('username')) ? 'border-rose-500' : '' }}">

                        <div class="absolute right-2 flex items-center gap-1.5">
                            <button type="button" @click="generateUsername()" :disabled="isChecking"
                                title="Generate username otomatis dari nama"
                                class="text-slate-400 hover:text-blue-600 active:scale-95 disabled:opacity-40 transition-colors cursor-pointer p-0.5">
                                <svg x-show="!isChecking" class="w-3.5 h-3.5 transition-transform hover:rotate-12"
                                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M13 10V3L4 14h7v7l9-11h-7z" />
                                </svg>
                                <svg x-show="isChecking" style="display: none;"
                                    class="w-3.5 h-3.5 animate-spin text-blue-600" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                        stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                                </svg>
                            </button>

                            <button type="button" @click="confirmEditing()" title="Selesai mengedit"
                                class="text-slate-400 hover:text-emerald-600 active:scale-95 transition-colors cursor-pointer p-0.5">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                        d="M5 13l4 4L19 7" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <input type="hidden" name="username" :value="username">

                    <div class="flex items-center text-[10px] mt-0.5" x-show="username">
                        <template x-if="isChecking">
                            <span class="text-slate-400 flex items-center gap-1">
                                <svg class="animate-spin h-2.5 w-2.5 text-slate-400" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                        stroke-width="4" fill="none"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                                </svg>
                                Memeriksa...
                            </span>
                        </template>
                        <template x-if="!isChecking && username && isAvailable">
                            <span class="text-emerald-600 font-semibold flex items-center gap-1">
                                <svg class="w-3 h-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                    aria-hidden="true">
                                    <path d="m5 12 4 4L19 6" stroke-width="2.5" stroke-linecap="round"
                                        stroke-linejoin="round"></path>
                                </svg>
                                <span>Username tersedia</span>
                            </span>
                        </template>

                        <template x-if="!isChecking && !isAvailable && feedbackMsg">
                            <span class="text-rose-600 font-semibold flex items-center gap-1">
                                <svg class="w-3 h-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                    aria-hidden="true">
                                    <circle cx="12" cy="12" r="10" stroke-width="2"></circle>
                                    <path d="m15 9-6 6m0-6 6 6" stroke-width="2" stroke-linecap="round"></path>
                                </svg>
                                <span x-text="feedbackMsg"></span>
                            </span>
                        </template>
                    </div>

                    @if($isRegisterAuth && $errors->has('username'))
                        <p class="mt-0.5 text-[11px] text-rose-600 font-medium">{{ $errors->first('username') }}</p>
                    @endif
                </div>
            </div>

            <div>
                <label for="modal_register_email" class="block text-xs font-bold text-slate-700 mb-1.5">
                    Email
                </label>
                <input type="email" id="modal_register_email" name="email"
                    value="{{ old('_auth_form') === 'register' ? old('email') : '' }}" required
                    placeholder="rizka@email.com"
                    class="w-full px-4 py-3 bg-white border border-slate-200 rounded-xl text-xs sm:text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 transition-colors {{ ($isRegisterAuth && $errors->has('email')) ? 'border-rose-500' : '' }}">
                @if($isRegisterAuth && $errors->has('email'))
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
                    <label for="modal_register_password" class="block text-xs font-bold text-slate-700 mb-1.5">
                        Kata sandi
                    </label>
                    <x-password-input
                        id="modal_register_password"
                        name="password"
                        autocomplete="new-password"
                        :shared="true"
                        :has-error="$isRegisterAuth && $errors->has('password')" />
                    @if($isRegisterAuth && $errors->has('password'))
                        <p class="mt-1 text-xs text-rose-600 font-medium">{{ $errors->first('password') }}</p>
                    @endif
                </div>

                <div>
                    <label for="modal_register_password_confirmation" class="block text-xs font-bold text-slate-700 mb-1.5">
                        Konfirmasi kata sandi
                    </label>
                    <x-password-input
                        id="modal_register_password_confirmation"
                        name="password_confirmation"
                        autocomplete="new-password"
                        :shared="true"
                        :has-error="$isRegisterAuth && $errors->has('password_confirmation')" />
                    @if($isRegisterAuth && $errors->has('password_confirmation'))
                        <p class="mt-1 text-xs text-rose-600 font-medium">{{ $errors->first('password_confirmation') }}</p>
                    @endif
                </div>
            </div>

            <div class="pt-2">
                <button type="submit"
                    class="w-full py-3.5 px-4 bg-blue-600 hover:bg-blue-700 active:scale-[0.99] text-white font-bold text-sm rounded-2xl shadow-sm transition cursor-pointer">
                    Daftar
                </button>
            </div>

            <p class="text-center text-xs text-slate-500 pt-2">
                Akun baru otomatis berperan sebagai <strong class="text-slate-800 font-bold">User</strong>.
            </p>

            <p class="text-center text-xs text-slate-600 pt-1">
                Sudah punya akun?
                <button type="button" @click="authModal = 'login'"
                    class="text-blue-600 font-bold hover:underline ml-0.5 cursor-pointer">
                    Masuk
                </button>
            </p>
        </form>
    </div>
</div>
