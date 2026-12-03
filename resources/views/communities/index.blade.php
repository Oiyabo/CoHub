<x-app-layout>
    <x-slot name="sidebar">
        <!-- SIDEBAR KHUSUS JELAJAHI KOMUNITAS (Sesuai Gambar) -->
        <div class="space-y-5">
            <!-- 1. Blue CTA Card -->
            <div class="bg-gradient-to-br from-blue-600 to-indigo-600 rounded-3xl p-6 text-white shadow-sm">
                <h3 class="text-base font-bold">Punya topik sendiri?</h3>
                <p class="text-xs text-blue-100 mt-1.5 leading-relaxed">
                    Buat komunitasmu dan angkat moderator pilihanmu.
                </p>
                <button type="button" @click="$dispatch('open-create-community')"
                    class="mt-4 px-5 py-2.5 bg-white text-blue-600 hover:bg-blue-50 font-bold text-xs rounded-full shadow-xs transition-all cursor-pointer">
                    Buat Komunitas
                </button>
            </div>

            <!-- 2. Widget "Lagi ramai" -->
            <div class="bg-white rounded-3xl p-5 border border-slate-100 shadow-xs">
                <h4 class="text-sm font-bold text-slate-800 mb-4">Lagi ramai</h4>

                <div class="space-y-3.5">
                    @forelse ($trendingCommunities as $community)
                        <div class="flex items-center gap-3">
                            <span class="w-6 h-6 rounded-full
                                {{ $loop->first
                                    ? 'bg-blue-50 text-blue-600'
                                    : ($loop->iteration === 2
                                        ? 'bg-emerald-50 text-emerald-600'
                                        : 'bg-amber-50 text-amber-600') }}
                                font-bold text-xs flex items-center justify-center shrink-0">
                                {{ $loop->iteration }}
                            </span>

                            <div class="min-w-0">
                                <p class="text-xs font-bold text-slate-800 truncate">
                                    #{{ $community->name }}
                                </p>

                                <p class="text-[10px] text-slate-400">
                                    {{ number_format($community->posts_count) }} post
                                    ·
                                    {{ number_format($community->votes_count) }} vote
                                </p>
                            </div>
                        </div>
                    @empty
                        <p class="text-xs text-slate-400">
                            Belum ada komunitas yang ramai.
                        </p>
                    @endforelse
                </div>
            </div>

        </div>
    </x-slot>

    <div class="space-y-6">

        <!-- HEADER & PENCARIAN -->
        <div>
            <h1 class="text-2xl font-black text-slate-900 tracking-tight">Jelajahi</h1>
            <p class="text-xs text-slate-500 mt-1">Temukan ruang diskusi yang cocok untukmu</p>

            <!-- Search Bar Bulat -->
            <form action="{{ route('communities.index') }}" method="GET" class="mt-4">
                <div class="relative flex items-center">
                    <span class="absolute left-4 text-slate-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                        </svg>
                    </span>
                    <input type="text" name="search" value="{{ $search }}"
                        placeholder="Cari komunitas, topik, atau kata kunci"
                        class="w-full pl-11 pr-4 py-3 bg-white border border-slate-200/80 rounded-2xl text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-blue-500 shadow-2xs transition-colors">
                    <input type="hidden" name="category" value="{{ $category }}">
                    </div>
            </form>


            <!-- KATEGORI FILTER PILLS -->
            <div class="flex items-center gap-2 mt-4 overflow-x-auto pb-1 text-xs font-semibold select-none">
                @foreach (['Semua', 'Teknologi', 'Akademik', 'Kampus', 'Data', 'Karier'] as $item)
                    <a href="{{ route('communities.index', [
                        'search' => $search,
                        'category' => $item === 'Semua' ? null : $item,
                    ]) }}"
                        class="px-4 py-1.5 rounded-full whitespace-nowrap transition
                        {{ ($item === 'Semua' && !$category) || $category === $item
                            ? 'bg-blue-600 text-white shadow-xs'
                            : 'bg-blue-50 text-blue-600 hover:bg-blue-100' }}">
                        {{ $item }}
                    </a>
                @endforeach
            </div>


        <!-- GRID DAFTAR KOMUNITAS (2 KOLOM SESUAI GAMBAR) -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            @forelse($communities as $comm)
                @php
                    $colors = [
                        ['banner' => 'bg-blue-50', 'avatar' => 'bg-blue-100 text-blue-700'],
                        ['banner' => 'bg-emerald-50', 'avatar' => 'bg-emerald-100 text-emerald-700'],
                        ['banner' => 'bg-purple-50', 'avatar' => 'bg-purple-100 text-purple-700'],
                        ['banner' => 'bg-amber-50', 'avatar' => 'bg-amber-100 text-amber-700'],
                    ];
                    $theme = $colors[$loop->index % count($colors)];
                    $initials = strtoupper(substr($comm->name, 0, 2));
                @endphp
                <div
                    class="bg-white rounded-3xl border border-slate-100 shadow-xs hover:shadow-md transition-all overflow-hidden flex flex-col justify-between">
                    <div>
                        <!-- Header Banner -->
                        <div class="h-20 {{ $theme['banner'] }} relative overflow-hidden">
                            @if($comm->banner_url)
                                <img src="{{ $comm->banner_url }}" alt="Banner" onerror="this.style.display='none'" class="w-full h-full object-cover">
                            @endif
                        </div>

                        <!-- Floating Avatar & Body -->
                        <div class="px-5 pb-5 relative z-10">
                            <div
                                class="relative z-10 w-12 h-12 rounded-2xl {{ $theme['avatar'] }} flex items-center justify-center font-bold text-xs -mt-6 border-4 border-white shadow-xs overflow-hidden">
                                @if($comm->avatar_url)
                                    <img src="{{ $comm->avatar_url }}" alt="{{ $comm->name }}" class="w-full h-full object-cover">
                                @else
                                    {{ $initials }}
                                @endif
                            </div>

                            <div class="flex items-center gap-1.5 mt-3">
                                <a href="{{ route('communities.show', $comm->name) }}"
                                    class="block font-bold text-slate-900 text-sm hover:text-blue-600 transition truncate">
                                    c/{{ $comm->name }}
                                </a>
                                @if($comm->is_private)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200 shrink-0">
                                        <svg class="w-2.5 h-2.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                        </svg>
                                        Privat
                                    </span>
                                @endif
                            </div>

                            <p class="text-xs text-slate-500 mt-1.5 line-clamp-2 leading-relaxed">
                                {{ $comm->description ?? 'Komunitas diskusi mahasiswa.' }}
                            </p>
                        </div>
                    </div>

                    <!-- Footer Kartu -->
                    <div class="px-5 pb-5 pt-0 flex items-center justify-between text-xs">
                        <span class="text-slate-400 font-medium">
                            {{ $comm->posts_count ?? 0 }} post · {{ $comm->moderators_count ?? 1 }} mod
                        </span>

                        @auth
                        @if($comm->isMember(Auth::user()))
                            <form action="{{ route('communities.leave', $comm->name) }}"
                                method="POST"
                                onsubmit="return confirm('Yakin ingin keluar dari komunitas ini?')">
                                @csrf
                                @method('DELETE')

                                <button type="submit"
                                    class="inline-flex items-center gap-1.5 px-4 py-1.5 rounded-full border border-slate-200 bg-slate-100 text-slate-600 font-semibold text-xs">
                                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path d="m5 12 4 4L19 6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"></path>
                                    </svg>
                                    Tergabung
                                </button>
                            </form>
                        @else
                            <form action="{{ route('communities.join', $comm->name) }}" method="POST">
                                @csrf

                                <button type="submit"
                                    class="px-4 py-1.5 rounded-full bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs">
                                    Gabung
                                </button>
                            </form>
                        @endif
                    @else
                        <a href="{{ route('communities.show', $comm->name) }}"
                            class="px-4 py-1.5 rounded-full bg-blue-600 text-white font-semibold text-xs">
                            Lihat Komunitas
                        </a>
                    @endauth
                    </div>
                </div>
            @empty
                <div class="col-span-full bg-white rounded-3xl p-12 text-center text-slate-400">
                    <p class="text-sm font-medium">Belum ada komunitas yang cocok dengan pencarian.</p>
                </div>
            @endforelse
        </div>

        <!-- PAGINASI -->
        <div class="mt-4">
            {{ $communities->links() }}
        </div>

    </div>
</x-app-layout>