@props([
    'placeholder' => 'laravel-indonesia',
    'inputClass' => 'bg-slate-50 focus:bg-white',
    'labelClass' => 'text-xs font-bold text-slate-800',
    'showError' => true,
])

<div>
    <label class="block {{ $labelClass }} mb-1">Nama komunitas</label>
    <div class="relative flex items-center">
        <span class="absolute left-3.5 text-xs text-slate-400 font-bold select-none">c/</span>
        <input type="text" name="name" x-model="name" @input="onNameInput()"
            placeholder="{{ $placeholder }}" maxlength="50" required
            :class="!checking && statusCode !== 'idle' && statusCode !== 'unchanged'
                ? (isAvailable ? 'border-emerald-300 focus:border-emerald-500' : 'border-rose-300 focus:border-rose-500')
                : 'border-slate-200 focus:border-blue-500'"
            class="w-full pl-8 pr-10 py-2.5 {{ $inputClass }} border rounded-xl text-xs text-slate-800 placeholder-slate-400 focus:outline-none transition-colors">

        <span class="absolute right-3 flex items-center pointer-events-none">
            <svg x-show="checking" class="w-4 h-4 animate-spin text-slate-400" fill="none" viewBox="0 0 24 24" style="display: none;">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
            </svg>
            <svg x-show="!checking && isAvailable && (statusCode === 'available' || statusCode === 'unchanged')"
                class="w-4 h-4 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="display: none;">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
            </svg>
            <svg x-show="!checking && !isAvailable && statusCode !== 'idle'"
                class="w-4 h-4 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="display: none;">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
        </span>
    </div>

    <div class="mt-1 min-h-[16px] flex items-center justify-between gap-2 flex-wrap">
        <p x-show="statusText"
            :class="checking ? 'text-slate-400' : (isAvailable ? 'text-emerald-600' : 'text-rose-600')"
            class="text-[11px] font-medium" x-text="statusText" style="display: none;"></p>

        <p x-show="!statusText" class="text-[10px] text-slate-400">
            3–50 karakter: huruf kecil, angka, tanda strip (-), atau garis bawah (_).
        </p>

        <button type="button" x-show="!checking && suggestion" @click="applySuggestion()"
            class="text-[11px] font-semibold text-blue-600 hover:text-blue-700 hover:underline cursor-pointer"
            style="display: none;">
            Pakai <span x-text="'c/' + suggestion"></span>
        </button>
    </div>

    @if($showError)
        @error('name')
            <p class="text-xs text-rose-600 mt-1">{{ $message }}</p>
        @enderror
    @endif
</div>
