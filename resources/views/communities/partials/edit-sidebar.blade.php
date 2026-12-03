<!-- SIDEBAR PENGATURAN KOMUNITAS - ATURAN & MODERATOR (Independent Scroll Flow) -->
<div data-sidebar-manager
    x-data="communitySidebarManager()"
    class="space-y-4 cohub-scroll-right pr-2 pb-12">

    @can('update', $community)
        <!-- Hidden Inputs to associate with main form via HTML5 form attribute -->
        <input type="hidden" name="rules" :value="JSON.stringify(rules)" form="community-edit-form">
        @can('assignModerator', $community)
            <template x-for="mod in moderators" :key="mod.id">
                <input type="hidden" name="moderators[]" :value="mod.id" form="community-edit-form">
            </template>
        @endcan
    @endcan

    <!-- ================= CARD 1: ATURAN KOMUNITAS ================= -->
    <div class="bg-white rounded-3xl p-5 border border-slate-100 shadow-xs space-y-3.5">
        <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-1.5">
                <h4 class="text-sm font-bold text-slate-800">Aturan Komunitas</h4>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-50 text-blue-600"
                    x-text="rules.length"></span>
            </div>

            <button type="button" @click="installDefaultRulesInMemory()"
                title="Pasang 3 aturan rekomendasi default CoHub"
                class="px-3 py-1.5 bg-blue-50 hover:bg-blue-100 text-blue-600 font-semibold text-[11px] rounded-full transition flex items-center gap-1.5 cursor-pointer">
                <svg class="w-3.5 h-3.5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                </svg>
                <span>Add default rules</span>
            </button>
        </div>

        <p class="text-xs text-slate-500 leading-relaxed">
            Tata tertib diskusi. Ubah isi aturan langsung pada kolom teks di bawah.
        </p>

        @error('rules')
            <p class="text-xs text-rose-600 font-medium">{{ $message }}</p>
        @enderror

        <div x-show="rules.length > 0" x-ref="rulesList" class="space-y-2.5">
            <template x-for="(rule, index) in rules" :key="rule.id || index">
                <div class="p-3 rounded-2xl bg-slate-50/80 hover:bg-slate-50 border border-slate-200/70 hover:border-slate-300/80 focus-within:border-blue-400 focus-within:bg-white focus-within:ring-2 focus-within:ring-blue-100/70 transition flex items-start gap-2.5">
                    <textarea x-model="rule.text"
                        rows="2"
                        x-init="$nextTick(() => { $el.style.height = 'auto'; $el.style.height = ($el.scrollHeight) + 'px'; })"
                        @input="$el.style.height = 'auto'; $el.style.height = ($el.scrollHeight) + 'px'"
                        placeholder="Tulis isi aturan komunitas..."
                        maxlength="300"
                        class="flex-1 min-w-0 bg-transparent border-0 p-0 text-xs font-normal text-slate-800 leading-relaxed placeholder-slate-400 focus:outline-none focus:ring-0 resize-y shadow-none"></textarea>

                    <button type="button" @click="removeRuleInMemory(index)" title="Hapus aturan"
                        class="p-1 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition cursor-pointer shrink-0 mt-0.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                        </svg>
                    </button>
                </div>
            </template>
        </div>

        <div x-show="rules.length === 0" class="text-center py-4 px-3 rounded-2xl bg-slate-50/70 border border-dashed border-slate-200">
            <p class="text-xs text-slate-400">Belum ada aturan. Klik tombol di bawah untuk menambah.</p>
        </div>

        <button type="button" @click="addNewRuleInline()"
            class="w-full py-2.5 px-4 rounded-2xl border-2 border-dashed border-slate-200 hover:border-blue-400 bg-slate-50/50 hover:bg-blue-50/30 text-slate-600 hover:text-blue-600 font-semibold text-xs transition flex items-center justify-center gap-1.5 cursor-pointer">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"></path>
            </svg>
            <span>Tambah Aturan</span>
        </button>

        @cannot('update', $community)
            <form action="{{ route('communities.rules.sync', $community->name) }}" method="POST"
                onsubmit="this.querySelector('input[name=rules]').value = JSON.stringify(window.Alpine.$data(this.closest('[data-sidebar-manager]')).rules)">
                @csrf
                @method('PUT')
                <input type="hidden" name="rules" :value="JSON.stringify(rules)">
                <button type="submit"
                    class="w-full py-2.5 px-4 rounded-full bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs shadow-xs transition cursor-pointer">
                    Simpan Aturan Komunitas
                </button>
            </form>
        @endcannot
    </div>

    <!-- ================= CARD 2: MODERATOR KOMUNITAS ================= -->
    <div class="bg-white rounded-3xl p-5 border border-slate-100 shadow-xs space-y-3.5">
        <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-1.5">
                <h4 class="text-sm font-bold text-slate-800">Moderator Komunitas</h4>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-purple-50 text-purple-700"
                    x-text="moderators.length"></span>
            </div>
        </div>

        <p class="text-xs text-slate-500 leading-relaxed">
            Pengelola yang membantu menyaring postingan & diskusi. Calon moderator harus sudah menjadi anggota komunitas.
        </p>

        @if($errors->has('moderators') || $errors->has('moderators.*'))
            <div class="text-[11px] font-medium p-2.5 rounded-xl border text-rose-700 bg-rose-50 border-rose-200 leading-tight">
                {{ $errors->first('moderators') ?: $errors->first('moderators.*') }}
            </div>
        @endif

        <div x-show="modAlert" :class="modAlertSuccess ? 'text-emerald-700 bg-emerald-50 border-emerald-200' : 'text-rose-700 bg-rose-50 border-rose-200'"
            class="text-[11px] font-medium p-2.5 rounded-xl border leading-tight flex items-center justify-between gap-2" style="display: none;">
            <span x-text="modAlert"></span>
            <button type="button" @click="modAlert = ''" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M6 6l12 12M18 6L6 18" stroke-width="2" stroke-linecap="round"/>
                </svg>
            </button>
        </div>

        <div class="divide-y divide-slate-100">
            <template x-for="(mod, index) in moderators" :key="mod.id">
                <div class="py-2.5 flex items-center justify-between gap-2.5">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <div class="w-7 h-7 rounded-xl bg-purple-100 text-purple-700 flex items-center justify-center font-bold text-[11px] shrink-0"
                            x-text="mod.initial"></div>
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span class="text-xs font-bold text-slate-800 truncate" x-text="mod.name"></span>
                                <template x-if="mod.is_owner">
                                    <span class="px-1.5 py-0.2 rounded text-[9px] font-bold bg-amber-50 text-amber-700 border border-amber-200">Owner</span>
                                </template>
                            </div>
                            <span class="text-[10px] text-slate-400 block truncate" x-text="mod.email"></span>
                        </div>
                    </div>

                    @can('assignModerator', $community)
                        <template x-if="!mod.is_owner">
                            <button type="button" @click="removeModerator(index, mod.name)" title="Hapus dari daftar moderator"
                                class="p-1 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition cursor-pointer shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                </svg>
                            </button>
                        </template>
                    @endcan
                </div>
            </template>
        </div>

        @can('assignModerator', $community)
            <button type="button" @click="addModOpen = !addModOpen"
                class="w-full py-2.5 px-4 rounded-2xl border-2 border-dashed border-slate-200 hover:border-purple-400 bg-slate-50/50 hover:bg-purple-50/30 text-slate-600 hover:text-purple-600 font-semibold text-xs transition flex items-center justify-center gap-1.5 cursor-pointer">
                <template x-if="!addModOpen">
                    <span class="flex items-center gap-1.5">
                        <svg class="w-4 h-4 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"></path>
                        </svg>
                        <span>Tambah Moderator</span>
                    </span>
                </template>
                <template x-if="addModOpen">
                    <span class="flex items-center gap-1.5 text-purple-700">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                        <span>Tutup Tambah Moderator</span>
                    </span>
                </template>
            </button>

            <div x-show="addModOpen" x-transition.duration.200ms class="space-y-3 pt-3 border-t border-slate-100" style="display: none;">
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <circle cx="11" cy="11" r="7" stroke-width="2"></circle>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35"></path>
                        </svg>
                    </span>
                    <input type="text" x-model="memberSearchQuery"
                        placeholder="Cari nama, username, atau email anggota..."
                        class="w-full pl-9 pr-3 py-2 bg-slate-50 hover:bg-white focus:bg-white border border-slate-200 rounded-xl text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-purple-400 focus:ring-2 focus:ring-purple-100 transition">
                </div>

                <div class="max-h-52 overflow-y-auto space-y-1.5 pr-1 divide-y divide-slate-100 custom-member-scroll">
                    <template x-for="member in filteredMembers" :key="member.id">
                        <div class="pt-2 first:pt-0 pb-1.5 flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2 min-w-0">
                                <div class="w-7 h-7 rounded-xl bg-slate-100 text-slate-600 flex items-center justify-center font-bold text-[10px] shrink-0"
                                    x-text="member.initial"></div>
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1 flex-wrap">
                                        <span class="text-xs font-semibold text-slate-800 truncate" x-text="member.name"></span>
                                        <template x-if="member.is_owner">
                                            <span class="px-1 py-0.2 rounded text-[8px] font-bold bg-amber-50 text-amber-700 border border-amber-200">Owner</span>
                                        </template>
                                    </div>
                                    <span class="text-[10px] text-slate-400 truncate block" x-text="member.email"></span>
                                </div>
                            </div>

                            <template x-if="isModerator(member.id)">
                                <span class="px-2 py-0.5 rounded-xl text-[10px] font-bold bg-purple-50 text-purple-700 border border-purple-200 shrink-0 flex items-center gap-1">
                                    <svg class="w-3 h-3 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
                                    <span>Sudah Mod</span>
                                </span>
                            </template>
                            <template x-if="!isModerator(member.id)">
                                <button type="button" @click="makeModerator(member)"
                                    class="px-2.5 py-1 text-[11px] font-semibold text-purple-700 hover:text-white bg-purple-50 hover:bg-purple-600 rounded-xl border border-purple-200 hover:border-purple-600 transition flex items-center gap-1 shrink-0 cursor-pointer shadow-2xs">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                                    </svg>
                                    <span>Jadikan Mod</span>
                                </button>
                            </template>
                        </div>
                    </template>

                    <div x-show="filteredMembers.length === 0" class="text-center py-4 px-2 bg-slate-50 rounded-2xl border border-dashed border-slate-200 space-y-2">
                        <p class="text-xs text-slate-500">Tidak ada anggota yang cocok di daftar cepat.</p>
                        <button type="button" @click="lookupAndAddFromSearch()" :disabled="loadingMod"
                            class="px-3 py-1.5 bg-purple-600 hover:bg-purple-700 disabled:bg-slate-300 text-white font-semibold text-[11px] rounded-xl transition inline-flex items-center gap-1.5 cursor-pointer shadow-2xs">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <circle cx="11" cy="11" r="7" stroke-width="2"></circle>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35"></path>
                            </svg>
                            <span x-show="!loadingMod">Cek Anggota via Email / Username</span>
                            <span x-show="loadingMod" style="display: none;">Mencari anggota...</span>
                        </button>
                    </div>
                </div>
            </div>
        @else
            <p class="text-[11px] text-slate-400 pt-1">Penambahan &amp; pencopotan moderator hanya dapat dilakukan oleh Pembuat Komunitas atau Admin.</p>
        @endcan
    </div>
</div>
