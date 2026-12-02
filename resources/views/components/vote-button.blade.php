
@props([
    'postId'    => null,
    'commentId' => null,
    'score'     => 0,
    'userVote'  => null,
    'size'      => 'md',
])

@php
    $isPost   = !is_null($postId);
    $targetId = $isPost ? $postId : $commentId;
    $voteUrl  = $isPost
        ? route('api.posts.vote', $targetId)
        : route('api.comments.vote', $targetId);
    $isSmall  = $size === 'sm';
@endphp

<div x-data="voteWidget({
        url: '{{ $voteUrl }}',
        initialScore: {{ $score }},
        initialVote: {{ $userVote ? '"' . $userVote . '"' : 'null' }},
     })"
     data-no-nav
     class="relative inline-flex items-center bg-slate-100 hover:bg-slate-200 text-slate-700 {{ $isSmall ? 'rounded-lg px-2 py-1 gap-1' : 'rounded-xl px-2.5 py-1.5 gap-1' }} transition-colors select-none">

    @auth
        <button type="button"
                @click="vote('upvote')"
                :disabled="isLoading"
                :class="[
                    currentVote === 'upvote' ? 'text-orange-500 scale-110' : 'text-slate-400 hover:text-orange-400',
                    isLoading ? 'opacity-50 cursor-wait' : 'cursor-pointer'
                ]"
                class="transition-all font-black leading-none {{ $isSmall ? 'text-xs' : 'text-sm' }}"
                title="Upvote">▲</button>
    @else
        <button type="button"
                @click="$dispatch('open-login')"
                class="text-slate-400 hover:text-orange-400 transition-colors font-black leading-none {{ $isSmall ? 'text-xs' : 'text-sm' }} cursor-pointer"
                title="Masuk untuk vote">▲</button>
    @endauth

    <span class="font-mono font-bold {{ $isSmall ? 'text-[11px] min-w-[1.25rem]' : 'text-xs min-w-[1.75rem]' }} text-center leading-none"
          :class="currentVote === 'upvote' ? 'text-orange-500' : currentVote === 'downvote' ? 'text-blue-500' : 'text-slate-700'">

        <template x-if="!isLoading">
            <span x-text="displayScore"></span>
        </template>

        <template x-if="isLoading">
            <svg class="animate-spin mx-auto {{ $isSmall ? 'w-3 h-3' : 'w-3.5 h-3.5' }}"
                 fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10"
                        stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor"
                      d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
            </svg>
        </template>
    </span>

    @auth
        <button type="button"
                @click="vote('downvote')"
                :disabled="isLoading"
                :class="[
                    currentVote === 'downvote' ? 'text-blue-500 scale-110' : 'text-slate-400 hover:text-blue-400',
                    isLoading ? 'opacity-50 cursor-wait' : 'cursor-pointer'
                ]"
                class="transition-all font-black leading-none {{ $isSmall ? 'text-xs' : 'text-sm' }}"
                title="Downvote">▼</button>
    @else
        <button type="button"
                @click="$dispatch('open-login')"
                class="text-slate-400 hover:text-blue-400 transition-colors font-black leading-none {{ $isSmall ? 'text-xs' : 'text-sm' }} cursor-pointer"
                title="Masuk untuk vote">▼</button>
    @endauth

    <div x-show="errorMsg"
         x-transition.opacity
         style="display: none;"
         class="absolute left-0 -top-8 z-30 whitespace-nowrap bg-rose-600 text-white text-[10px] font-semibold px-2.5 py-1 rounded-lg shadow-md"
         x-text="errorMsg"></div>
</div>

@once
<script>
    window.voteWidget = function ({ url, initialScore, initialVote }) {
        return {
            currentVote: initialVote,
            displayScore: initialScore,
            isLoading: false,
            errorMsg: '',
            errorTimer: null,

            async vote(type) {
                if (this.isLoading) return;
                this.isLoading = true;

                try {
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify({ vote_type: type }),
                    });

                    const data = await res.json();

                    if (data.success) {
                        this.displayScore = data.score;
                        this.currentVote  = data.user_vote;
                        this.errorMsg     = '';
                    } else if (res.status === 403) {
                        const el = this.$el;
                        el.style.transition = 'transform 0.1s';
                        el.style.transform = 'translateX(4px)';
                        setTimeout(() => { el.style.transform = 'translateX(-4px)'; }, 100);
                        setTimeout(() => { el.style.transform = ''; }, 200);

                        this.errorMsg = data.message || 'Tidak dapat memvote konten sendiri.';

                        if (this.errorTimer) clearTimeout(this.errorTimer);
                        this.errorTimer = setTimeout(() => {
                            this.errorMsg = '';
                        }, 2200);
                    } else {
                        this.errorMsg = data.message || 'Vote gagal. Coba lagi.';
                    }
                } catch (err) {
                    console.error('Vote error:', err);
                    this.errorMsg = 'Koneksi bermasalah. Coba lagi.';
                } finally {
                    this.isLoading = false;
                }
            }
        };
    };
</script>
@endonce
