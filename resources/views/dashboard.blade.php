<x-app-layout>

    <div class="space-y-4">

        <div class="bg-white rounded-2xl p-4 border border-slate-200 shadow-2xs">
            <div class="flex items-center gap-3">
                @php
                    $initials = strtoupper(substr(Auth::user()->name ?? 'U', 0, 2));
                @endphp
                <div class="w-8 h-8 rounded-xl bg-blue-100 text-blue-700 flex items-center justify-center font-bold text-xs shrink-0 overflow-hidden">
                    @if(Auth::user()->avatar_url)
                        <img src="{{ Auth::user()->avatar_url }}" alt="{{ Auth::user()->name }}" class="w-full h-full object-cover" onerror="this.style.display='none'; this.nextElementSibling.style.display='inline';">
                        <span style="display: none;">{{ $initials }}</span>
                    @else
                        <span>{{ $initials }}</span>
                    @endif
                </div>
                <button type="button"
                    @click="$dispatch('open-create-post', { withPoll: false })"
                    class="flex-1 bg-slate-50 hover:bg-slate-100 text-left text-xs text-slate-400 px-4 py-2.5 rounded-xl border border-slate-200 transition-colors cursor-pointer">
                    Apa yang ingin kamu diskusikan hari ini?
                </button>
                <button type="button"
                    @click="$dispatch('open-create-post', { withPoll: true })"
                    class="px-3.5 py-2.5 rounded-xl bg-blue-50 hover:bg-blue-100 text-blue-700 font-semibold text-xs inline-flex items-center gap-1.5 border border-blue-200/70 transition-colors cursor-pointer shrink-0">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                    </svg>
                    <span>Polling</span>
                </button>
            </div>
        </div>

        <x-feed-sorter :current-tab="$tab ?? null" />

        @forelse($posts as $post)
            <x-post-card :post="$post" />
        @empty
            <div data-feed-empty class="bg-white rounded-2xl p-8 text-center text-slate-400 text-sm">
                {{ ($tab ?? null) === 'polling' ? 'Belum ada postingan dengan polling.' : 'Belum ada postingan dalam komunitas.' }}
            </div>
        @endforelse

    </div>
</x-app-layout>
