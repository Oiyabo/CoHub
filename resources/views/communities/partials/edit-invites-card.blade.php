@can('manageInvites', $community)
    <div id="invite-section" class="bg-white rounded-3xl p-6 sm:p-7 border border-slate-100 shadow-xs space-y-4"
        x-data="{ copied: false }">
        <div class="flex items-start justify-between gap-3 flex-wrap">
            <div>
                <div class="flex items-center gap-2">
                    <h3 class="text-sm font-bold text-slate-900">Link Undangan Komunitas</h3>
                    @if($community->is_private)
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                            Privat
                        </span>
                    @else
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                            Publik
                        </span>
                    @endif
                </div>
                <p class="text-xs text-slate-500 mt-1">
                    Hanya pemilik dan moderator komunitas yang dapat membuat atau mencabut link undangan ini.
                </p>
            </div>
        </div>

        @if($community->isClosed())
            <div class="p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-xs text-rose-700">
                Komunitas sedang ditutup oleh Administrator sehingga pembuatan link undangan dinonaktifkan sementara.
            </div>
        @else
            @if($activeInvite)
                <div class="p-4 rounded-2xl bg-blue-50/50 border border-blue-100 space-y-3">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <span class="text-[11px] font-bold text-blue-900">Tautan Undangan Aktif</span>
                        <span class="text-[11px] text-blue-700 font-medium">
                            {{ $activeInvite->expires_at ? 'Berlaku s.d. ' . $activeInvite->expires_at->format('d M Y, H:i') : 'Tanpa batas waktu' }}
                            @if($activeInvite->max_uses)
                                · Kuota {{ $activeInvite->uses_count }}/{{ $activeInvite->max_uses }}
                            @else
                                · {{ $activeInvite->uses_count }} kali dipakai
                            @endif
                        </span>
                    </div>

                    <div class="flex items-center gap-2">
                        <input type="text" readonly value="{{ $activeInvite->url }}"
                            class="flex-1 min-w-0 px-3.5 py-2.5 rounded-xl bg-white border border-blue-200 text-xs text-slate-700 font-mono truncate focus:outline-none">
                        <button type="button"
                            @click="navigator.clipboard.writeText('{{ $activeInvite->url }}'); copied = true; setTimeout(() => copied = false, 2000)"
                            class="px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs transition shrink-0 cursor-pointer">
                            <span x-text="copied ? 'Tersalin!' : 'Salin Link'">Salin Link</span>
                        </button>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-1">
                        <form action="{{ route('communities.invites.destroy', [$community->name, $activeInvite->id]) }}" method="POST"
                            onsubmit="return confirm('Cabut tautan undangan aktif ini? Link lama tidak akan bisa dipakai lagi.')">
                            @csrf
                            @method('DELETE')
                            <button type="submit"
                                class="px-3.5 py-1.5 rounded-full border border-rose-200 bg-white hover:bg-rose-50 text-rose-600 font-semibold text-[11px] transition cursor-pointer">
                                Cabut Link
                            </button>
                        </form>
                    </div>
                </div>
            @endif

            <form action="{{ route('communities.invites.store', $community->name) }}" method="POST"
                class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end pt-1">
                @csrf
                <div>
                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Masa Berlaku</label>
                    <select name="expiry"
                        class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs text-slate-800 focus:outline-none focus:border-blue-500">
                        <option value="1d">1 Hari</option>
                        <option value="7d" selected>7 Hari (Default)</option>
                        <option value="30d">30 Hari</option>
                        <option value="never">Tanpa Batas Waktu</option>
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Batas Pengguna (Opsional)</label>
                    <input type="number" name="max_uses" min="1" max="1000" placeholder="Tanpa batas"
                        class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs text-slate-800 focus:outline-none focus:border-blue-500">
                </div>

                <div>
                    <button type="submit"
                        class="w-full py-2.5 px-4 rounded-full bg-slate-900 hover:bg-slate-800 text-white font-semibold text-xs shadow-xs transition cursor-pointer">
                        {{ $activeInvite ? 'Buat Ulang Link Baru' : 'Buat Link Undangan' }}
                    </button>
                </div>
            </form>

            @if($errors->has('expiry') || $errors->has('max_uses'))
                <p class="text-xs text-rose-600">
                    {{ $errors->first('expiry') ?: $errors->first('max_uses') }}
                </p>
            @endif
        @endif
    </div>
@endcan
