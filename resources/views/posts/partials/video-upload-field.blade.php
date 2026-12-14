@props([
    'label' => 'Video (Opsional)',
    'replaceHint' => false,
])

<div>
    <label class="block text-xs font-semibold text-slate-700 mb-1.5">
        {{ $label }}
    </label>

    <input type="hidden" name="video_path" x-ref="videoPathInput" :value="videoPath">
    <input type="hidden" name="video_mime_type" x-ref="videoMimeTypeInput" :value="videoMimeType">
    <input type="hidden" name="video_size" x-ref="videoSizeInput" :value="videoSize">
    <input type="hidden" name="video_upload_token" x-ref="videoUploadTokenInput" :value="videoUploadToken">

    <input type="file"
           x-ref="videoFile"
           accept="video/mp4,video/webm,video/quicktime,.mp4,.webm,.mov"
           class="sr-only"
           @change="pickVideo($event)">

    <div x-show="!videoFile && !videoPath"
         @click="$refs.videoFile.click()"
         @dragover.prevent="isDraggingVideo = true"
         @dragenter.prevent="isDraggingVideo = true"
         @dragleave.prevent="isDraggingVideo = false"
         @drop.prevent="dropVideo($event)"
         :class="isDraggingVideo
             ? 'border-blue-500 bg-blue-50/70 ring-2 ring-blue-300/40'
             : 'border-slate-200 hover:border-blue-400 bg-slate-50 hover:bg-blue-50/20'"
         class="border-2 border-dashed rounded-xl p-4 text-center cursor-pointer transition-all">
        <div class="pointer-events-none flex flex-wrap items-center justify-center gap-1.5">
            <svg class="w-4 h-4 text-blue-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" />
            </svg>
            <span class="text-xs font-semibold text-slate-700">
                Pilih 1 video atau seret ke sini
            </span>
            <span class="text-[11px] text-slate-400">
                (MP4, WebM, MOV, maks 50 MB)
            </span>
        </div>
    </div>

    @if ($replaceHint)
        <p class="text-[11px] text-slate-400 mt-1">
            Jika memilih video baru, video sebelumnya akan digantikan secara otomatis.
        </p>
    @endif

    <div x-show="videoFile || videoPath" style="display: none;"
         class="mt-2.5 rounded-xl border border-slate-200 bg-slate-50 p-3 space-y-2.5">
        <template x-if="videoPreviewUrl">
            <video :src="videoPreviewUrl"
                   controls
                   playsinline
                   class="w-full max-h-56 rounded-lg bg-black border border-slate-200"></video>
        </template>

        <template x-if="!videoPreviewUrl && videoPath">
            <div class="flex items-center gap-2 rounded-lg bg-emerald-50 border border-emerald-200 px-3 py-2 text-[11px] font-medium text-emerald-700">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                </svg>
                <span>Video sudah terunggah ke Backblaze B2 dan siap dikirim.</span>
            </div>
        </template>

        <div class="flex items-center justify-between gap-3 text-xs">
            <div class="min-w-0">
                <p class="font-semibold text-slate-700 truncate" x-text="videoFileName || 'Video terpilih'"></p>
                <p class="text-[11px] text-slate-400" x-show="videoFileSizeText" x-text="videoFileSizeText"></p>
            </div>

            <button type="button"
                    x-show="!isUploadingVideo"
                    @click="removeVideo()"
                    class="px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-600 text-[11px] font-semibold shrink-0 transition-colors cursor-pointer">
                Hapus video
            </button>
        </div>

        <div x-show="isUploadingVideo" style="display: none;" class="space-y-1.5">
            <div class="flex items-center justify-between text-[11px]">
                <span class="font-semibold text-blue-600"
                      x-text="'Mengunggah video ke Backblaze B2... ' + uploadProgress + '%'"></span>
                <button type="button"
                        @click="cancelVideoUpload()"
                        class="font-semibold text-rose-600 hover:underline cursor-pointer">
                    Batalkan
                </button>
            </div>
            <div class="w-full h-2 rounded-full bg-slate-200 overflow-hidden">
                <div class="h-full bg-blue-600 transition-all duration-150"
                     :style="'width: ' + uploadProgress + '%'"></div>
            </div>
        </div>
    </div>

    <p class="text-[11px] text-red-600 font-medium mt-1"
       x-show="videoError" x-text="videoError" style="display: none;"></p>

    @error('video_path')
        <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>
    @enderror
    @error('video_upload_token')
        <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>
    @enderror
    @error('video_size')
        <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>
    @enderror
</div>
