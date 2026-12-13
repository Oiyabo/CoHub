@props(['post'])

@php
    $pollAvailable = \App\Support\SafeSchema::hasTable('polls')
        && \App\Support\SafeSchema::hasTable('poll_options')
        && \App\Support\SafeSchema::hasTable('poll_votes')
        && $post->poll !== null;
@endphp

@if($pollAvailable)
@php
    $pollSummary = $post->poll->toSummaryArray(auth()->user());
@endphp

<div x-data="pollCard(@js($pollSummary), {{ auth()->check() ? 'true' : 'false' }})"
     data-no-nav
     @click.stop
     class="mb-3 rounded-2xl border border-slate-200/90 bg-slate-50/70 p-4 space-y-3">

    <div class="flex items-start justify-between gap-2 flex-wrap">
        <div class="flex items-center gap-1.5 flex-wrap">
            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-blue-50 text-blue-700">
                <svg class="w-3 h-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                </svg>
                <span>Polling</span>
            </span>

            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-white border border-slate-200 text-slate-600"
                  x-text="poll.allow_multiple ? 'Boleh pilih beberapa' : 'Pilih satu'"></span>

            <span x-show="poll.is_closed" style="display: none;"
                  class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                Ditutup
            </span>

            <span x-show="!poll.is_closed && poll.ends_at_human" style="display: none;"
                  class="text-[10px] font-medium text-slate-400"
                  x-text="'Berakhir ' + poll.ends_at_human"></span>
        </div>
    </div>

    <p class="text-sm font-bold text-slate-900 leading-snug" x-text="poll.question"></p>

    <div class="space-y-2">
        <template x-for="(opt, idx) in poll.options" :key="opt.id">
            <button type="button"
                    @click="vote(opt.id)"
                    :disabled="submitting || poll.is_closed"
                    :class="[
                        opt.selected ? 'border-blue-500 ring-1 ring-blue-500/20 bg-white' : 'border-slate-200/90 bg-white hover:border-blue-300',
                        poll.is_closed ? 'cursor-default opacity-90' : 'cursor-pointer'
                    ]"
                    class="relative w-full text-left rounded-xl border px-3.5 py-2.5 overflow-hidden transition-all disabled:cursor-not-allowed">

                <div class="absolute inset-y-0 left-0 transition-all duration-300 pointer-events-none"
                     :class="opt.selected ? 'bg-blue-100/80' : 'bg-slate-200/55'"
                     :style="'width: ' + opt.percentage + '%'"></div>

                <div class="relative z-10 flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span :class="[
                                poll.allow_multiple ? 'rounded-md' : 'rounded-full',
                                opt.selected ? 'bg-blue-600 border-blue-600 text-white' : 'bg-white border-slate-300 text-transparent'
                              ]"
                              class="w-4 h-4 border flex items-center justify-center shrink-0 transition-colors">
                            <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7" />
                            </svg>
                        </span>
                        <span class="px-1.5 py-0.5 rounded-md border text-[10px] font-bold shrink-0"
                              :class="optionBadgeClass(idx)"
                              x-text="'Opsi ' + (opt.option_number || (idx + 1))"></span>
                        <span class="text-xs font-semibold text-slate-800 break-words" x-text="opt.option_text"></span>
                    </div>

                    <div class="flex items-center gap-1.5 shrink-0 text-[11px] font-bold"
                         :class="opt.selected ? 'text-blue-700' : 'text-slate-600'">
                        <span x-text="opt.votes_count"></span>
                        <span class="text-[10px] font-semibold opacity-80" x-text="'(' + opt.percentage + '%)'"></span>
                    </div>
                </div>
            </button>
        </template>
    </div>

    <p x-show="errorMsg" style="display: none;"
       class="text-[11px] font-semibold text-rose-600"
       x-text="errorMsg"></p>

    <div class="flex items-center justify-between gap-2 pt-1 text-[11px] text-slate-500 flex-wrap">
        <span class="font-medium" x-text="summaryText()"></span>

        <div class="flex items-center gap-3">
            <button type="button"
                    x-show="poll.total_votes > 0"
                    style="display: none;"
                    @click="openVoters()"
                    class="font-semibold text-blue-600 hover:text-blue-700 hover:underline cursor-pointer">
                Lihat pemilih
            </button>

            <button type="button"
                    x-show="poll.can_manage && !poll.is_expired"
                    style="display: none;"
                    :disabled="togglingClose"
                    @click="toggleClose()"
                    class="font-semibold text-slate-600 hover:text-slate-900 hover:underline cursor-pointer disabled:opacity-50"
                    x-text="poll.manually_closed ? 'Buka polling' : 'Tutup polling'"></button>
        </div>
    </div>

    <div x-show="votersModalOpen"
         x-transition.opacity
         class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
         style="display: none;">
        <div @click.away="votersModalOpen = false"
             class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-100 max-h-[80vh] flex flex-col">
            <div class="flex items-start justify-between gap-3 pb-3 border-b border-slate-100">
                <div class="min-w-0">
                    <p class="text-[11px] font-bold text-blue-600 uppercase tracking-wider">Detail Suara Polling</p>
                    <h3 class="text-sm font-extrabold text-slate-900 mt-0.5 break-words" x-text="poll.question"></h3>
                    <div class="flex items-center gap-2 mt-1.5 flex-wrap">
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-600"
                              x-text="poll.allow_multiple ? 'Mode: Boleh pilih beberapa' : 'Mode: Pilih satu'"></span>
                        <span class="text-[11px] font-medium text-slate-500" x-text="summaryText()"></span>
                    </div>
                </div>
                <button type="button"
                        @click="votersModalOpen = false"
                        aria-label="Tutup modal pemilih"
                        class="w-7 h-7 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center shrink-0 cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M6 6l12 12M18 6L6 18" stroke-width="2" stroke-linecap="round"></path>
                    </svg>
                </button>
            </div>

            <div class="mt-4 overflow-y-auto space-y-4 pr-1 flex-1">
                <div x-show="loadingVoters" class="py-8 text-center text-xs text-slate-400">
                    Memuat daftar pemilih...
                </div>

                <template x-if="!loadingVoters">
                    <div class="space-y-3">
                        <template x-for="(opt, idx) in votersOptions" :key="opt.id">
                            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-2.5">
                                <div class="flex items-center justify-between gap-2 flex-wrap">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <span class="px-2 py-0.5 rounded-md border text-[10px] font-bold shrink-0"
                                              :class="optionBadgeClass(idx)"
                                              x-text="'Opsi ' + (opt.option_number || (idx + 1))"></span>
                                        <span class="text-xs font-bold text-slate-900 break-words" x-text="opt.option_text"></span>
                                        <span x-show="opt.selected"
                                              class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-blue-600 text-white shrink-0">
                                            Pilihanmu
                                        </span>
                                    </div>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-white border border-slate-200 text-slate-700 shrink-0"
                                          x-text="opt.votes_count + ' suara · ' + opt.percentage + '%'"></span>
                                </div>

                                <div class="w-full h-1.5 rounded-full bg-slate-200/80 overflow-hidden">
                                    <div class="h-full rounded-full transition-all duration-300"
                                         :class="optionBarClass(idx)"
                                         :style="'width: ' + opt.percentage + '%'"></div>
                                </div>

                                <template x-if="(opt.voters || []).length === 0">
                                    <p class="text-[11px] text-slate-400">Belum ada pemilih untuk opsi ini.</p>
                                </template>

                                <div class="space-y-1.5">
                                    <template x-for="voter in (opt.voters || [])" :key="opt.id + '-' + voter.id">
                                        <div class="flex items-center gap-2 text-xs text-slate-700">
                                            <span class="w-6 h-6 rounded-full bg-blue-100 text-blue-700 text-[10px] font-bold flex items-center justify-center overflow-hidden shrink-0">
                                                <template x-if="voter.avatar_url">
                                                    <img :src="voter.avatar_url" :alt="voter.name" class="w-full h-full object-cover">
                                                </template>
                                                <template x-if="!voter.avatar_url">
                                                    <span x-text="(voter.name || 'U').slice(0, 2).toUpperCase()"></span>
                                                </template>
                                            </span>
                                            <span class="font-semibold truncate" x-text="voter.name"></span>
                                            <span x-show="voter.username" class="text-[11px] text-slate-400 truncate" x-text="'@' + voter.username"></span>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>
@endif
