
<div x-show="createPostOpen" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0"
    x-transition:enter-end="opacity-100" x-transition:leave="transition ease-in duration-150"
    x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
    class="fixed inset-0 z-50 overflow-hidden bg-slate-900/50 backdrop-blur-xs p-4 sm:p-6 flex items-center justify-center"
    style="display: none;">

    <div @click.away="createPostOpen = false"
        class="bg-white rounded-3xl max-w-xl w-full p-6 sm:p-7 shadow-2xl border border-slate-100 transform transition-all relative my-auto max-h-[calc(100vh-2rem)] sm:max-h-[calc(100vh-3rem)] flex flex-col overflow-hidden">

        <div class="flex items-center justify-between pb-3 border-b border-slate-100 shrink-0">
            <h3 class="text-base font-bold text-slate-800">Buat postingan</h3>
            <button @click="createPostOpen = false"
                class="text-slate-400 hover:text-slate-600 p-1.5 rounded-lg hover:bg-slate-100 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12">
                    </path>
                </svg>
            </button>
        </div>

        <form action="{{ route('posts.store') }}" method="POST" enctype="multipart/form-data" class="mt-4 space-y-4 overflow-y-auto overflow-x-hidden flex-1 min-w-0 overscroll-contain no-scrollbar"
              x-data="{
                  content: @js(old('content', '')),
                  showImages: @js($errors->hasAny(['images', 'images.0'])),
                  showVideo: @js($errors->hasAny(['video_path', 'video_upload_token', 'video_size']) || filled(old('video_path'))),
                  showPoll: @js((bool) old('poll_enabled') || $errors->hasAny(['poll_question', 'poll_options', 'poll_options.0', 'poll_options.1', 'poll_options.*'])),
                  ...postImageUpload(),
                  ...postVideoUpload({
                      presignUrl: @js(route('posts.video.presign')),
                      discardUrl: @js(route('posts.video.discard')),
                      maxBytes: {{ \App\Services\VideoService::MAX_BYTES }},
                      initialPath: @js(old('video_path', '')),
                      initialMimeType: @js(old('video_mime_type', '')),
                      initialSize: @js(old('video_size', '')),
                      initialToken: @js(old('video_upload_token', '')),
                      defaultAction: 'publish',
                  })
              }"
              @poll-form-toggled.window="showPoll = Boolean($event.detail?.active)"
              @open-create-post.window="if ($event.detail && typeof $event.detail.withPoll === 'boolean') { showPoll = $event.detail.withPoll; }"
              @submit="handlePostSubmit($event)"
              @pageshow.window="submitting = false; isUploadingVideo = false;"
              x-init="{{ $errors->hasAny(['community_id', 'title', 'content', 'images', 'images.0', 'video_path', 'video_upload_token', 'video_size', 'poll_question', 'poll_options', 'poll_options.0', 'poll_options.1', 'poll_options.*']) ? 'createPostOpen = true' : '' }}">
            @csrf

            @php
                $baseJoinedCommunities = isset($joinedCommunities)
                    ? $joinedCommunities
                    : (auth()->check()
                        ? auth()->user()->joinedCommunities()->orderBy('communities.name')->get()
                        : collect());

                $myCommunities = $baseJoinedCommunities
                    ->reject(fn ($c) => $c->isClosed())
                    ->values();

                $joinedIds = $myCommunities->pluck('id')->map(fn ($id) => (string) $id)->values();
                $communityList = ($globalCommunities ?? collect())
                    ->map(fn ($c) => ['id' => (string) $c->id, 'name' => $c->name])
                    ->values();
            @endphp

            <div x-data="{
                    joinedIds: @js($joinedIds),
                    allCommunities: @js($communityList),
                    notJoined: ''
                 }"
                 x-effect="
                    if (selectedCommunityId && !joinedIds.includes(String(selectedCommunityId))) {
                        const found = allCommunities.find(c => c.id === String(selectedCommunityId));
                        notJoined = found ? found.name : '';
                        selectedCommunityId = '';
                    } else if (selectedCommunityId) {
                        notJoined = '';
                    }
                 ">
                <label class="block text-xs font-semibold text-slate-700 mb-2">
                    Komunitas <span class="font-normal text-slate-400">(Opsional)</span>
                </label>

                <select name="community_id" x-model="selectedCommunityId"
                    class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 focus:outline-none focus:border-blue-500 focus:bg-white transition-colors">

                    <option value="">Postingan umum (tanpa komunitas)</option>

                    @foreach ($myCommunities as $comm)
                        <option value="{{ $comm->id }}"
                            {{ (string) old('community_id') === (string) $comm->id ? 'selected' : '' }}>
                            c/{{ $comm->name }}
                        </option>
                    @endforeach
                </select>

                <p class="text-[11px] text-slate-400 mt-1">
                    @if ($myCommunities->isEmpty())
                        Kamu belum bergabung ke komunitas mana pun.
                        <a href="{{ route('communities.index') }}" class="text-blue-600 font-semibold hover:underline">Jelajahi komunitas</a>
                        untuk bergabung, atau posting sebagai postingan umum.
                    @else
                        Hanya komunitas yang kamu ikuti yang muncul di sini.
                    @endif
                </p>

                <p x-show="notJoined" style="display: none;"
                   class="text-[11px] text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-1.5 mt-1.5">
                    Kamu belum bergabung ke <span class="font-semibold" x-text="'c/' + notJoined"></span>.
                    Gabung dulu agar bisa memposting di sana. Untuk sementara postingan ini dibuat sebagai postingan umum.
                </p>

                @error('community_id')
                    <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Judul</label>
                <input type="text" name="title" value="{{ old('title') }}" maxlength="255" required
                       placeholder="Contoh: Cara membuat relasi self-referencing di Laravel"
                       class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-blue-500 focus:bg-white transition-colors">
                @error('title')
                    <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Isi diskusi</label>
                <textarea name="content" rows="4" maxlength="500" required x-model="content"
                          placeholder="Tuliskan pertanyaan, ide, atau pembahasan lengkapmu di sini..."
                          class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-blue-500 focus:bg-white transition-colors resize-none"></textarea>
                @error('content')
                    <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div x-show="showImages || images.length > 0" x-transition style="display: none;">
                <div class="flex items-center justify-between mb-1.5">
                    <label class="block text-xs font-semibold text-slate-700">
                        Gambar <span class="font-normal text-slate-400">(Maks 5 file)</span>
                    </label>
                    <button type="button"
                            x-show="images.length === 0"
                            @click="showImages = false"
                            class="text-[11px] font-semibold text-slate-400 hover:text-slate-600 cursor-pointer">
                        Tutup
                    </button>
                </div>

                <input type="file" name="images[]" x-ref="file"
                       accept="image/png,image/jpeg,image/webp"
                       multiple class="sr-only"
                       @change="pick($event)">

                <div x-show="images.length < 5"
                     @click="$refs.file.click()"
                     @dragover.prevent="isDragging = true"
                     @dragenter.prevent="isDragging = true"
                     @dragleave.prevent="isDragging = false"
                     @drop.prevent="drop($event)"
                     :class="isDragging
                         ? 'border-blue-500 bg-blue-50/70 ring-2 ring-blue-300/40'
                         : 'border-slate-200 hover:border-blue-400 bg-slate-50 hover:bg-blue-50/20'"
                     class="border-2 border-dashed rounded-xl p-4 text-center cursor-pointer transition-all">
                    <div class="pointer-events-none flex items-center justify-center gap-2">
                        <svg class="w-4 h-4 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                        </svg>
                        <span class="text-xs font-semibold text-slate-700">
                            Pilih beberapa gambar atau seret ke sini
                        </span>
                        <span class="text-[11px] text-slate-400">
                            (PNG, JPG, WEBP, maks 2 MB/file)
                        </span>
                    </div>
                </div>

                <p class="text-[10px] text-slate-400 mt-1"
                   x-text="images.length + ' / 5 gambar dipilih'"></p>

                <div x-show="images.length > 0" style="display: none;"
                     class="flex items-center gap-2.5 mt-3 pt-1 pb-1.5 overflow-x-auto overflow-y-hidden overscroll-x-contain">
                    <template x-for="(item, index) in images" :key="item.url">
                        <div class="relative shrink-0 w-28 sm:w-32">
                            <img :src="item.url" alt="Pratinjau gambar"
                                 class="w-full h-24 object-cover rounded-xl border border-slate-200">
                            <button type="button" @click="removeImage(index)"
                                    aria-label="Hapus gambar"
                                    class="absolute top-1.5 right-1.5 w-6 h-6 rounded-full bg-slate-900/80 text-white flex items-center justify-center hover:bg-red-600 shadow-xs transition-colors cursor-pointer">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="M6 6l12 12M18 6L6 18" stroke-width="2" stroke-linecap="round"></path>
                                </svg>
                            </button>
                        </div>
                    </template>
                </div>

                <p class="text-[11px] text-red-600 font-medium mt-1"
                   x-show="error" x-text="error" style="display: none;"></p>

                @error('images')
                    <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>
                @enderror
                @error('images.0')
                    <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div x-show="showVideo || videoFile || videoPath" x-transition style="display: none;">
                @include('posts.partials.video-upload-field')
            </div>

            <x-poll-form :inline-trigger="false" />

            <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100">
                <div class="flex flex-wrap items-center gap-1.5">
                    <span class="text-[11px] font-medium text-slate-400 mr-0.5">Tambahkan:</span>

                    <button type="button"
                            @click="showImages = !showImages"
                            :class="(showImages || images.length > 0)
                                ? 'bg-blue-50 text-blue-700 border-blue-200'
                                : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100 hover:text-blue-600'"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border text-xs font-semibold transition-colors cursor-pointer">
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <rect x="3" y="4" width="18" height="16" rx="2.5" stroke-width="2"></rect>
                            <circle cx="8.5" cy="9.5" r="1.5" fill="currentColor"></circle>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 15l-5-5L5 20"></path>
                        </svg>
                        <span>Gambar</span>
                        <span x-show="images.length > 0"
                              style="display: none;"
                              class="px-1.5 py-0.5 leading-none rounded-full bg-blue-600 text-white text-[10px] font-bold"
                              x-text="images.length"></span>
                    </button>

                    <button type="button"
                            @click="showVideo = !showVideo"
                            :class="(showVideo || videoFile || videoPath)
                                ? 'bg-blue-50 text-blue-700 border-blue-200'
                                : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100 hover:text-blue-600'"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border text-xs font-semibold transition-colors cursor-pointer">
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" />
                        </svg>
                        <span>Video</span>
                    </button>

                    @if(\App\Support\SafeSchema::hasTable('polls') && \App\Support\SafeSchema::hasTable('poll_options'))
                        <button type="button"
                                @click="$dispatch('toggle-create-poll')"
                                :class="showPoll
                                    ? 'bg-blue-50 text-blue-700 border-blue-200'
                                    : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100 hover:text-blue-600'"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border text-xs font-semibold transition-colors cursor-pointer">
                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                      d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                            </svg>
                            <span>Polling</span>
                        </button>
                    @endif
                </div>
            </div>

            <div class="flex items-center justify-between pt-4 border-t border-slate-100 shrink-0">
                <button type="submit"
                    formaction="{{ route('posts.drafts.store') }}"
                    formmethod="POST"
                    formnovalidate
                    data-submit-action="draft"
                    :disabled="submitting"
                    class="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200/90 rounded-xl shadow-2xs disabled:opacity-60 disabled:cursor-not-allowed transition-colors cursor-pointer">
                    <svg x-show="submitting && submitAction === 'draft'" class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24" style="display: none;">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                    </svg>
                    <span x-text="submitting && submitAction === 'draft' ? (isUploadingVideo ? 'Mengunggah video...' : 'Menyimpan...') : 'Simpan draft'">Simpan draft</span>
                </button>

                <div class="flex items-center gap-3">
                    <span class="text-[11px] text-slate-400 font-mono" x-text="content.length + ' / 500'">0 / 500</span>
                    <button type="submit"
                        data-submit-action="publish"
                        :disabled="submitting"
                        class="inline-flex items-center gap-1.5 px-5 py-2 bg-blue-600 hover:bg-blue-700 disabled:opacity-60 disabled:cursor-not-allowed text-white font-semibold text-xs rounded-xl shadow-sm transition-all active:scale-95">
                        <svg x-show="submitting && submitAction === 'publish'" class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24" style="display: none;">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                        </svg>
                        <span x-text="submitting && submitAction === 'publish' ? (isUploadingVideo ? 'Mengunggah video...' : 'Memposting...') : 'Posting'">Posting</span>
                    </button>
                </div>
            </div>

        </form>
    </div>
