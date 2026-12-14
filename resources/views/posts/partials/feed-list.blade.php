@forelse ($posts as $post)
    <x-post-card :post="$post" />
@empty
    <div data-feed-empty class="bg-white rounded-2xl p-8 text-center text-slate-400 text-sm">
        {{ ($tab ?? null) === 'polling' ? 'Belum ada postingan dengan polling.' : 'Belum ada postingan dalam komunitas.' }}
    </div>
@endforelse
