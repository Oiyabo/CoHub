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
        <svg x-show="showPassword" style="display: none;" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">
            <path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0" />
            <circle cx="12" cy="12" r="3" />
        </svg>
        <svg x-show="!showPassword" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">
            <path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49" />
            <path d="M14.084 14.158a3 3 0 0 1-4.242-4.242" />
            <path d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143" />
            <path d="m2 2 20 20" />
        </svg>
    </button>
</div>