</div>


@php
    $isModalCommunity = old('_community_form') === 'modal';
@endphp

<div x-show="createCommunityOpen" x-transition:enter="transition ease-out duration-200"
    x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
    x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100"
    x-transition:leave-end="opacity-0"
    class="fixed inset-0 z-50 overflow-hidden bg-slate-900/50 backdrop-blur-xs p-4 sm:p-6 flex items-center justify-center"
    style="display: none;" x-data="modalCommunityForm()"
    x-init="{{ ($isModalCommunity && $errors->any()) ? 'createCommunityOpen = true' : '' }}">

    <div @click.away="createCommunityOpen = false"
        class="bg-white rounded-3xl max-w-lg w-full p-5 sm:p-6 shadow-2xl border border-slate-100 transform transition-all relative my-auto max-h-[calc(100vh-2rem)] sm:max-h-[calc(100vh-3rem)] flex flex-col overflow-hidden">

        <div class="flex items-center justify-between pb-3 border-b border-slate-100 shrink-0">
            <h3 class="text-base font-bold text-slate-900">Buat komunitas baru</h3>
            <button type="button" @click="createCommunityOpen = false"
                aria-label="Tutup modal"
                class="w-7 h-7 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center transition cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M6 6l12 12M18 6L6 18" stroke-width="2" stroke-linecap="round"></path>
                </svg>
            </button>
        </div>

        <form action="{{ route('communities.store') }}" method="POST" enctype="multipart/form-data"
            class="mt-3 space-y-3 overflow-y-auto overflow-x-hidden flex-1 min-w-0 overscroll-contain no-scrollbar">
            @csrf
            <input type="hidden" name="_community_form" value="modal">

            <div class="space-y-1.5">
                <label class="block text-xs font-bold text-slate-800">Tampilan Visual (Opsional)</label>

                <div class="rounded-2xl border border-slate-200 bg-slate-50 overflow-hidden shadow-2xs">
                    <div class="relative w-full bg-gradient-to-r from-blue-100 via-indigo-100 to-purple-100 overflow-hidden"
                         style="height: 84px; min-height: 84px; max-height: 84px;"
                         @dragover.prevent="isDraggingBanner = true"
                         @dragenter.prevent="isDraggingBanner = true"
                         @dragleave.prevent="isDraggingBanner = false"
                         @drop.prevent="handleBannerDrop($event)">

                        <input type="file" name="banner" x-ref="modalBannerInput"
                            accept="image/png,image/jpeg,image/webp" class="sr-only"
                            @change="handleBannerSelect($event)">

                        <template x-if="bannerPreview">
                            <img :src="bannerPreview" alt="Banner" class="w-full h-full object-cover"
                                 style="width: 100%; height: 100%; object-fit: cover;">
                        </template>

                        <div x-show="isDraggingBanner"
                            class="absolute inset-0 bg-blue-600/50 backdrop-blur-xs flex items-center justify-center text-white text-xs font-bold z-20"
                            style="display: none;">
                            Lepaskan untuk unggah banner
                        </div>

                        <div class="absolute top-2 right-2 z-10 flex items-center gap-1.5">
                            <button type="button" @click="$refs.modalBannerInput.click()"
                                class="px-2.5 py-1 rounded-lg bg-white/90 hover:bg-white text-slate-700 hover:text-blue-600 text-[10px] font-semibold backdrop-blur-xs shadow-xs border border-white/60 transition cursor-pointer">
                                <span x-text="bannerPreview ? 'Ganti Banner' : '+ Banner'"></span>
                            </button>
                            <button type="button" x-show="bannerPreview" @click="clearBanner()"
                                class="px-2 py-1 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-[10px] font-semibold shadow-xs transition cursor-pointer"
                                style="display: none;">
                                Hapus
                            </button>
                        </div>
                    </div>

                    <div class="px-4 pb-2.5 pt-0">
                        <div class="flex items-end justify-between gap-3 -mt-7 relative z-10">
                            <div class="flex items-end gap-3 min-w-0">
                                <div class="relative rounded-2xl bg-white p-1 shadow-md border border-slate-200 shrink-0"
                                     style="width: 58px; height: 58px; min-width: 58px; min-height: 58px; max-width: 58px; max-height: 58px;">

                                    <input type="file" name="avatar" x-ref="modalAvatarInput"
                                        accept="image/png,image/jpeg,image/webp" class="sr-only"
                                        @change="handleAvatarSelect($event)">

                                    <div class="w-full h-full rounded-xl overflow-hidden bg-blue-100 text-blue-700 flex items-center justify-center font-bold text-lg relative group cursor-pointer"
                                         style="width: 100%; height: 100%;"
                                         @click="$refs.modalAvatarInput.click()"
                                         @dragover.prevent="isDraggingAvatar = true"
                                         @dragenter.prevent="isDraggingAvatar = true"
                                         @dragleave.prevent="isDraggingAvatar = false"
                                         @drop.prevent="handleAvatarDrop($event)"
                                         title="Klik untuk memilih logo">

                                        <template x-if="avatarPreview">
                                            <img :src="avatarPreview" alt="Avatar" class="w-full h-full object-cover"
                                                 style="width: 100%; height: 100%; object-fit: cover;">
                                        </template>

                                        <template x-if="!avatarPreview">
                                            <span x-text="name && name.length >= 2 ? name.substring(0, 2).toUpperCase() : 'C/'"></span>
                                        </template>

                                        <div class="absolute inset-0 bg-slate-900/40 text-white flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity"
                                             :class="isDraggingAvatar ? 'opacity-100 bg-blue-600/60' : ''">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"></path>
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                            </svg>
                                        </div>
                                    </div>
                                </div>

                                <div class="min-w-0 pb-0.5">
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-xs font-bold text-slate-800">Logo</span>
                                        <span class="text-[10px] text-slate-400">· maks 2 MB</span>
                                    </div>
                                    <div class="flex items-center gap-2 mt-0.5">
                                        <button type="button" @click="$refs.modalAvatarInput.click()"
                                            class="text-xs font-semibold text-blue-600 hover:underline cursor-pointer">
                                            <span x-text="avatarPreview ? 'Ganti logo' : '+ Unggah logo'"></span>
                                        </button>
                                        <span x-show="avatarPreview" class="text-slate-300">·</span>
                                        <button type="button" x-show="avatarPreview" @click="clearAvatar()"
                                            class="text-xs font-semibold text-rose-600 hover:underline cursor-pointer"
                                            style="display: none;">
                                            Hapus
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <p x-show="avatarError" x-text="avatarError" class="text-xs text-rose-600 font-medium mt-1.5" style="display: none;"></p>
                        <p x-show="bannerError" x-text="bannerError" class="text-xs text-rose-600 font-medium mt-1.5" style="display: none;"></p>
                    </div>
                </div>

                @error('avatar')
                    <p class="text-xs text-rose-600 mt-1">{{ $message }}</p>
                @enderror
                @error('banner')
                    <p class="text-xs text-rose-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-800 mb-1.5">Tipe Komunitas</label>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5" x-data="{ isPrivate: @js($isModalCommunity ? (string) old('is_private', '0') : '0') }">
                    <label
                        :class="isPrivate === '0' ? 'border-blue-500 bg-blue-50/30 ring-1 ring-blue-500' : 'border-slate-200 bg-slate-50'"
                        class="flex items-start gap-2.5 p-3 border rounded-xl cursor-pointer transition">
                        <input type="radio" name="is_private" value="0" x-model="isPrivate"
                            class="mt-0.5 text-blue-600 focus:ring-0">
                        <div>
                            <div class="flex items-center gap-1.5 text-xs font-bold text-slate-800">
                                <svg class="w-3.5 h-3.5 text-blue-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9" />
                                </svg>
                                <span>Publik</span>
                            </div>
                            <p class="text-[10px] text-slate-500 mt-0.5 leading-normal">Bisa dilihat dan diikuti oleh siapa saja.</p>
                        </div>
                    </label>

                    <label
                        :class="isPrivate === '1' ? 'border-blue-500 bg-blue-50/30 ring-1 ring-blue-500' : 'border-slate-200 bg-slate-50'"
                        class="flex items-start gap-2.5 p-3 border rounded-xl cursor-pointer transition">
                        <input type="radio" name="is_private" value="1" x-model="isPrivate"
                            class="mt-0.5 text-blue-600 focus:ring-0">
                        <div>
                            <div class="flex items-center gap-1.5 text-xs font-bold text-slate-800">
                                <svg class="w-3.5 h-3.5 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                </svg>
                                <span>Privat</span>
                            </div>
                            <p class="text-[10px] text-slate-500 mt-0.5 leading-normal">Hanya anggota terdaftar yang bisa melihat postingan.</p>
                        </div>
                    </label>
                </div>
            </div>

            @include('communities.partials.name-field', ['showError' => $isModalCommunity])

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">
                    Kategori komunitas
                </label>

                <select name="category" required
                    class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 focus:outline-none focus:border-blue-500 focus:bg-white transition-colors">
                    <option value="">Pilih kategori</option>
                    @foreach (['Teknologi', 'Akademik', 'Kampus', 'Data', 'Karier'] as $category)
                        <option value="{{ $category }}" @selected(($isModalCommunity ? old('category') : null) === $category)>
                            {{ $category }}
                        </option>
                    @endforeach
                </select>
                @if($isModalCommunity && $errors->has('category'))
                    <p class="text-xs text-rose-600 mt-1">{{ $errors->first('category') }}</p>
                @endif
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-800 mb-1">Deskripsi (opsional)</label>
                <textarea name="description" rows="2"
                    placeholder="Diskusi Laravel, Eloquent, dan arsitektur aplikasi web modern."
                    class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 focus:outline-none focus:border-blue-500 focus:bg-white transition-colors resize-none">{{ $isModalCommunity ? old('description') : '' }}</textarea>
                @if($isModalCommunity && $errors->has('description'))
                    <p class="text-xs text-rose-600 mt-1">{{ $errors->first('description') }}</p>
                @endif
            </div>

            <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-100">
                <button type="button" @click="createCommunityOpen = false"
                    class="px-5 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800 rounded-full bg-slate-100 hover:bg-slate-200 transition cursor-pointer">
                    Batal
                </button>
                <button type="submit" :disabled="checking || !isAvailable"
                    class="px-6 py-2 rounded-full bg-blue-600 hover:bg-blue-700 disabled:bg-slate-300 disabled:cursor-not-allowed text-white font-semibold text-xs shadow-xs transition cursor-pointer">
                    Buat Komunitas
                </button>
            </div>

        </form>
    </div>
