<!-- ================= ZONA BERBAHAYA: HAPUS KOMUNITAS ================= -->
@can('delete', $community)
    <div class="bg-rose-50/60 border border-rose-100 rounded-3xl p-5 flex items-center justify-between gap-4">
        <div>
            <h4 class="text-xs font-bold text-rose-700">Hapus komunitas</h4>
            <p class="text-[11px] text-slate-500 mt-0.5">Semua postingan, komentar, dan data komunitas akan dihapus secara permanen.</p>
        </div>
        <button type="button" @click="deleteModalOpen = true"
            class="px-5 py-2 bg-rose-100 hover:bg-rose-200 text-rose-700 font-bold text-xs rounded-full transition shrink-0 cursor-pointer">
            Hapus
        </button>
    </div>

    <div x-show="deleteModalOpen"
        class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
        style="display: none;">
        <div @click.away="deleteModalOpen = false"
            class="bg-white rounded-3xl max-w-sm w-full p-6 shadow-2xl border border-slate-100 transform transition-all text-left">
            <h3 class="text-base font-bold text-slate-900">Hapus c/{{ $community->name }}?</h3>
            <p class="text-xs text-slate-500 mt-2 leading-relaxed">
                Seluruh postingan dan komentar di komunitas ini ikut terhapus permanen. Tindakan ini tidak dapat
                dibatalkan.
            </p>
            <div class="flex items-center justify-end gap-2.5 mt-5">
                <button type="button" @click="deleteModalOpen = false"
                    class="px-5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs rounded-full transition cursor-pointer">
                    Batal
                </button>
                <form action="{{ route('communities.destroy', $community->name) }}" method="POST">
                    @csrf
                    @method('DELETE')
                    <button type="submit"
                        class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white font-semibold text-xs rounded-full shadow-xs transition cursor-pointer">
                        Ya, hapus
                    </button>
                </form>
            </div>
        </div>
    </div>
@endcan
