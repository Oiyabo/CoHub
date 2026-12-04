@props([
    'id',
    'name',
    'placeholder' => '••••••••',
    'required' => true,
    'hasError' => false,
    'autocomplete' => null,
])

<div x-data="{ showPassword: false }"
     @open-login.window="showPassword = false"
     @open-register.window="showPassword = false"
     @open-forgot.window="showPassword = false"
     @close-auth.window="showPassword = false"
     class="relative">
    <input
        type="password"
        :type="showPassword ? 'text' : 'password'"
        id="{{ $id }}"
        name="{{ $name }}"
        @if($required) required @endif
        @if($autocomplete) autocomplete="{{ $autocomplete }}" @endif
        placeholder="{{ $placeholder }}"
        {{ $attributes->class([
            'w-full pl-4 pr-11 py-3 bg-white border rounded-xl text-xs sm:text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 transition-colors [&::-ms-reveal]:hidden [&::-ms-clear]:hidden',
            'border-rose-500' => $hasError,
            'border-slate-200' => ! $hasError,
        ]) }}>

    <button
        type="button"
        @click="showPassword = !showPassword"
        :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Lihat kata sandi'"
        :aria-pressed="showPassword.toString()"
        :title="showPassword ? 'Sembunyikan kata sandi' : 'Lihat kata sandi'"
        class="absolute inset-y-0 right-0 px-3.5 flex items-center text-slate-400 hover:text-slate-600 focus:outline-none focus:text-blue-600 transition-colors cursor-pointer">
        <svg x-show="!showPassword" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
            <circle cx="12" cy="12" r="3" stroke-width="2" />
        </svg>
        <svg x-show="showPassword" style="display: none;" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18" />
        </svg>
    </button>
</div>
