<x-app-layout>
    <x-slot name="sidebar">
        <div class="space-y-4">
            <div class="bg-white rounded-3xl p-5 border border-slate-100 shadow-xs">
                <div class="flex items-center justify-between mb-2">
                    <h4 class="text-sm font-bold text-slate-800">Tentang komunitas</h4>
                    @if($community->is_private)
                        <span
                            class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                            <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                            </svg>
                            Privat
                        </span>
                    @endif
                </div>
                @if($canViewContent)
                <p class="text-xs text-slate-600 leading-relaxed">
                    @if(is_array($about))
                        {{ $about['content'] ?? $about['description'] ?? $community->description ?? 'Belum ada deskripsi untuk komunitas ini.' }}
                    @else
                        {{ $about ?? $community->description ?? 'Belum ada deskripsi untuk komunitas ini.' }}
                    @endif
                </p>

                @if(is_array($about) && (!empty($about['website']) || !empty($about['discord']) || !empty($about['github'])))
                    <div class="flex items-center gap-2 mt-3 pt-3 border-t border-slate-100 flex-wrap">
                        @if(!empty($about['website']))
                            <a href="{{ $about['website'] }}" target="_blank" rel="noopener noreferrer"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-50 hover:bg-slate-100 text-[11px] font-semibold text-slate-700 transition">
                                <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9" />
                                </svg>
                                <span>Website</span>
                            </a>
                        @endif
                        @if(!empty($about['discord']))
                            <a href="{{ $about['discord'] }}" target="_blank" rel="noopener noreferrer"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-[11px] font-semibold text-indigo-700 transition">
                                <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M8 10h.01M12 10h.01M16 10h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                                </svg>
                                <span>Discord</span>
                            </a>
                        @endif
                        @if(!empty($about['github']))
                            <a href="{{ $about['github'] }}" target="_blank" rel="noopener noreferrer"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-[11px] font-semibold text-slate-800 transition">
                                <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
                                </svg>
                                <span>Medsos</span>
                            </a>
                        @endif
                    </div>
                @endif

                <div class="mt-3.5 pt-3 border-t border-slate-100 text-[11px] text-slate-500 space-y-1.5">
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400">Pembuat:</span>
                        <span
                            class="font-semibold text-slate-700">{{ $community->creator ? $community->creator->name : 'Administrator' }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400">Dibuat:</span>
                        <span
                            class="font-semibold text-slate-700">{{ $community->created_at ? $community->created_at->format('d M Y') : '-' }}</span>
                    </div>
                </div>
                @else
                <p class="text-xs text-slate-500 leading-relaxed">
                    Komunitas ini bersifat privat. Detail informasi, aturan, dan daftar pengelola hanya terlihat oleh anggota terdaftar.
                </p>
                @endif
            </div>

            @if($canViewContent)
                @can('manageInvites', $community)
                    <div class="bg-white rounded-3xl p-5 border border-slate-100 shadow-xs space-y-3"
                        x-data="{ copied: false }">
                        <div class="flex items-center justify-between gap-2">
                            <h4 class="text-sm font-bold text-slate-800">
                                {{ $community->is_private ? 'Undangan Privat' : 'Tautan Undangan' }}
                            </h4>
                            <a href="{{ route('communities.edit', $community->name) }}#invite-section"
                                class="text-[11px] font-semibold text-blue-600 hover:underline">
                                Kelola
                            </a>
                        </div>

                        @if($community->isClosed())
                            <p class="text-[11px] text-rose-600 leading-relaxed">
                                Komunitas sedang ditutup sehingga pembuatan link undangan dinonaktifkan sementara.
                            </p>
                        @elseif($activeInvite)
                            <p class="text-[11px] text-slate-500 leading-relaxed">
                                {{ $community->is_private
                                    ? 'Bagikan tautan khusus ini agar pengguna dapat bergabung ke komunitas privat.'
                                    : 'Bagikan tautan undangan ini untuk mengajak pengguna bergabung ke komunitas.' }}
                            </p>
                            <div class="flex items-center gap-2">
                                <input type="text" readonly value="{{ $activeInvite->url }}"
                                    class="flex-1 min-w-0 px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-[11px] text-slate-600 font-mono truncate focus:outline-none">
                                <button type="button"
                                    @click="navigator.clipboard.writeText('{{ $activeInvite->url }}'); copied = true; setTimeout(() => copied = false, 2000)"
                                    class="px-3 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-semibold text-[11px] transition shrink-0 cursor-pointer">
                                    <span x-text="copied ? 'Tersalin!' : 'Salin'">Salin</span>
                                </button>
                            </div>
                            <p class="text-[10px] text-slate-400">
                                {{ $activeInvite->expires_at ? 'Berlaku s.d. ' . $activeInvite->expires_at->format('d M Y, H:i') : 'Tanpa batas waktu' }}
                                @if($activeInvite->max_uses)
                                    · {{ $activeInvite->uses_count }}/{{ $activeInvite->max_uses }} dipakai
                                @endif
                            </p>
                        @else
                            <p class="text-[11px] text-slate-500 leading-relaxed">
                                Belum ada tautan undangan aktif. Buat tautan berdurasi 7 hari untuk mengundang anggota baru.
                            </p>
                            <form action="{{ route('communities.invites.store', $community->name) }}" method="POST">
                                @csrf
                                <input type="hidden" name="expiry" value="7d">
                                <button type="submit"
                                    class="w-full py-2 px-3.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs transition cursor-pointer">
                                    Buat Link Undangan (7 Hari)
                                </button>
                            </form>
                        @endif
                    </div>
                @endcan
            @endif

            @if($canViewContent)
            <div class="bg-white rounded-3xl p-5 border border-slate-100 shadow-xs">
                <div class="flex items-center justify-between mb-3">
                    <h4 class="text-sm font-bold text-slate-800">Aturan</h4>
                    @can('manageRules', $community)
                        <a href="{{ route('communities.edit', $community->name) }}?tab=aturan"
                            class="text-[11px] font-semibold text-blue-600 hover:underline">
                            Kelola
                        </a>
                    @endcan
                </div>

                <div class="space-y-3 text-xs">
                    @forelse($rules as $index => $rule)
                        @php
                            $colorStyles = [
                                ['bg' => 'bg-blue-50', 'text' => 'text-blue-600'],
                                ['bg' => 'bg-emerald-50', 'text' => 'text-emerald-600'],
                                ['bg' => 'bg-amber-50', 'text' => 'text-amber-600'],
                                ['bg' => 'bg-purple-50', 'text' => 'text-purple-600'],
                            ];
                            $color = $colorStyles[$index % count($colorStyles)];
                            $title = is_array($rule) ? ($rule['title'] ?? '') : $rule;
                            $desc = is_array($rule) ? ($rule['description'] ?? null) : null;
                        @endphp
                        <div class="flex items-start gap-2.5">
                            <span
                                class="w-5 h-5 rounded-full {{ $color['bg'] }} {{ $color['text'] }} font-bold text-[11px] flex items-center justify-center shrink-0 mt-0.5">
                                {{ $index + 1 }}
                            </span>
                            <div>
                                <p class="font-bold text-slate-800">{{ $title }}</p>
                                @if($desc)
                                    <p class="text-[11px] text-slate-500 mt-0.5 leading-snug">{{ $desc }}</p>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="text-xs text-slate-400">Belum ada aturan khusus.</p>
                    @endforelse
                </div>
            </div>

            <div class="bg-white rounded-3xl p-5 border border-slate-100 shadow-xs">
                <div class="flex items-center justify-between mb-3">
                    <h4 class="text-sm font-bold text-slate-800">Moderator ({{ $moderators->count() }})</h4>
                    @can('assignModerator', $community)
                        <a href="{{ route('communities.edit', $community->name) }}?tab=moderator"
                            class="text-[11px] font-semibold text-blue-600 hover:underline">
                            Kelola
                        </a>
                    @endcan
                </div>

                <div class="space-y-3">
                    @forelse($moderators as $mod)
                        <div class="flex items-center gap-2.5">
                            <x-user-avatar
                                :user="$mod"
                                size="w-7 h-7"
                                shape="rounded-full"
                                fallbackClass="bg-purple-100 text-purple-700 text-[11px]"
                            />
                            <div class="text-xs min-w-0">
                                <p class="font-bold text-slate-800 truncate">{{ $mod->name }}</p>
                                <p class="text-[10px] text-slate-400 truncate">
                                    {{ '@' . ($mod->username ?? Str::slug($mod->name, '')) }}
                                </p>
                            </div>
                        </div>
                    @empty
                        <p class="text-xs text-slate-400">Belum ada moderator.</p>
                    @endforelse
                </div>
            </div>
            @endif
        </div>
    </x-slot>

    <div x-data="{ currentTab: new URLSearchParams(window.location.search).get('tab') || 'diskusi' }" class="space-y-4">

        <div class="bg-white rounded-3xl border border-slate-100 shadow-xs overflow-hidden">
            <div
                class="h-44 bg-gradient-to-r from-blue-50 via-indigo-50/50 to-blue-100/60 relative overflow-hidden flex items-center justify-end px-12">
                @if($canViewContent && $community->banner_url)
                    <img src="{{ $community->banner_url }}" alt="Banner" onerror="this.style.display='none'"
                        class="absolute inset-0 w-full h-full object-cover">
                @else
                    <div class="w-40 h-40 rounded-full bg-purple-200/40 blur-2xl absolute -right-6 -bottom-6"></div>
                    <div class="w-32 h-32 rounded-full bg-blue-200/40 blur-xl absolute right-16 top-2"></div>
                @endif
            </div>

            <div class="px-6 pb-6 pt-0 relative z-10">
                <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
                    <div>
                        <div
                            class="relative z-10 w-16 h-16 rounded-2xl bg-blue-100 text-blue-700 font-black text-lg flex items-center justify-center -mt-8 border-4 border-white shadow-md overflow-hidden">
                            @if($canViewContent && $community->avatar_url)
                                <img src="{{ $community->avatar_url }}" alt="{{ $community->name }}"
                                    class="w-full h-full object-cover">
                            @else
                                {{ strtoupper(substr($community->name, 0, 2)) }}
                            @endif
                        </div>

                        <h1 class="text-2xl font-black text-slate-900 mt-3 tracking-tight">
                            c/{{ $community->name }}
                        </h1>

                        <div class="flex items-center gap-2 mt-2 flex-wrap">
                            <span class="px-3 py-1 rounded-full text-xs font-semibold bg-blue-50 text-blue-600">
                                {{ number_format($community->members_count ?? $members->count()) }} anggota
                            </span>
                            <span class="px-3 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-600">
                                {{ $posts->total() }} diskusi
                            </span>
                            @if($community->is_private)
                                <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                    </svg>
                                    Privat
                                </span>
                            @endif

                            @if($community->isClosed())
                                <span class="px-3 py-1 rounded-full text-xs font-semibold bg-rose-50 text-rose-600 border border-rose-200">
                                    Ditutup
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="flex items-center gap-2 shrink-0 flex-wrap">
                        <button type="button"
                            @click="navigator.clipboard.writeText(window.location.href); alert('Tautan komunitas berhasil disalin!')"
                            class="px-4 py-2 rounded-full border border-slate-200 text-slate-700 hover:bg-slate-50 font-semibold text-xs transition cursor-pointer">
                            Bagikan
                        </button>

                        @auth
                            @if(Auth::id() !== $community->created_by)
                                <button type="button"
                                    @click="$dispatch('open-report', { type: 'community', id: {{ $community->id }}, label: @js('c/' . $community->name) })"
                                    class="px-3.5 py-2 rounded-full border border-slate-200 text-slate-600 hover:text-rose-600 hover:border-rose-200 hover:bg-rose-50 font-semibold text-xs transition cursor-pointer">
                                    Laporkan
                                </button>
                            @endif

                            @if(Auth::user()->can('manageRules', $community))
                                <div class="inline-flex items-center rounded-full border border-slate-200 bg-white shadow-2xs overflow-hidden divide-x divide-slate-200">
                                    <a href="{{ route('communities.moderation.index', $community->name) }}"
                                        class="px-3.5 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs inline-flex items-center gap-1.5 transition">
                                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z">
                                            </path>
                                        </svg>
                                        <span>Moderasi</span>
                                        @if(($openModerationCount ?? 0) > 0)
                                            <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold leading-none bg-white text-blue-700">
                                                {{ $openModerationCount }}
                                            </span>
                                        @endif
                                    </a>
                                    <a href="{{ route('communities.edit', $community->name) }}"
                                        class="px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs inline-flex items-center gap-1.5 transition">
                                        <svg class="w-3.5 h-3.5 shrink-0 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                                            <circle cx="12" cy="12" r="3" stroke-width="2" />
                                        </svg>
                                        <span>Atur</span>
                                    </a>
                                </div>
                            @elseif($isMember)
                                <form action="{{ route('communities.leave', $community->name) }}" method="POST"
                                    onsubmit="return confirm('Yakin ingin keluar dari komunitas ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                        class="px-5 py-2 rounded-full border border-slate-200 hover:border-rose-200 hover:bg-rose-50 text-slate-700 hover:text-rose-600 font-semibold text-xs shadow-xs transition cursor-pointer inline-flex items-center gap-1.5">
                                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                            <path d="m5 12 4 4L19 6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"></path>
                                        </svg>
                                        Tergabung
                                    </button>
                                </form>
                            @elseif(! $community->is_private)
                                <form action="{{ route('communities.join', $community->name) }}" method="POST">
                                    @csrf
                                    <button type="submit"
                                        class="px-5 py-2 rounded-full bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs shadow-xs transition cursor-pointer">
                                        Gabung
                                    </button>
                                </form>
                            @else
                                <span class="px-3.5 py-2 rounded-full bg-amber-50 text-amber-700 border border-amber-200 font-semibold text-xs">
                                    Khusus Undangan
                                </span>
                            @endif
                        @else
                            @if(! $community->is_private)
                                <button type="button" @click="authModal = 'login'"
                                    class="px-5 py-2 rounded-full bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs shadow-xs transition cursor-pointer">
                                    Gabung
                                </button>
                            @endif
                        @endauth
                    </div>
                </div>

                <div
                    class="flex items-center gap-2 mt-5 pt-4 border-t border-slate-100 text-xs font-semibold select-none">
                    <button type="button" @click="currentTab = 'diskusi'"
                        :class="currentTab === 'diskusi' ? 'bg-slate-900 text-white shadow-xs' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                        class="px-4 py-1.5 rounded-full transition-all cursor-pointer">
                        Diskusi ({{ $posts->total() }})
                    </button>
                    <button type="button" @click="currentTab = 'tentang'"
                        :class="currentTab === 'tentang' ? 'bg-slate-900 text-white shadow-xs' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                        class="px-4 py-1.5 rounded-full transition-all cursor-pointer">
                        Tentang
                    </button>
                    <button type="button" @click="currentTab = 'anggota'"
                        :class="currentTab === 'anggota' ? 'bg-slate-900 text-white shadow-xs' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                        class="px-4 py-1.5 rounded-full transition-all cursor-pointer">
                        Anggota ({{ $community->members_count ?? $members->count() }})
                    </button>
                </div>
            </div>
        </div>

        @if(session('success'))
            <div class="p-3.5 bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs rounded-2xl flex items-center gap-2 shadow-2xs">
                <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                </svg>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        @if(session('error'))
            <div class="p-3.5 bg-rose-50 border border-rose-200 text-rose-800 text-xs rounded-2xl flex items-center gap-2 shadow-2xs">
                <span>{{ session('error') }}</span>
            </div>
        @endif

        @if($community->isClosed())
            <div class="bg-rose-50 border border-rose-200 rounded-2xl p-4 flex items-center gap-3 text-xs text-rose-800 font-medium shadow-2xs">
                <svg class="w-4 h-4 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                </svg>
                <span>Komunitas ini sedang ditutup oleh Administrator. Diskusi baru dan komentar dinonaktifkan sementara.</span>
            </div>
        @endif

        @auth
            @can('manageRules', $community)
                <div
                    class="bg-purple-50/70 border border-purple-200/80 rounded-2xl p-3.5 flex items-center gap-2.5 text-xs text-purple-800 font-medium shadow-2xs">
                    <svg class="w-4 h-4 text-purple-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z">
                        </path>
                    </svg>
                    @can('update', $community)
                        <span>Kamu pengelola komunitas ini. Pantau laporan di tombol Moderasi, atau kelola informasi, aturan, dan moderator di Atur.</span>
                    @else
                        <span>Kamu moderator di komunitas ini. Pantau laporan di tombol Moderasi, atau kelola informasi &amp; aturan komunitas di Atur.</span>
                    @endcan
                </div>
            @endcan
        @endauth

        <div x-show="currentTab === 'diskusi'" class="space-y-4">
            @if($canViewContent)
                @auth
                    @if($isMember && !$community->isClosed())
                        <div class="bg-white rounded-3xl p-4 border border-slate-100 shadow-xs flex items-center gap-3">
                            <x-user-avatar
                                :user="Auth::user()"
                                size="w-8 h-8"
                                shape="rounded-xl"
                                fallbackClass="bg-blue-100 text-blue-700 text-xs"
                            />
                            <button type="button" @click="$dispatch('open-create-post', { communityId: '{{ $community->id }}' })"
                                class="flex-1 bg-slate-50 hover:bg-slate-100 text-left text-xs text-slate-400 px-4 py-2.5 rounded-xl border border-slate-200 transition-colors cursor-pointer">
                                Mulai obrolan di c/{{ $community->name }}...
                            </button>
                            <button type="button" @click="$dispatch('open-create-post', { communityId: '{{ $community->id }}' })"
                                class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs rounded-xl shadow-xs transition-colors cursor-pointer flex items-center gap-1.5 shrink-0">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                                </svg>
                                <span>Buat Post</span>
                            </button>
                        </div>
                    @endif
                @endauth

                @forelse($posts as $post)
                    <article
                        class="bg-white rounded-3xl p-5 border border-slate-100 shadow-xs hover:border-slate-200 transition-all">
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center gap-2">
                                <x-user-avatar
                                    :user="$post->user"
                                    size="w-6 h-6"
                                    shape="rounded-full"
                                    fallbackClass="bg-slate-100 text-slate-600 text-[10px]"
                                />
                                <span class="text-xs font-bold text-slate-800">{{ $post->user->name }}</span>
                                @if($post->user->isAdmin())
                                    <span
                                        class="text-[10px] font-bold text-amber-700 bg-amber-50 px-2 py-0.5 rounded-md border border-amber-200">Admin</span>
                                @elseif(in_array((int) $post->user_id, $moderatorIds ?? [], true) || (int) $post->user_id === (int) $community->created_by)
                                    <span
                                        class="text-[10px] font-bold text-purple-700 bg-purple-50 px-2 py-0.5 rounded-md border border-purple-200">Moderator</span>
                                @endif
                                <span class="text-[11px] text-slate-400">· {{ $post->created_at->diffForHumans() }}</span>
                            </div>
                        </div>

                        <h2 class="text-base font-bold text-slate-900 mb-1.5">
                            <a href="{{ route('posts.show', $post) }}" class="hover:text-blue-600 transition-colors">
                                {{ $post->title }}
                            </a>
                        </h2>
                        <p class="text-xs text-slate-600 leading-relaxed mb-3 line-clamp-3">{{ $post->content }}</p>

                        <x-post-image :post="$post" />
                        <x-post-video :post="$post" />

                        <x-poll-card :post="$post" />

                        @php
                            $userVoteOnPost = auth()->check()
                                ? $post->votes->where('user_id', auth()->id())->first()?->vote_type
                                : null;
                        @endphp
                        <div class="flex items-center gap-4 pt-3 border-t border-slate-100 text-xs text-slate-500 font-medium">
                            <x-vote-button
                                :post-id="$post->id"
                                :score="$post->score"
                                :user-vote="$userVoteOnPost"
                            />
                            <a href="{{ route('posts.show', $post) }}"
                                class="hover:text-blue-600 transition-colors flex items-center gap-1.5">
                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                        d="M8 10h.01M12 10h.01M16 10h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                                </svg>
                                <span>{{ $post->comments_count ?? $post->comments->count() }} Balasan</span>
                            </a>
                            @auth
                                @if(auth()->id() !== $post->user_id)
                                    <button type="button"
                                        @click="$dispatch('open-report', { type: 'post', id: {{ $post->id }}, label: @js(\Illuminate\Support\Str::limit($post->title, 50)) })"
                                        class="ml-auto text-slate-400 hover:text-rose-600 transition-colors cursor-pointer">
                                        Laporkan
                                    </button>
                                @endif
                                @can('moderate', $post)
                                    <form method="POST" action="{{ route('posts.toggle-hide', $post) }}" class="{{ auth()->id() === $post->user_id ? 'ml-auto' : '' }}">
                                        @csrf
                                        <button type="submit"
                                            class="text-amber-600 hover:text-amber-700 font-semibold transition-colors cursor-pointer">
                                            {{ $post->isHidden() ? 'Tampilkan' : 'Sembunyikan' }}
                                        </button>
                                    </form>
                                @endcan
                            @endauth
                        </div>
                    </article>
                @empty
                    <div class="bg-white rounded-3xl p-12 text-center border border-slate-100 shadow-xs">
                        <div
                            class="w-12 h-12 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center mx-auto mb-3">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                    d="M8 10h.01M12 10h.01M16 10h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                            </svg>
                        </div>
                        <h3 class="text-sm font-bold text-slate-800">Belum ada diskusi</h3>
                        <p class="text-xs text-slate-500 mt-1">Jadilah yang pertama memulai obrolan di c/{{ $community->name }}!
                        </p>

                        @auth
                            @if($isMember && !$community->isClosed())
                                <div class="mt-4">
                                    <button type="button"
                                        @click="$dispatch('open-create-post', { communityId: '{{ $community->id }}' })"
                                        class="inline-flex items-center gap-1.5 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs rounded-xl shadow-xs transition cursor-pointer">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4">
                                            </path>
                                        </svg>
                                        <span>Buat Post Sekarang</span>
                                    </button>
                                </div>
                            @endif
                        @endauth
                    </div>
                @endforelse

                <div>
                    {{ $posts->links() }}
                </div>
            @else
                <div class="bg-white rounded-3xl p-10 sm:p-14 border border-slate-200/80 shadow-xs text-center space-y-4">
                    <div class="w-16 h-16 rounded-3xl bg-amber-50 text-amber-600 border border-amber-200 flex items-center justify-center mx-auto shadow-2xs">
                        <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Komunitas Ini Bersifat Privat</h3>
                        <p class="text-xs text-slate-500 max-w-md mx-auto mt-1.5 leading-relaxed">
                            Diskusi dan postingan di dalam <strong>c/{{ $community->name }}</strong> hanya dapat diakses oleh anggota terdaftar.
                        </p>
                    </div>

                    <div class="pt-2">
                        @guest
                            <a href="{{ route('login') }}"
                               class="inline-flex items-center gap-2 px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs rounded-full shadow-xs transition">
                                Masuk untuk Mengakses
                            </a>
                        @else
                            <div class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-amber-50 text-amber-700 border border-amber-200 text-xs font-semibold">
                                <span>Akses Terbatas · Gunakan tautan undangan khusus dari pengelola komunitas untuk bergabung</span>
                            </div>
                        @endguest
                    </div>
                </div>
            @endif
        </div>

        <div x-show="currentTab === 'tentang'" style="display: none;" class="space-y-4">
            @if($canViewContent)
            <div class="bg-white rounded-3xl p-6 sm:p-7 border border-slate-100 shadow-xs space-y-6">
                <div>
                    <h3 class="text-sm font-bold text-slate-900 mb-2">Tentang c/{{ $community->name }}</h3>
                    <p class="text-xs text-slate-600 leading-relaxed whitespace-pre-line">
                        @if(is_array($about))
                            {{ $about['content'] ?? $about['description'] ?? $community->description ?? 'Komunitas ini belum memiliki penjelasan detail.' }}
                        @else
                            {{ $about ?? $community->description ?? 'Komunitas ini belum memiliki penjelasan detail.' }}
                        @endif
                    </p>
                </div>

                @if(is_array($about) && !empty($about['guidelines']))
                    <div class="pt-5 border-t border-slate-100">
                        <h3 class="text-sm font-bold text-slate-900 mb-2">Pedoman & Nilai Komunitas</h3>
                        <div
                            class="p-4 rounded-2xl bg-slate-50 border border-slate-100 text-xs text-slate-600 leading-relaxed whitespace-pre-line">
                            {{ $about['guidelines'] }}
                        </div>
                    </div>
                @endif

                @if(is_array($about) && (!empty($about['website']) || !empty($about['discord']) || !empty($about['github'])))
                    <div class="pt-5 border-t border-slate-100">
                        <h3 class="text-sm font-bold text-slate-900 mb-3">Tautan Resmi & Komunitas</h3>
                        <div class="flex items-center gap-3 flex-wrap">
                            @if(!empty($about['website']))
                                <a href="{{ $about['website'] }}" target="_blank" rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-blue-50 hover:bg-blue-100 text-blue-700 font-semibold text-xs transition">
                                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9" />
                                    </svg>
                                    <span>Website Resmi</span>
                                </a>
                            @endif
                            @if(!empty($about['discord']))
                                <a href="{{ $about['discord'] }}" target="_blank" rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-semibold text-xs transition">
                                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M8 10h.01M12 10h.01M16 10h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                                    </svg>
                                    <span>Server Discord</span>
                                </a>
                            @endif
                            @if(!empty($about['github']))
                                <a href="{{ $about['github'] }}" target="_blank" rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 font-semibold text-xs transition">
                                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
                                    </svg>
                                    <span>GitHub / Medsos</span>
                                </a>
                            @endif
                        </div>
                    </div>
                @endif

                <div class="pt-5 border-t border-slate-100">
                    <h3 class="text-sm font-bold text-slate-900 mb-3">Aturan Komunitas ({{ count($rules) }})</h3>
                    @if(count($rules) > 0)
                        <div class="space-y-3">
                            @foreach($rules as $idx => $r)
                                @php
                                    $title = is_array($r) ? ($r['title'] ?? '') : $r;
                                    $desc = is_array($r) ? ($r['description'] ?? null) : null;
                                @endphp
                                <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-100/80">
                                    <div class="flex items-start gap-3">
                                        <span
                                            class="w-6 h-6 rounded-full bg-blue-100 text-blue-700 font-bold text-xs flex items-center justify-center shrink-0">
                                            {{ $idx + 1 }}
                                        </span>
                                        <div>
                                            <h4 class="text-xs font-bold text-slate-800">{{ $title }}</h4>
                                            @if($desc)
                                                <p class="text-xs text-slate-500 mt-1 leading-relaxed">{{ $desc }}</p>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="text-xs text-slate-400">Komunitas ini belum menambahkan aturan khusus.</p>
                    @endif
                </div>

                <div class="pt-5 border-t border-slate-100 grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="p-4 rounded-2xl bg-blue-50/60 border border-blue-100">
                        <p class="text-[11px] text-blue-600 font-semibold">Total Anggota</p>
                        <p class="text-lg font-black text-blue-900 mt-1">
                            {{ number_format($community->members_count ?? $members->count()) }}
                        </p>
                    </div>
                    <div class="p-4 rounded-2xl bg-emerald-50/60 border border-emerald-100">
                        <p class="text-[11px] text-emerald-600 font-semibold">Diskusi Diterbitkan</p>
                        <p class="text-lg font-black text-emerald-900 mt-1">{{ number_format($posts->total()) }}</p>
                    </div>
                    <div class="p-4 rounded-2xl bg-purple-50/60 border border-purple-100">
                        <p class="text-[11px] text-purple-600 font-semibold">Moderator Aktif</p>
                        <p class="text-lg font-black text-purple-900 mt-1">{{ number_format($moderators->count()) }}</p>
                    </div>
                </div>
            </div>
            @else
            <div class="bg-white rounded-3xl p-10 border border-slate-200/80 shadow-xs text-center space-y-2">
                <div class="w-11 h-11 rounded-2xl bg-amber-50 text-amber-600 flex items-center justify-center mx-auto">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                    </svg>
                </div>
                <h3 class="text-sm font-bold text-slate-900">Informasi Terbatas</h3>
                <p class="text-xs text-slate-500">Hanya anggota komunitas privat ini yang dapat melihat informasi detail dan aturan.</p>
            </div>
            @endif
        </div>

        <div x-show="currentTab === 'anggota'" style="display: none;" class="space-y-4">
            @if($canViewContent)
            <div class="bg-white rounded-3xl p-6 sm:p-7 border border-slate-100 shadow-xs">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900">Daftar Anggota</h3>
                        <p class="text-xs text-slate-500 mt-0.5">Semua pengguna yang telah bergabung di komunitas
                            c/{{ $community->name }}.</p>
                    </div>
                    <span class="px-3 py-1 rounded-full text-xs font-semibold bg-blue-50 text-blue-600">
                        {{ number_format($community->members_count ?? $members->count()) }} Anggota
                    </span>
                </div>

                <div class="divide-y divide-slate-100">
                    @forelse($members as $member)
                        @php
                            $initial = strtoupper(substr($member->name, 0, 2));
                            $isMemberOwner = (int) $member->id === (int) $community->created_by || ($member->pivot && $member->pivot->role === 'admin');
                            $isMemberMod = $isMemberOwner || in_array((int) $member->id, $moderatorIds ?? [], true) || ($member->pivot && $member->pivot->role === 'moderator');

                            if ($isMemberOwner) {
                                $avatarBg = 'bg-amber-100 text-amber-800';
                                $roleBadge = 'bg-amber-50 text-amber-700 border border-amber-200';
                                $roleName = 'Pembuat Komunitas';
                            } elseif ($isMemberMod) {
                                $avatarBg = 'bg-purple-100 text-purple-700';
                                $roleBadge = 'bg-purple-50 text-purple-700 border border-purple-200';
                                $roleName = 'Moderator';
                            } else {
                                $avatarBg = 'bg-blue-100 text-blue-700';
                                $roleBadge = 'bg-slate-100 text-slate-600';
                                $roleName = 'Anggota';
                            }
                        @endphp
                        <div class="py-3.5 flex items-center justify-between gap-3">
                            <div class="flex items-center gap-3 min-w-0">
                                <div
                                    class="w-9 h-9 rounded-full {{ $avatarBg }} font-bold text-xs flex items-center justify-center shrink-0">
                                    {{ $initial }}
                                </div>
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5">
                                        <p class="text-xs font-bold text-slate-800 truncate">{{ $member->name }}</p>
                                        @if($isMemberOwner)
                                            <span
                                                class="px-2 py-0.5 rounded-md text-[9px] font-bold bg-amber-50 text-amber-700 border border-amber-200 shrink-0">Owner</span>
                                        @elseif($isMemberMod)
                                            <span
                                                class="px-2 py-0.5 rounded-md text-[9px] font-bold bg-purple-50 text-purple-700 border border-purple-200 shrink-0">Mod</span>
                                        @endif
                                    </div>
                                    <p class="text-[10px] text-slate-400 truncate">
                                        {{ '@' . ($member->username ?? Str::slug($member->name, '')) }}
                                    </p>
                                </div>
                            </div>

                            <div class="flex items-center gap-3 shrink-0">
                                <span class="text-[10px] text-slate-400 hidden sm:inline">
                                    {{ $member->pivot && $member->pivot->created_at ? 'Bergabung ' . $member->pivot->created_at->diffForHumans() : '' }}
                                </span>
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-semibold {{ $roleBadge }}">
                                    {{ $roleName }}
                                </span>
                            </div>
                        </div>
                    @empty
                        <div class="py-10 text-center text-slate-400 text-xs">
                            Belum ada anggota yang bergabung.
                        </div>
                    @endforelse
                </div>

                @if(method_exists($members, 'hasPages') && $members->hasPages())
                    <div class="mt-4 pt-4 border-t border-slate-100">
                        {{ $members->links() }}
                    </div>
                @endif
            </div>
            @else
            <div class="bg-white rounded-3xl p-10 border border-slate-200/80 shadow-xs text-center space-y-2">
                <div class="w-11 h-11 rounded-2xl bg-amber-50 text-amber-600 flex items-center justify-center mx-auto">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                    </svg>
                </div>
                <h3 class="text-sm font-bold text-slate-900">Daftar Anggota Terbatas</h3>
                <p class="text-xs text-slate-500">Hanya anggota komunitas privat ini yang dapat melihat daftar anggota.</p>
            </div>
            @endif
        </div>

    </div>
</x-app-layout>