
<x-app-layout>
    <div class="space-y-4">
        <x-flash-status />

        <div class="bg-white rounded-2xl p-6 border border-slate-200 shadow-2xs"
             x-data="{
                content: @js(old('content', $post->content)),
                selectedImages: [],
                ...postVideoUpload({
                    presignUrl: @js(route('posts.video.presign')),
                    discardUrl: @js(route('posts.video.discard')),
                    maxBytes: {{ \App\Services\VideoService::MAX_BYTES }},
                    initialPath: @js(old('video_path', '')),
                    initialMimeType: @js(old('video_mime_type', '')),
                    initialSize: @js(old('video_size', '')),
                    initialToken: @js(old('video_upload_token', '')),
                    defaultAction: 'save',
                })
             }">

            <h1 class="text-base font-bold text-slate-800">Edit postingan</h1>
            <p class="text-xs text-slate-400 mt-0.5">{{ $post->community ? 'c/'.$post->community->name : 'Postingan umum' }}</p>

            <form method="POST" action="{{ route('posts.update', $post) }}" enctype="multipart/form-data"
                  @submit="handlePostSubmit($event)"
                  @pageshow.window="submitting = false; isUploadingVideo = false;"
                  class="mt-4 space-y-4">
                @csrf
                @method('PATCH')

                <div>
                    <label for="title" class="block text-xs font-semibold text-slate-700 mb-1">Judul</label>
                    <input id="title" type="text" name="title" value="{{ old('title', $post->title) }}" maxlength="255"
                           class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 focus:outline-none focus:border-blue-500 focus:bg-white transition-colors">
                    @error('title')
                        <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="content" class="block text-xs font-semibold text-slate-700 mb-1">Isi diskusi</label>
                    <textarea id="content" name="content" rows="6" maxlength="500" x-model="content"
                              class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 focus:outline-none focus:border-blue-500 focus:bg-white transition-colors resize-none"></textarea>
                    @error('content')
                        <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Gambar yang sudah tersimpan -->
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-2">Gambar saat ini</label>

                    <div class="flex flex-wrap gap-3">
                        @if ($post->image_url)
                            <div class="w-28">
                                <img src="{{ $post->image_url }}" alt="Gambar lama"
                                     class="w-28 h-28 rounded-xl border border-slate-200 object-cover">

                                <p class="text-[10px] text-slate-400 mt-1">Gambar lama</p>

                                <label class="flex items-center gap-1.5 text-[10px] text-red-600 mt-2 cursor-pointer">
                                    <input type="checkbox"
                                           name="remove_image"
                                           value="1"
                                           class="rounded border-slate-300">
                                    Hapus gambar
                                </label>
                            </div>
                        @endif

                        @php
                            $existingImages = \App\Support\SafeSchema::hasTable('post_images') ? $post->images : collect();
                        @endphp

                        @foreach ($existingImages as $image)
                            <div class="w-28">
                                <img src="{{ $image->image_url }}"
                                     alt="Gambar postingan"
                                     class="w-28 h-28 rounded-xl border border-slate-200 object-cover">

                                <label class="flex items-center gap-1.5 text-[10px] text-red-600 mt-2 cursor-pointer">
                                    <input type="checkbox"
                                           name="remove_images[]"
                                           value="{{ $image->id }}"
                                           class="rounded border-slate-300">
                                    Hapus gambar
                                </label>
                            </div>
                        @endforeach
                    </div>

                    @if (!$post->image_url && $existingImages->isEmpty())
                        <p class="text-[11px] text-slate-400">Belum ada gambar.</p>
                    @endif

                    @error('remove_image')
                        <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Tambah gambar baru -->
                <div>
                    <label for="images" class="block text-xs font-semibold text-slate-700 mb-1.5">
                        Tambahkan gambar
                    </label>

                    <input id="images"
                           type="file"
                           name="images[]"
                           accept="image/png,image/jpeg,image/webp"
                           multiple
                           @change="selectedImages = Array.from($event.target.files)"
                           class="block w-full text-xs text-slate-500 file:mr-3 file:px-3.5 file:py-2 file:rounded-xl file:border file:border-slate-200 file:bg-slate-100 file:text-xs file:font-semibold file:text-slate-700 hover:file:bg-slate-200">

                    <p class="text-[11px] text-slate-400 mt-1">
                        Bisa memilih beberapa gambar. Maksimal 5 gambar keseluruhan, PNG/JPG/WEBP, masing-masing maks 2 MB.
                    </p>

                    <template x-if="selectedImages.length > 0">
                        <div class="mt-2">
                            <p class="text-[11px] font-semibold text-slate-600 mb-1">File yang dipilih:</p>
                            <template x-for="(file, index) in selectedImages" :key="index">
                                <p class="text-[11px] text-slate-500" x-text="(index + 1) + '. ' + file.name"></p>
                            </template>
                        </div>
                    </template>

                    @error('images')
                        <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>
                    @enderror

                    @error('images.*')
                        <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                @php
                    $hasExistingVideo = \App\Support\SafeSchema::hasColumn('posts', 'video_path') && $post->hasVideo();
                @endphp

                @if ($hasExistingVideo)
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-2">Video saat ini</label>
                        <x-post-video :post="$post" />
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-[11px] text-slate-400">
                                {{ $post->formatted_video_size ? 'Ukuran: ' . $post->formatted_video_size : 'Video terlampir' }}
                            </span>
                            <label class="flex items-center gap-1.5 text-[11px] text-red-600 cursor-pointer">
                                <input type="checkbox"
                                       name="remove_video"
                                       value="1"
                                       @checked(old('remove_video'))
                                       class="rounded border-slate-300">
                                Hapus video saat ini
                            </label>
                        </div>
                        @error('remove_video')
                            <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                @endif

                @include('posts.partials.video-upload-field', [
                    'label' => $hasExistingVideo ? 'Ganti video (Opsional)' : 'Video (Opsional)',
                    'replaceHint' => $hasExistingVideo,
                ])

                <x-poll-form :post="$post" />

                <div class="flex items-center justify-between pt-4 border-t border-slate-100">
                    <a href="{{ route('posts.show', $post) }}"
                       class="px-4 py-2 text-xs font-semibold text-slate-500 hover:text-slate-800 transition-colors">
                        Batal
                    </a>

                    <div class="flex items-center gap-3">
                        <span class="text-[11px] text-slate-400 font-mono"
                            x-text="content.length + ' / 500'"></span>

                        <button type="submit"
                                data-submit-action="save"
                                :disabled="submitting"
                                class="inline-flex items-center gap-1.5 px-5 py-2 bg-slate-100 hover:bg-slate-200 disabled:opacity-60 disabled:cursor-not-allowed text-slate-700 font-semibold text-xs rounded-xl transition-all">
                            <svg x-show="submitting && submitAction === 'save'" class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24" style="display: none;">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                            </svg>
                            <span x-text="submitting && submitAction === 'save' ? (isUploadingVideo ? 'Mengunggah video...' : 'Menyimpan...') : 'Simpan perubahan'">Simpan perubahan</span>
                        </button>

                        @if ($post->status === 'draft')
                            <button type="submit"
                                    name="action"
                                    value="publish"
                                    data-submit-action="publish"
                                    :disabled="submitting"
                                    onclick="return confirm('Publikasikan postingan ini?')"
                                    class="inline-flex items-center gap-1.5 px-5 py-2 bg-blue-600 hover:bg-blue-700 disabled:opacity-60 disabled:cursor-not-allowed text-white font-semibold text-xs rounded-xl shadow-sm transition-all">
                                <svg x-show="submitting && submitAction === 'publish'" class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24" style="display: none;">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                </svg>
                                <span x-text="submitting && submitAction === 'publish' ? (isUploadingVideo ? 'Mengunggah video...' : 'Mempublikasikan...') : 'Publikasikan'">Publikasikan</span>
                            </button>
                        @endif
                    </div>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
