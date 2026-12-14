
<x-app-layout>
    <div class="space-y-4">
        @if (session('status'))
            <div class="bg-green-50 border border-green-200 text-green-700
                        px-4 py-3 rounded-xl text-sm">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="bg-red-50 border border-red-200 text-red-700
                        px-4 py-3 rounded-xl text-sm">
                {{ $errors->first() }}
            </div>
        @endif

        <div class="bg-white rounded-2xl p-5 border border-slate-200 shadow-2xs">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-lg font-bold text-slate-800">
                        Draft Saya
                    </h1>
                    <p class="text-xs text-slate-400 mt-1">
                        Postingan yang kamu simpan dan belum dipublikasikan.
                    </p>
                </div>

                <span class="text-xs font-semibold text-blue-600 bg-blue-50 px-3 py-1.5 rounded-full">
                    {{ $posts->count() }} Draft
                </span>
            </div>
        </div>

        @forelse($posts as $post)
            <a href="{{ route('posts.edit', $post) }}"
                class="block bg-white rounded-2xl p-5 border border-slate-200 shadow-2xs hover:border-blue-300 hover:shadow-sm transition-all cursor-pointer">

                <div class="flex items-start justify-between gap-3">
                    <div class="flex-1 min-w-0">
                        <span class="text-[10px] font-bold text-amber-600 bg-amber-50 px-2 py-1 rounded-full">
                            DRAFT
                        </span>

                        <h2 class="text-sm font-bold text-slate-800 mt-3">
                            {{ $post->title ?: 'Postingan tanpa judul' }}
                        </h2>

                        <p class="text-xs text-slate-500 mt-1">
                            {{ $post->community
                                ? 'c/'.$post->community->name
                                : 'Postingan umum' }}
                        </p>

                        <p class="text-xs text-slate-600 mt-3 whitespace-pre-line">
                            {{ $post->content }}
                        </p>
                    </div>

                    @php
                        $draftImages = \App\Support\SafeSchema::hasTable('post_images') ? ($post->images ?? collect()) : collect();
                        $previewImageUrl = $post->image_url ?? $draftImages->first()?->image_url;
                        $totalImages = ($post->image_url ? 1 : 0) + $draftImages->count();
                        $hasDraftVideo = \App\Support\SafeSchema::hasColumn('posts', 'video_path') && $post->hasVideo();
                    @endphp
                    @if($previewImageUrl || $hasDraftVideo)
                        <div class="flex items-center gap-2 shrink-0">
                            @if($previewImageUrl)
                                <div class="relative shrink-0">
                                    <img
                                        src="{{ $previewImageUrl }}"
                                        alt="Gambar draft"
                                        class="w-24 h-24 object-cover rounded-xl border border-slate-100"
                                    >
                                    @if($totalImages > 1)
                                        <span class="absolute bottom-1.5 right-1.5 px-1.5 py-0.5 rounded-md bg-slate-900/75 text-white text-[10px] font-bold">
                                            +{{ $totalImages - 1 }}
                                        </span>
                                    @endif
                                </div>
                            @endif

                            @if($hasDraftVideo)
                                <div class="w-24 h-24 rounded-xl bg-slate-900 text-white border border-slate-200 flex flex-col items-center justify-center gap-1 px-2 text-center">
                                    <svg class="w-6 h-6 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                              d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" />
                                    </svg>
                                    <span class="text-[10px] font-bold">Video</span>
                                    @if($post->formatted_video_size)
                                        <span class="text-[9px] text-slate-300">{{ $post->formatted_video_size }}</span>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endif
                </div>

                <div class="flex items-center justify-between mt-4 pt-3 border-t border-slate-100">
                    <span class="text-[10px] text-slate-400">
                        Diperbarui {{ $post->updated_at->diffForHumans() }}
                    </span>
                    <span class="text-[10px] text-blue-600 font-semibold">
                        Klik untuk membuka draft →
                    </span>
                </div>

            </a>
        @empty
            <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center">
                <div class="w-12 h-12 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center mx-auto mb-3">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                            d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                    </svg>
                </div>

                <h2 class="text-sm font-bold text-slate-700">
                    Belum ada draft
                </h2>

                <p class="text-xs text-slate-400 mt-1">
                    Postingan yang kamu simpan sebagai draft akan muncul di sini.
                </p>
            </div>
        @endforelse

    </div>
</x-app-layout>
