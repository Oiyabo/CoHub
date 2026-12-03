<!-- ================= FORM KHUSUS MODERATOR (TENTANG KOMUNITAS SAJA) ================= -->
<div class="bg-purple-50/70 border border-purple-200/80 rounded-2xl p-4 text-xs text-purple-800 leading-relaxed">
    Sebagai <strong>Moderator</strong>, Anda dapat memperbarui bagian <strong>Tentang Komunitas</strong> (cerita, pedoman, tautan) serta <strong>Aturan Komunitas</strong> di panel kanan. Pengaturan identitas utama, privasi, daftar moderator, dan penghapusan komunitas hanya tersedia untuk Pembuat Komunitas atau Admin.
</div>

<form action="{{ route('communities.about.update', $community->name) }}" method="POST" class="space-y-5">
    @csrf
    @method('PUT')

    <div class="bg-white rounded-3xl p-6 sm:p-7 border border-slate-100 shadow-xs space-y-6">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 bg-slate-50/80 p-4 rounded-2xl border border-slate-100">
            <div>
                <span class="block text-[11px] font-semibold text-slate-400">Nama Komunitas</span>
                <span class="text-xs font-bold text-slate-800">c/{{ $community->name }}</span>
            </div>
            <div>
                <span class="block text-[11px] font-semibold text-slate-400">Kategori</span>
                <span class="text-xs font-bold text-slate-800">{{ $community->category ?? '-' }}</span>
            </div>
        </div>

        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5">Deskripsi Lengkap / Cerita Komunitas</label>
            <textarea name="content" rows="4"
                placeholder="Tuliskan latar belakang terbentuknya komunitas, topik apa saja yang dibahas, dan siapa saja yang cocok bergabung..."
                class="w-full px-3.5 py-2.5 bg-white border border-slate-200 rounded-xl text-xs text-slate-800 focus:outline-none focus:border-blue-500 leading-relaxed resize-none">{{ old('content', is_array($community->about) ? ($community->about['content'] ?? $community->about['description'] ?? '') : ($community->about ?? $community->description)) }}</textarea>
            @error('content')
                <p class="text-xs text-rose-600 mt-1">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5">Pedoman &amp; Nilai Komunitas <span class="font-normal text-slate-400">(Opsional)</span></label>
            <textarea name="guidelines" rows="3"
                class="w-full px-3.5 py-2.5 bg-white border border-slate-200 rounded-xl text-xs text-slate-800 focus:outline-none focus:border-blue-500 leading-relaxed resize-none">{{ old('guidelines', is_array($community->about) ? ($community->about['guidelines'] ?? '') : '') }}</textarea>
            @error('guidelines')
                <p class="text-xs text-rose-600 mt-1">{{ $message }}</p>
            @enderror
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Website Resmi / Blog</label>
                <input type="url" name="website"
                    value="{{ old('website', is_array($community->about) ? ($community->about['website'] ?? '') : '') }}"
                    class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs text-slate-800 focus:outline-none focus:border-blue-500">
                @error('website')
                    <p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Server Discord</label>
                <input type="url" name="discord"
                    value="{{ old('discord', is_array($community->about) ? ($community->about['discord'] ?? '') : '') }}"
                    class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs text-slate-800 focus:outline-none focus:border-blue-500">
                @error('discord')
                    <p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>
                @enderror
            </div>
            <div class="sm:col-span-2">
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">GitHub / Forum / Akun Media Sosial</label>
                <input type="url" name="github"
                    value="{{ old('github', is_array($community->about) ? ($community->about['github'] ?? '') : '') }}"
                    class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs text-slate-800 focus:outline-none focus:border-blue-500">
                @error('github')
                    <p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>
                @enderror
            </div>
        </div>
    </div>

    <div class="flex items-center justify-end gap-3 pt-2">
        <a href="{{ route('communities.show', $community->name) }}"
            class="px-5 py-2.5 text-xs font-semibold text-slate-600 hover:text-slate-800 transition">Batal</a>
        <button type="submit"
            class="px-7 py-2.5 rounded-full bg-blue-600 hover:bg-blue-700 active:scale-95 text-white font-semibold text-xs shadow-xs transition cursor-pointer">
            Simpan Tentang Komunitas
        </button>
    </div>
</form>
