@props(['post'])

@php
    $postImages = \App\Support\SafeSchema::hasTable('post_images')
        ? ($post->images ?? collect())
        : collect();

    $legacyImageUrl = $post->image_url;

    $hasMultipleImages = $postImages->count() + ($legacyImageUrl ? 1 : 0) > 1;
@endphp

@if ($legacyImageUrl || $postImages->isNotEmpty())
    <div class="mb-3 grid gap-2 {{ $hasMultipleImages ? 'grid-cols-2' : 'grid-cols-1' }}">
        
        @if ($legacyImageUrl)
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-slate-50">
                <img src="{{ $legacyImageUrl }}"
                     alt="Gambar postingan: {{ $post->title }}"
                     loading="lazy"
                     class="w-full {{ $hasMultipleImages ? 'h-48' : 'max-h-96' }} object-cover">
            </div>
        @endif

        @foreach ($postImages as $image)
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-slate-50">
                <img src="{{ $image->image_url }}"
                     alt="Gambar postingan: {{ $post->title }}"
                     loading="lazy"
                     class="w-full {{ $hasMultipleImages ? 'h-48' : 'max-h-96' }} object-cover">
            </div>
        @endforeach

    </div>
@endif
