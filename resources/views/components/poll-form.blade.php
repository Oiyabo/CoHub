@props([
    'post' => null,
    'inlineTrigger' => true,
])

@php
    $hasPollSchema = \App\Support\SafeSchema::hasTable('polls')
        && \App\Support\SafeSchema::hasTable('poll_options');
@endphp

@if($hasPollSchema)
@php
    $existingPoll = $post?->poll;
    $hasVotes = $existingPoll && \App\Support\SafeSchema::hasTable('poll_votes')
        ? $existingPoll->votes()->exists()
        : false;

    $oldOptions = old('poll_options');
    if (is_array($oldOptions) && count($oldOptions) > 0) {
        $initialOptions = array_values(array_map(fn ($v) => (string) $v, $oldOptions));
    } elseif ($existingPoll && $existingPoll->options->isNotEmpty()) {
        $initialOptions = $existingPoll->options->pluck('option_text')->values()->all();
    } else {
        $initialOptions = ['', ''];
    }

    if (count($initialOptions) < 2) {
        while (count($initialOptions) < 2) {
            $initialOptions[] = '';
        }
    }

    $initialEnabled = old('poll_enabled') !== null
        ? (bool) old('poll_enabled')
        : ($existingPoll !== null || $errors->hasAny(['poll_question', 'poll_options', 'poll_options.*']));

    $initialQuestion = (string) old('poll_question', $existingPoll?->question ?? '');
    $initialAllowMultiple = old('poll_allow_multiple') !== null
        ? (bool) old('poll_allow_multiple')
        : (bool) ($existingPoll?->allow_multiple ?? false);
    $initialDuration = (string) old('poll_duration', $existingPoll ? 'keep' : 'none');

    $pollFormConfig = [
        'enabled' => $initialEnabled,
        'removePoll' => (bool) old('remove_poll', false),
        'question' => $initialQuestion,
        'options' => $initialOptions,
        'allowMultiple' => $initialAllowMultiple,
        'duration' => $initialDuration,
        'lockedOptions' => $hasVotes,
    ];
@endphp

