@props([
    'user' => null,
    'name' => null,
    'size' => 'w-9 h-9',
    'shape' => 'rounded-full',
    'fallbackClass' => 'bg-blue-100 text-blue-700 text-xs',
])

@php
    $displayName = $user?->name ?? $name ?? 'Pengguna CoHub';
    $avatarUrl = $user?->avatar_url;
    $initials = strtoupper(substr($displayName, 0, 2));
@endphp

@if ($avatarUrl)
    <img
        src="{{ $avatarUrl }}"
        alt="{{ $displayName }}"
        loading="lazy"
        {{ $attributes->merge(['class' => "{$size} {$shape} object-cover shrink-0 border border-slate-100"]) }}
    >
@else
    <div {{ $attributes->merge(['class' => "{$size} {$shape} {$fallbackClass} flex items-center justify-center font-bold shrink-0"]) }}>
        {{ $initials }}
    </div>
@endif
