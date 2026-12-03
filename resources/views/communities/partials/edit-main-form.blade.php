<!-- ================= FORM UTAMA (SATU CARD UTUH UNTUK CREATOR / ADMIN) ================= -->
<form id="community-edit-form" action="{{ route('communities.update', $community->name) }}" method="POST"
    enctype="multipart/form-data" onsubmit="syncSidebarInputsBeforeSubmit(this)" class="space-y-5">
    @csrf
    @method('PUT')

    <input type="hidden" name="is_private" :value="isPrivate">

    <div x-data="window.communityVisualUpload({
            initialAvatar: @js($community->avatar_url),
            initialBanner: @js($community->banner_url),
            avatarInputRef: 'editAvatarInput',
            bannerInputRef: 'editBannerInput',
        })"
        class="bg-white rounded-3xl p-6 sm:p-7 border border-slate-100 shadow-xs space-y-6">

        <!-- 1. TAMPILAN VISUAL -->
        <div class="space-y-1.5">
            <label class="block text-xs font-bold text-slate-800">Tampilan Visual</label>

            <div class="rounded-2xl border border-slate-200 bg-slate-50 overflow-hidden shadow-2xs">
                <div class="relative w-full bg-gradient-to-r from-blue-100 via-indigo-100 to-purple-100 overflow-hidden"
                     style="height: 125px; min-height: 125px; max-height: 125px;"
                     @dragover.prevent="isDraggingBanner = true"
                     @dragenter.prevent="isDraggingBanner = true"
                     @dragleave.prevent="isDraggingBanner = false"
                     @drop.prevent="handleBannerDrop($event)">

                    <input type="file" name="banner" x-ref="editBannerInput"
                        accept="image/png,image/jpeg,image/webp" class="sr-only"
                        @change="handleBannerSelect($event)">

                    <template x-if="bannerPreview">
                        <img :src="bannerPreview" alt="Banner" class="w-full h-full object-cover">
                    </template>

                    <div x-show="isDraggingBanner"
                        class="absolute inset-0 bg-blue-600/50 backdrop-blur-xs flex items-center justify-center text-white text-xs font-bold z-20"
                        style="display: none;">
                        Lepaskan untuk unggah banner
                    </div>

                    <div class="absolute top-2.5 right-2.5 z-10 flex items-center gap-1.5">
                        <button type="button" @click="$refs.editBannerInput.click()"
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

                <div class="px-4 pb-3 pt-0">
                    <div class="flex items-end justify-between gap-3 -mt-9 relative z-10">
                        <div class="flex items-end gap-3 min-w-0">
                            <div class="relative rounded-2xl bg-white p-1 shadow-md border border-slate-200 shrink-0"
                                 style="width: 72px; height: 72px; min-width: 72px; min-height: 72px; max-width: 72px; max-height: 72px;">

                                <input type="file" name="avatar" x-ref="editAvatarInput"
                                    accept="image/png,image/jpeg,image/webp" class="sr-only"
                                    @change="handleAvatarSelect($event)">

                                <div class="w-full h-full rounded-xl overflow-hidden bg-blue-100 text-blue-700 flex items-center justify-center font-bold text-lg relative group cursor-pointer"
                                     @click="$refs.editAvatarInput.click()"
                                     @dragover.prevent="isDraggingAvatar = true"
                                     @dragenter.prevent="isDraggingAvatar = true"
                                     @dragleave.prevent="isDraggingAvatar = false"
                                     @drop.prevent="handleAvatarDrop($event)"
                                     title="Klik untuk memilih logo">

                                    <template x-if="avatarPreview">
                                        <img :src="avatarPreview" alt="Avatar" class="w-full h-full object-cover">
                                    </template>

                                    <template x-if="!avatarPreview">
                                        <span>{{ strtoupper(substr($community->name, 0, 2)) }}</span>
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
                                    <span class="text-xs font-bold text-slate-800">Logo / Avatar Komunitas</span>
                                    <span class="text-[10px] text-slate-400">&bull; maks 2 MB</span>
                                </div>
                                <div class="flex items-center gap-2 mt-0.5">
                                    <button type="button" @click="$refs.editAvatarInput.click()"
                                        class="text-xs font-semibold text-blue-600 hover:underline cursor-pointer">
                                        <span x-text="avatarPreview ? 'Ganti logo' : '+ Unggah logo'"></span>
                                    </button>
                                    <span x-show="avatarPreview" class="text-slate-300">&bull;</span>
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

        <!-- 2. NAMA KOMUNITAS & KATEGORI KOMUNITAS -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div x-data="{
                    commName: @js(old('name', $community->name)),
                    initialName: @js($community->name),
                    checking: false,
                    isAvailable: true,
                    statusText: 'Unik',
                    checkCommunityName() {
                        const val = this.commName.trim().toLowerCase();
                        if (val === this.initialName.toLowerCase()) {
                            this.isAvailable = true;
                            this.statusText = 'Unik';
                            return;
                        }
                        if (val.length < 3) {
                            this.isAvailable = false;
                            this.statusText = 'Min. 3';
                            return;
                        }
                        this.checking = true;
                        fetch(`{{ route('communities.check-name') }}?name=${encodeURIComponent(val)}&current_id={{ $community->id }}`)
                            .then(r => r.json())
                            .then(d => {
                                this.isAvailable = d.available;
                                this.statusText = d.available ? 'Tersedia' : 'Dipakai';
                            })
                            .catch(() => {
                                this.isAvailable = true;
                                this.statusText = '';
                            })
                            .finally(() => { this.checking = false; });
                    }
                }">
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Nama komunitas</label>
                <div class="relative flex items-center">
                    <span class="absolute left-3.5 text-xs text-slate-400 font-semibold">c/</span>
                    <input type="text" name="name" x-model="commName" @input.debounce.350ms="checkCommunityName()" required
                        class="w-full pl-8 pr-24 py-2.5 bg-white border border-slate-200 rounded-xl text-xs text-slate-800 focus:outline-none focus:border-blue-500">
                    <span x-show="checking" class="absolute right-3 text-[10px] text-slate-400" style="display: none;">Cek...</span>
                    <span x-show="!checking && statusText"
                        :class="isAvailable ? 'bg-emerald-50 text-emerald-600' : 'bg-rose-50 text-rose-600'"
                        class="absolute right-3 px-2 py-0.5 rounded-md text-[10px] font-semibold flex items-center gap-1">
                        <span x-text="statusText"></span>
                    </span>
                </div>
                @error('name')
                    <p class="text-xs text-rose-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Kategori komunitas</label>
                <select name="category" required
                    class="w-full px-3.5 py-2.5 bg-white border border-slate-200 rounded-xl text-xs text-slate-800 focus:outline-none focus:border-blue-500">
                    <option value="">Pilih kategori</option>
                    @foreach (['Teknologi', 'Akademik', 'Kampus', 'Data', 'Karier'] as $category)
                        <option value="{{ $category }}"
                            @selected(old('category', $community->category) === $category)>
                            {{ $category }}
                        </option>
                    @endforeach
                </select>
                @error('category')
                    <p class="text-xs text-rose-600 mt-1">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <!-- 3. DESKRIPSI SINGKAT -->
        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5">Deskripsi Ringkas</label>
            <textarea name="description" rows="2" placeholder="Ringkasan singkat tentang apa topik utama komunitas ini..."
                class="w-full px-3.5 py-2.5 bg-white border border-slate-200 rounded-xl text-xs text-slate-800 focus:outline-none focus:border-blue-500 resize-none leading-relaxed">{{ old('description', $community->description) }}</textarea>
            <p class="text-[11px] text-slate-400 mt-1">Ditampilkan pada kartu daftar komunitas dan ringkasan header.</p>
            @error('description')
                <p class="text-xs text-rose-600 mt-1">{{ $message }}</p>
            @enderror
        </div>

        <div class="border-t border-slate-100"></div>

        <!-- 4. DESKRIPSI LENGKAP / CERITA KOMUNITAS (TENTANG) -->
        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5">
                Deskripsi Lengkap / Cerita Komunitas
            </label>
            <textarea name="content" rows="4"
                placeholder="Tuliskan latar belakang terbentuknya komunitas, topik apa saja yang dibahas, dan siapa saja yang cocok bergabung..."
                class="w-full px-3.5 py-2.5 bg-white border border-slate-200 rounded-xl text-xs text-slate-800 focus:outline-none focus:border-blue-500 leading-relaxed resize-none">{{ old('content', is_array($community->about) ? ($community->about['content'] ?? $community->about['description'] ?? '') : ($community->about ?? $community->description)) }}</textarea>
            <p class="text-[11px] text-slate-400 mt-1">Isi utama pada tab 'Tentang' dan sidebar informasi komunitas.</p>
            @error('content')
                <p class="text-xs text-rose-600 mt-1">{{ $message }}</p>
            @enderror
        </div>

        <!-- 5. PEDOMAN & NILAI KOMUNITAS -->
        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5">
                Pedoman & Nilai Komunitas <span class="font-normal text-slate-400">(Opsional)</span>
            </label>
            <textarea name="guidelines" rows="3"
                placeholder="Contoh: Menjunjung tinggi rasa saling menghargai, terbuka terhadap pemula, dan fokus pada kolaborasi positif..."
                class="w-full px-3.5 py-2.5 bg-white border border-slate-200 rounded-xl text-xs text-slate-800 focus:outline-none focus:border-blue-500 leading-relaxed resize-none">{{ old('guidelines', is_array($community->about) ? ($community->about['guidelines'] ?? '') : '') }}</textarea>
            <p class="text-[11px] text-slate-400 mt-1">Panduan umum kultur dan etika interaksi bagi setiap anggota.</p>
            @error('guidelines')
                <p class="text-xs text-rose-600 mt-1">{{ $message }}</p>
            @enderror
        </div>

        <div class="border-t border-slate-100"></div>

        <!-- 6. TAUTAN EKSTERNAL & SOSIAL -->
        <div>
            <h4 class="text-xs font-bold text-slate-800 mb-3">Tautan Eksternal & Sosial (Opsional)</h4>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Website Resmi / Blog</label>
                    <input type="url" name="website"
                        value="{{ old('website', is_array($community->about) ? ($community->about['website'] ?? '') : '') }}"
                        placeholder="https://contoh-komunitas.com"
                        class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs text-slate-800 focus:outline-none focus:border-blue-500">
                    @error('website')
                        <p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Server Discord</label>
                    <input type="url" name="discord"
                        value="{{ old('discord', is_array($community->about) ? ($community->about['discord'] ?? '') : '') }}"
                        placeholder="https://discord.gg/kode-invite"
                        class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs text-slate-800 focus:outline-none focus:border-blue-500">
                    @error('discord')
                        <p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>
                    @enderror
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">GitHub / Forum / Akun Media Sosial</label>
                    <input type="url" name="github"
                        value="{{ old('github', is_array($community->about) ? ($community->about['github'] ?? '') : '') }}"
                        placeholder="https://github.com/organisasi-komunitas"
                        class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs text-slate-800 focus:outline-none focus:border-blue-500">
                    @error('github')
                        <p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </div>
    </div>

    <div class="flex items-center justify-end gap-3 pt-2">
        <a href="{{ route('communities.show', $community->name) }}"
            class="px-5 py-2.5 text-xs font-semibold text-slate-600 hover:text-slate-800 transition">
            Batal
        </a>
        <button type="submit"
            class="px-7 py-2.5 rounded-full bg-blue-600 hover:bg-blue-700 active:scale-95 text-white font-semibold text-xs shadow-xs transition cursor-pointer">
            Simpan Seluruh Perubahan
        </button>
    </div>
</form>
