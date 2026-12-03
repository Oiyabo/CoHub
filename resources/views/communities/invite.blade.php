<x-app-layout>
    @section('no-sidebar', true)

    <div class="max-w-lg mx-auto py-8">
        <div class="bg-white rounded-3xl border border-slate-100 shadow-sm overflow-hidden">
            @if($community && ! $invalidReason)
                <div class="h-28 bg-gradient-to-r from-blue-100 via-indigo-100 to-purple-100 relative overflow-hidden">
                    @if($community->banner_url)
                        <img src="{{ $community->banner_url }}" alt="Banner c/{{ $community->name }}"
                            class="w-full h-full object-cover">
                    @endif
                </div>

                <div class="px-6 sm:px-8 pb-7 pt-0 text-center">
                    <div class="w-16 h-16 rounded-2xl bg-blue-100 text-blue-700 font-black text-lg flex items-center justify-center mx-auto -mt-8 relative z-10 border-4 border-white shadow-md overflow-hidden">
                        @if($community->avatar_url)
                            <img src="{{ $community->avatar_url }}" alt="c/{{ $community->name }}"
                                class="w-full h-full object-cover">
                        @else
                            {{ strtoupper(substr($community->name, 0, 2)) }}
                        @endif
                    </div>

                    @if($community->is_private)
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200 mt-4">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                            </svg>
                            Undangan Komunitas Privat
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-blue-50 text-blue-700 border border-blue-200 mt-4">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
                            </svg>
                            Undangan Komunitas
                        </span>
                    @endif

                    <h1 class="text-xl font-black text-slate-900 mt-2 tracking-tight">
                        Gabung ke c/{{ $community->name }}
                    </h1>

                    <p class="text-xs text-slate-500 mt-1">
                        {{ number_format($community->members_count ?? 0) }} anggota
                        @if($community->category)
                            · {{ $community->category }}
                        @endif
                    </p>

                    @if($community->description)
                        <p class="text-xs text-slate-600 mt-3 leading-relaxed max-w-md mx-auto">
                            {{ $community->description }}
                        </p>
                    @endif

                    @if(session('error'))
                        <div class="mt-4 p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-700 font-medium">
                            {{ session('error') }}
                        </div>
                    @endif

                    <div class="mt-6 pt-5 border-t border-slate-100">
                        @auth
                            <form action="{{ route('communities.invites.accept', $invite->token) }}" method="POST">
                                @csrf
                                <button type="submit"
                                    class="w-full py-3 px-5 rounded-full bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs shadow-xs transition cursor-pointer">
                                    Gabung Komunitas Sekarang
                                </button>
                            </form>
                        @else
                            <p class="text-xs text-slate-500 mb-3">
                                Masuk atau buat akun untuk menerima undangan bergabung.
                            </p>
                            <div class="flex items-center justify-center gap-2.5">
                                <button type="button" @click="$dispatch('open-login')"
                                    class="flex-1 py-2.5 px-4 rounded-full bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs shadow-xs transition cursor-pointer">
                                    Masuk
                                </button>
                                <button type="button" @click="$dispatch('open-register')"
                                    class="flex-1 py-2.5 px-4 rounded-full border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs transition cursor-pointer">
                                    Daftar
                                </button>
                            </div>
                        @endauth
                    </div>
                </div>
            @else
                <div class="p-8 sm:p-10 text-center space-y-4">
                    <div class="w-14 h-14 rounded-2xl bg-rose-50 text-rose-600 border border-rose-200 flex items-center justify-center mx-auto">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                        </svg>
                    </div>
                    <div>
                        <h1 class="text-lg font-bold text-slate-900">Undangan Tidak Berlaku</h1>
                        <p class="text-xs text-slate-500 mt-1.5 leading-relaxed">
                            {{ $invalidReason ?? 'Tautan undangan tidak ditemukan atau sudah kedaluwarsa.' }}
                        </p>
                    </div>
                    <div class="pt-2">
                        <a href="{{ route('communities.index') }}"
                            class="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-full bg-slate-900 hover:bg-slate-800 text-white font-semibold text-xs transition">
                            Jelajahi Komunitas
                        </a>
                    </div>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
