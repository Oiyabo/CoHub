@php
    $depth = $depth ?? 0;
    $commentScore = $comment->score;
    $userCommentVote = auth()->check()
        ? ($comment->relationLoaded('votes')
            ? $comment->votes->where('user_id', auth()->id())->first()?->vote_type
            : $comment->votes()->where('user_id', auth()->id())->value('vote_type'))
        : null;
@endphp

<div id="comment-{{ $comment->id }}"
     class="mt-3 scroll-mt-24 {{ $depth > 0 ? 'ml-4 sm:ml-6 border-l-2 border-slate-200 pl-3' : '' }}"
     data-comment-id="{{ $comment->id }}">

    <div class="bg-slate-50 p-3 rounded-xl border border-slate-100"
         data-comment-body>

        @if($comment->deleted_at)
            <p class="text-xs font-semibold text-slate-400">
                [komentar telah dihapus]
            </p>
        @elseif($comment->isHidden())
            <div class="flex items-center justify-between gap-2 flex-wrap">
                <p class="text-xs font-semibold text-amber-600/80">
                    [komentar disembunyikan oleh moderator]
                </p>
                @auth
                    @can('moderate', $comment)
                        <div class="flex items-center gap-2">
                            <form action="{{ route('comments.toggle-hide', $comment) }}" method="POST">
                                @csrf
                                <button type="submit"
                                        class="text-[11px] font-semibold text-emerald-700 hover:text-emerald-800 cursor-pointer">
                                    Tampilkan
                                </button>
                            </form>
                            @can('delete', $comment)
                                <form action="{{ route('comments.destroy', $comment) }}"
                                      method="POST"
                                      data-comment-ajax="delete"
                                      onsubmit="return confirm('Yakin ingin menghapus komentar ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                            class="text-[11px] text-red-600 font-semibold hover:text-red-700 cursor-pointer">
                                        Hapus
                                    </button>
                                </form>
                            @endcan
                        </div>
                    @endcan
                @endauth
            </div>
        @else
            <div class="flex items-center gap-2 flex-wrap mb-1">
                @php
                    $commentUser = $comment->user;
                    $commentInitials = $commentUser ? strtoupper(substr($commentUser->name, 0, 2)) : '?';
                @endphp
                <div class="w-5 h-5 rounded-md bg-slate-200 text-slate-700 flex items-center justify-center font-bold text-[10px] overflow-hidden shrink-0">
                    @if($commentUser && $commentUser->avatar_url)
                        <img src="{{ $commentUser->avatar_url }}" alt="{{ $commentUser->name }}" class="w-full h-full object-cover" onerror="this.style.display='none'; this.nextElementSibling.style.display='inline';">
                        <span style="display: none;">{{ $commentInitials }}</span>
                    @else
                        <span>{{ $commentInitials }}</span>
                    @endif
                </div>

                @if($comment->user && $comment->user->username)
                    <a href="{{ route('profile.show', ['user' => $comment->user->username]) }}"
                       class="text-xs font-bold text-slate-700 hover:text-blue-600 hover:underline">
                        {{ $comment->user->name }}
                    </a>
                @else
                    <span class="text-xs font-bold text-slate-700">
                        {{ $comment->user->name ?? 'Pengguna' }}
                    </span>
                @endif

                @php
                    $communityId = $comment->post->community_id ?? null;
                    $isCommMod = false;
                    if ($comment->user && $communityId !== null) {
                        if ($comment->post->relationLoaded('community') && $comment->post->community?->created_by === $comment->user->id) {
                            $isCommMod = true;
                        } elseif ($comment->user->relationLoaded('moderatedCommunities')) {
                            $isCommMod = $comment->user->moderatedCommunities->contains('id', $communityId);
                        } else {
                            $isCommMod = $comment->user->isModeratorOf($communityId);
                        }
                    }
                @endphp
                @if($comment->user && $comment->user->isAdmin())
                    <span class="text-[9px] font-bold text-amber-700 bg-amber-50 px-1 py-0.5 rounded">
                        Admin
                    </span>
                @elseif($isCommMod)
                    <span class="text-[9px] font-bold text-purple-700 bg-purple-50 px-1 py-0.5 rounded">
                        Moderator
                    </span>
                @endif

                <span class="text-[10px] text-slate-400">
                    · {{ $comment->created_at->diffForHumans() }}
                </span>
            </div>

            <p class="text-xs text-slate-600 leading-relaxed">
                {{ $comment->content }}
            </p>

            <div class="flex items-center gap-3 mt-2 flex-wrap leading-none">
                <x-vote-button
                    :comment-id="$comment->id"
                    :score="$commentScore"
                    :user-vote="$userCommentVote"
                    size="sm"
                />

                @auth
                    @can('update', $comment)
                        <details class="inline-block leading-none open:w-full">
                            <summary class="inline-flex items-center gap-1 h-6 text-[11px] text-amber-600 hover:text-amber-700 font-semibold leading-none cursor-pointer select-none">
                                Edit
                            </summary>

                            <form action="{{ route('comments.update', $comment) }}"
                                  method="POST"
                                  class="mt-2 space-y-2"
                                  data-comment-ajax="update">
                                @csrf
                                @method('PATCH')

                                <textarea name="content"
                                          rows="2"
                                          required
                                          maxlength="5000"
                                          data-original-content="{{ $comment->content }}"
                                          class="w-full text-xs rounded-lg border-slate-200 focus:border-blue-400 focus:ring-blue-400">{{ $comment->content }}</textarea>

                                <div class="flex items-center gap-2">
                                    <button type="submit"
                                            class="bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold px-3 py-1.5 rounded-lg transition-colors">
                                        Simpan Perubahan
                                    </button>
                                    <button type="button"
                                            data-comment-cancel="edit"
                                            class="px-3 py-1.5 rounded-lg border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50 transition-colors">
                                        Batal
                                    </button>
                                </div>
                            </form>
                        </details>
                    @endcan

                    @can('delete', $comment)
                        <form action="{{ route('comments.destroy', $comment) }}"
                              method="POST"
                              class="inline-flex items-center m-0"
                              data-comment-ajax="delete"
                              onsubmit="return confirm('Yakin ingin menghapus komentar ini?')">
                            @csrf
                            @method('DELETE')

                            <button type="submit"
                                    class="inline-flex items-center h-6 text-[11px] text-red-600 font-semibold leading-none hover:text-red-700 cursor-pointer">
                                Hapus
                            </button>
                        </form>
                    @endcan

                    @can('moderate', $comment)
                        <form action="{{ route('comments.toggle-hide', $comment) }}" method="POST" class="inline-flex items-center m-0">
                            @csrf
                            <button type="submit"
                                    class="inline-flex items-center h-6 text-[11px] text-amber-700 font-semibold leading-none hover:text-amber-800 cursor-pointer">
                                Sembunyikan
                            </button>
                        </form>
                    @endcan

                    @if(auth()->id() !== $comment->user_id)
                        <button type="button"
                                @click="$dispatch('open-report', { type: 'comment', id: {{ $comment->id }}, label: @js('Komentar oleh ' . ($comment->user?->name ?? 'Pengguna')) })"
                                class="inline-flex items-center h-6 text-[11px] text-slate-400 hover:text-rose-600 font-semibold leading-none cursor-pointer">
                            Laporkan
                        </button>
                    @endif
                @endauth
            </div>

            @auth
                <details class="mt-2">
                    <summary class="text-[11px] text-blue-600 font-semibold cursor-pointer">
                        Balas
                    </summary>

                    <form action="{{ route('comments.reply', $comment) }}"
                          method="POST"
                          class="mt-2 space-y-2"
                          data-comment-ajax="store">
                        @csrf

                        <input type="hidden"
                               name="parent_id"
                               value="{{ $comment->id }}">

                        <textarea name="content"
                                  rows="2"
                                  required
                                  maxlength="5000"
                                  placeholder="Tulis balasanmu..."
                                  class="w-full text-xs rounded-lg border-slate-200 focus:border-blue-400 focus:ring-blue-400"></textarea>

                        <div class="flex items-center gap-2">
                            <button type="submit"
                                    class="bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold px-3 py-1.5 rounded-lg transition-colors">
                                Kirim Balasan
                            </button>
                            <button type="button"
                                    data-comment-cancel="reply"
                                    class="px-3 py-1.5 rounded-lg border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50 transition-colors">
                                Batal
                            </button>
                        </div>
                    </form>
                </details>
            @endauth
        @endif

    </div>

    <div data-replies-container>
        @if($comment->replies->isNotEmpty())
            <div class="mt-2"
                 x-data="{ open: false, count: {{ $comment->replies->count() }} }"
                 data-replies-group>

                <button type="button"
                        class="text-[11px] text-slate-500 font-semibold cursor-pointer flex items-center gap-1 hover:text-slate-700 transition-colors"
                        @click="open = !open"
                        :aria-expanded="open">

                    <span x-text="open ? '▼' : '▶'"></span>

                    <span data-replies-count x-text="open ? 'Sembunyikan balasan' : 'Lihat ' + count + ' balasan'">
                        Lihat {{ $comment->replies->count() }} balasan
                    </span>
                </button>

                <div class="mt-2"
                     data-replies-list
                     x-show="open">

                    @include('components.comment-tree', [
                        'comments' => $comment->replies,
                        'depth' => $depth + 1
                    ])

                </div>
            </div>
        @endif
    </div>

</div>