</div>


<script>
    function postImageUpload() {
        const MAX_BYTES = 2 * 1024 * 1024;
        const MAX_IMAGES = 5;
        const ALLOWED = ['image/png', 'image/jpeg', 'image/webp'];

        return {
            images: [],
            error: '',
            isDragging: false,

            processFiles(files) {
                this.error = '';

                for (const file of Array.from(files || [])) {
                    if (this.images.length >= MAX_IMAGES) {
                        this.error = 'Maksimal 5 gambar dalam satu postingan.';
                        break;
                    }

                    if (!ALLOWED.includes(file.type)) {
                        this.error = 'Format gambar harus PNG, JPG, atau WEBP.';
                        continue;
                    }

                    if (file.size > MAX_BYTES) {
                        this.error = 'Ukuran setiap gambar maksimal 2 MB.';
                        continue;
                    }

                    this.images.push({
                        file: file,
                        url: URL.createObjectURL(file)
                    });
                }

                this.syncFiles();
            },

            syncFiles() {
                const dataTransfer = new DataTransfer();

                this.images.forEach(item => {
                    dataTransfer.items.add(item.file);
                });

                if (this.$refs.file) {
                    this.$refs.file.files = dataTransfer.files;
                }
            },

            pick(event) {
                this.processFiles(event.target.files);
            },

            drop(event) {
                this.isDragging = false;
                const files = event.dataTransfer?.files;
                if (!files || files.length === 0) {
                    this.error = 'Gambar tidak terbaca sebagai file. Simpan gambar terlebih dahulu lalu unggah.';
                    return;
                }
                this.processFiles(files);
            },

            removeImage(index) {
                URL.revokeObjectURL(this.images[index].url);
                this.images.splice(index, 1);
                this.syncFiles();
                this.error = '';
            }
        };
    }
</script>


<script>
    function modalCommunityForm() {
        return {
            bannerExpanded: false,
            ...window.communityNameChecker({
                initialName: @js($isModalCommunity ? old('name', '') : ''),
                checkUrl: @js(route('communities.check-name')),
            }),
            ...window.communityVisualUpload({
                avatarInputRef: 'modalAvatarInput',
                bannerInputRef: 'modalBannerInput',
            }),

            init() {
                this.initNameChecker();
            },
        };
    }
</script>

@auth
    <x-report-modal />
@endauth

@guest
    @include('auth.modals')
@endguest
