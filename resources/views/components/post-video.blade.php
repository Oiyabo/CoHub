@props(['post'])

@php
    $hasVideoCol = \App\Support\SafeSchema::hasColumn('posts', 'video_path');
    $hasVideoPath = $hasVideoCol && filled($post->video_path);
    $videoUrl = $hasVideoPath ? $post->video_url : null;
@endphp

@if ($hasVideoPath)
    @if ($videoUrl)
        <div data-no-nav class="mb-3 overflow-hidden rounded-xl border border-slate-200 bg-slate-950">
            <video
                src="{{ $videoUrl }}"
                controls
                playsinline
                preload="metadata"
                class="w-full max-h-[28rem] object-contain mx-auto bg-black"
            >
                Browser kamu tidak mendukung pemutaran video HTML5.
            </video>
        </div>
    @else
        <div data-no-nav class="mb-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-500 flex items-center gap-2">
            <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                      d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" />
            </svg>
            <span>Video terlampir tidak dapat dimuat saat ini.</span>
        </div>
    @endif
@endif