<div x-data="pollForm(@js($pollFormConfig))"
     class="{{ $inlineTrigger ? 'space-y-3' : '' }}">

    <input type="hidden" name="poll_enabled" :value="(enabled && !removePoll) ? '1' : '0'">

    @if($inlineTrigger)
        <div x-show="!enabled || removePoll" style="display: none;">
            <button type="button"
                    @click="if (removePoll) { removePoll = false; enabled = true; } else { toggleEnabled(); }"
                    class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-blue-50 hover:border-blue-200 text-xs font-semibold text-slate-700 hover:text-blue-700 transition-colors cursor-pointer">
                <svg class="w-4 h-4 text-blue-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                </svg>
                <span x-text="removePoll ? 'Urungkan hapus polling' : 'Tambahkan polling ke postingan'">Tambahkan polling ke postingan</span>
            </button>
        </div>
    @endif

    <div x-show="enabled && !removePoll"
         x-transition
         style="display: none;"
         class="rounded-2xl border border-slate-200 bg-slate-50/60 p-3.5 sm:p-4 space-y-3">

        <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-2 min-w-0">
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-blue-50 text-blue-700 text-[11px] font-bold">
                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                    </svg>
                    <span>Polling</span>
                </span>
                <span class="text-[11px] text-slate-400 font-medium" x-text="options.length + ' / 8 pilihan'"></span>
            </div>

            @if(!$existingPoll)
                <button type="button"
                        @click="closePoll()"
                        aria-label="Hapus polling"
                        title="Hapus polling"
                        class="w-7 h-7 rounded-full bg-white hover:bg-rose-50 border border-slate-200 hover:border-rose-200 text-slate-400 hover:text-rose-600 flex items-center justify-center transition-colors cursor-pointer shrink-0">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M6 6l12 12M18 6L6 18" stroke-width="2" stroke-linecap="round"></path>
                    </svg>
                </button>
            @endif
        </div>

        @if($hasVotes)
            <div class="px-3 py-2 rounded-xl bg-amber-50 border border-amber-200 text-[11px] text-amber-800 font-medium">
                Polling ini sudah memiliki {{ $existingPoll->votes()->count() }} suara. Pertanyaan dan pilihan dikunci agar hasil tetap adil, namun kamu masih dapat mengubah batas waktu atau menghapus polling.
            </div>
        @endif

        <div>
            <input type="text"
                   name="poll_question"
                   x-model="question"
                   :disabled="!(enabled && !removePoll) || lockedOptions"
                   maxlength="255"
                   placeholder="Pertanyaan polling (opsional — kosongkan untuk pakai judul postingan)"
                   class="w-full px-3.5 py-2 bg-white border border-slate-200 rounded-xl text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-blue-500 disabled:bg-slate-100 disabled:text-slate-500 transition-colors">
            @error('poll_question')
                <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>
            @enderror
        </div>

        <div class="space-y-2">
            <template x-for="(opt, index) in options" :key="opt.uid">
                <div class="flex items-center gap-2">
                    <input type="text"
                           name="poll_options[]"
                           x-model="opt.text"
                           :disabled="!(enabled && !removePoll) || lockedOptions"
                           maxlength="150"
                           :placeholder="'Pilihan ' + (index + 1)"
                           class="flex-1 px-3.5 py-2 bg-white border border-slate-200 rounded-xl text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-blue-500 disabled:bg-slate-100 disabled:text-slate-500 transition-colors">

                    <button type="button"
                            x-show="!lockedOptions && options.length > 2"
                            @click="removeOption(index)"
                            aria-label="Hapus pilihan"
                            title="Hapus pilihan"
                            class="w-8 h-8 rounded-xl border border-slate-200 bg-white hover:bg-rose-50 hover:border-rose-200 text-slate-400 hover:text-rose-600 flex items-center justify-center transition-colors cursor-pointer shrink-0">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M6 6l12 12M18 6L6 18" stroke-width="2" stroke-linecap="round"></path>
                        </svg>
                    </button>

                    <button type="button"
                            x-show="!lockedOptions && options.length < 8 && index === options.length - 1"
                            @click="addOption()"
                            aria-label="Tambah pilihan"
                            title="Tambah pilihan"
                            class="w-8 h-8 rounded-xl bg-blue-50 hover:bg-blue-100 border border-blue-200/80 text-blue-600 flex items-center justify-center transition-colors cursor-pointer shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 5v14m7-7H5"></path>
                        </svg>
                    </button>
                </div>
            </template>

            @error('poll_options')
                <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>
            @enderror
            @error('poll_options.*')
                <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 pt-2.5 border-t border-slate-200/80">
            <div class="flex items-center gap-2 relative"
                 x-data="{
                    durationOpen: false,
                    labels: {
                        @if($existingPoll)
                            keep: @js($existingPoll->ends_at ? 'Pertahankan (' . $existingPoll->ends_at->format('d M Y H:i') . ')' : 'Pertahankan (Tanpa batas)'),
                        @endif
                        none: 'Tanpa batas waktu',
                        '24h': '24 jam',
                        '3d': '3 hari',
                        '7d': '7 hari',
                    }
                 }"
                 @click.outside="durationOpen = false">
                <span class="text-[11px] font-semibold text-slate-500 whitespace-nowrap">Panjang jajak pendapat:</span>
                <input type="hidden"
                       name="poll_duration"
                       :value="duration"
                       :disabled="!(enabled && !removePoll)">

                <button type="button"
                        @click="if (enabled && !removePoll) durationOpen = !durationOpen"
                        :disabled="!(enabled && !removePoll)"
                        class="px-2.5 py-1 bg-white border border-slate-200 hover:border-blue-400 rounded-xl text-xs font-semibold text-blue-600 inline-flex items-center gap-1.5 shadow-2xs transition-colors cursor-pointer disabled:opacity-50">
                    <span class="truncate max-w-[160px]" x-text="labels[duration] || 'Tanpa batas waktu'">Tanpa batas waktu</span>
                    <svg class="w-3.5 h-3.5 text-blue-500 shrink-0 transition-transform"
                         :class="durationOpen ? 'rotate-180' : ''"
                         fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m6 9 6 6 6-6"></path>
                    </svg>
                </button>

                <div x-show="durationOpen"
                     x-transition
                     style="display: none;"
                     class="absolute left-0 sm:right-0 sm:left-auto bottom-full mb-1.5 w-52 bg-white rounded-2xl border border-slate-200/90 shadow-lg py-1.5 z-40">
                    @if($existingPoll)
                        <button type="button"
                                @click="duration = 'keep'; durationOpen = false"
                                :class="duration === 'keep' ? 'bg-blue-50 text-blue-700 font-bold' : 'text-slate-700 hover:bg-slate-50 font-medium'"
                                class="w-full text-left px-3.5 py-2 text-xs transition-colors cursor-pointer">
                            {{ $existingPoll->ends_at ? 'Pertahankan (' . $existingPoll->ends_at->format('d M Y H:i') . ')' : 'Pertahankan (Tanpa batas)' }}
                        </button>
                    @endif
                    @foreach(['none' => 'Tanpa batas waktu', '24h' => '24 jam', '3d' => '3 hari', '7d' => '7 hari'] as $durKey => $durLabel)
                        <button type="button"
                                @click="duration = '{{ $durKey }}'; durationOpen = false"
                                :class="duration === '{{ $durKey }}' ? 'bg-blue-50 text-blue-700 font-bold' : 'text-slate-700 hover:bg-slate-50 font-medium'"
                                class="w-full text-left px-3.5 py-2 text-xs flex items-center justify-between gap-2 transition-colors cursor-pointer">
                            <span>{{ $durLabel }}</span>
                            <svg x-show="duration === '{{ $durKey }}'" class="w-3.5 h-3.5 text-blue-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m5 13 4 4L19 7"></path>
                            </svg>
                        </button>
                    @endforeach
                </div>
            </div>

            <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                <input type="checkbox"
                       name="poll_allow_multiple"
                       value="1"
                       x-model="allowMultiple"
                       :disabled="!(enabled && !removePoll) || lockedOptions"
                       class="w-3.5 h-3.5 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                <span class="text-[11px] font-semibold text-slate-600">Pilih lebih dari satu</span>
            </label>
        </div>

        @if($existingPoll)
            <div class="pt-1 border-t border-slate-200/70">
                <label class="inline-flex items-center gap-2 text-[11px] font-semibold text-rose-600 cursor-pointer">
                    <input type="checkbox"
                           name="remove_poll"
                           value="1"
                           x-model="removePoll"
                           class="w-3.5 h-3.5 rounded border-slate-300 text-rose-600 focus:ring-rose-500">
                    <span>Hapus polling dari postingan ini</span>
                </label>
            </div>
        @endif
    </div>
</div>
@endif
