<x-app-layout>
    @php
        $rawOldRules = old('rules');
        if (is_string($rawOldRules)) {
            $decodedRules = json_decode($rawOldRules, true);
            $rulesSource = is_array($decodedRules) ? $decodedRules : [];
        } elseif (is_array($rawOldRules)) {
            $rulesSource = $rawOldRules;
        } else {
            $rulesSource = is_array($community->rules) ? $community->rules : [];
        }

        $initialRules = collect($rulesSource)->map(function ($r, $idx) {
            $text = is_array($r) ? ($r['text'] ?? $r['title'] ?? '') : (string) $r;
            return [
                'id' => is_array($r) ? ($r['id'] ?? (string) ($idx + 1)) : (string) ($idx + 1),
                'text' => $text,
                'description' => is_array($r) ? ($r['description'] ?? null) : null,
            ];
        })->values()->all();

        $oldModeratorIds = old('moderators');
        if (is_array($oldModeratorIds)) {
            $selectedIds = array_map('intval', $oldModeratorIds);
            if ($community->created_by && ! in_array((int) $community->created_by, $selectedIds, true)) {
                $selectedIds[] = (int) $community->created_by;
            }
            $modSource = $community->members->whereIn('id', $selectedIds);
        } else {
            $modSource = $community->moderators;
        }

        $initialModerators = $modSource->map(function ($m) use ($community) {
            return [
                'id' => $m->id,
                'name' => $m->name,
                'email' => $m->email,
                'username' => $m->username ?? '',
                'initial' => strtoupper(substr($m->name, 0, 2)),
                'is_owner' => $m->id === $community->created_by,
            ];
        })->values()->all();

        $initialMembers = $community->members->map(function ($m) use ($community) {
            return [
                'id' => $m->id,
                'name' => $m->name,
                'email' => $m->email,
                'username' => $m->username ?? '',
                'initial' => strtoupper(substr($m->name, 0, 2)),
                'is_owner' => $m->id === $community->created_by,
            ];
        })->values()->all();

        $defaultRulePresets = \App\Models\Community::defaultRulePresets();
    @endphp

    <x-slot name="sidebar">
        @include('communities.partials.edit-sidebar')
    </x-slot>

    <!-- ================= BAGIAN KIRI: KONTEN UTAMA ================= -->
    <div x-data="{ deleteModalOpen: false, isPrivate: '{{ old('is_private', $community->is_private ? '1' : '0') }}' }"
        class="space-y-5 cohub-scroll-left pr-3 pb-12">

        <!-- HEADER PENGATURAN -->
        <div class="flex items-center justify-between gap-3 flex-wrap">
            <div class="flex items-center gap-3">
                <a href="{{ route('communities.show', $community->name) }}"
                    class="w-9 h-9 rounded-full bg-white border border-slate-200 flex items-center justify-center text-slate-600 hover:bg-slate-50 transition shadow-2xs">
                    &larr;
                </a>
                <div>
                    <h1 class="text-xl font-bold text-slate-900 tracking-tight">Pengaturan Komunitas</h1>
                    <p class="text-xs text-slate-400">c/{{ $community->name }} &bull; Atur identitas, tampilan, profil, aturan, dan moderator</p>
                </div>
            </div>

            <div class="flex items-center gap-3">
                @can('update', $community)
                    <div class="flex items-center gap-2 bg-white px-3 py-1.5 rounded-2xl border border-slate-200/90 shadow-2xs">
                        <span class="text-xs font-semibold cursor-pointer select-none transition"
                            @click="isPrivate = '0'"
                            :class="isPrivate === '0' ? 'text-blue-600 font-bold' : 'text-slate-400'">
                            Publik
                        </span>

                        <button type="button"
                            @click="isPrivate = isPrivate === '1' ? '0' : '1'"
                            :class="isPrivate === '1' ? 'bg-amber-500' : 'bg-blue-600'"
                            class="relative inline-flex h-5 w-10 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none"
                            role="switch" :aria-checked="isPrivate === '1'">
                            <span :class="isPrivate === '1' ? 'translate-x-5' : 'translate-x-0'"
                                class="pointer-events-none inline-block h-4 w-4 transform rounded-full bg-white shadow-md ring-0 transition duration-200 ease-in-out"></span>
                        </button>

                        <span class="text-xs font-semibold cursor-pointer select-none transition flex items-center gap-1"
                            @click="isPrivate = '1'"
                            :class="isPrivate === '1' ? 'text-amber-600 font-bold' : 'text-slate-400'">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path>
                            </svg>
                            <span>Privat</span>
                        </span>
                    </div>
                @else
                    <span class="px-3 py-1.5 rounded-full text-xs font-semibold bg-purple-50 text-purple-700 border border-purple-200">
                        Mode Moderator · {{ $community->is_private ? 'Privat' : 'Publik' }}
                    </span>
                @endcan

                <a href="{{ route('communities.moderation.index', $community->name) }}"
                    class="hidden sm:inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full bg-blue-50 border border-blue-200 text-xs font-semibold text-blue-700 hover:bg-blue-100 transition shadow-2xs">
                    <span>Moderasi</span>
                    <span class="text-blue-400">&rarr;</span>
                </a>

                <a href="{{ route('communities.show', $community->name) }}"
                    class="hidden sm:inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full border border-slate-200 bg-white text-xs font-semibold text-slate-600 hover:bg-slate-50 transition shadow-2xs">
                    <span>Lihat Komunitas</span>
                    <span class="text-slate-400">&rarr;</span>
                </a>
            </div>
        </div>

        @if(session('success'))
            <div class="p-3.5 bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs rounded-2xl flex items-center gap-2 shadow-2xs">
                <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                </svg>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        @if(session('error'))
            <div class="p-3.5 bg-rose-50 border border-rose-200 text-rose-800 text-xs rounded-2xl flex items-center gap-2 shadow-2xs">
                <span>{{ session('error') }}</span>
            </div>
        @endif

        @can('update', $community)
            @include('communities.partials.edit-main-form')
        @else
            @include('communities.partials.edit-moderator-form')
        @endcan

        @include('communities.partials.edit-invites-card')

        @include('communities.partials.edit-delete-modal')

        <script>
            function communitySidebarManager() {
                const defaultPresets = @js($defaultRulePresets);

                return {
                    rules: @js($initialRules),
                    moderators: @js($initialModerators),
                    allMembers: @js($initialMembers),
                    addModOpen: new URLSearchParams(window.location.search).get('tab') === 'moderator',
                    memberSearchQuery: '',
                    loadingMod: false,
                    modAlert: '',
                    modAlertSuccess: true,

                    get filteredMembers() {
                        const q = this.memberSearchQuery.trim().toLowerCase();
                        if (!q) {
                            return this.allMembers;
                        }
                        return this.allMembers.filter(m => {
                            return (m.name && m.name.toLowerCase().includes(q)) ||
                                   (m.email && m.email.toLowerCase().includes(q)) ||
                                   (m.username && m.username.toLowerCase().includes(q));
                        });
                    },

                    isModerator(id) {
                        return this.moderators.some(m => m.id === id);
                    },

                    makeModerator(member) {
                        if (this.isModerator(member.id)) {
                            return;
                        }
                        this.moderators.push({
                            id: member.id,
                            name: member.name,
                            email: member.email,
                            username: member.username || '',
                            initial: member.initial,
                            is_owner: member.is_owner,
                        });
                        this.modAlertSuccess = true;
                        this.modAlert = member.name + ' berhasil ditambahkan. Klik simpan untuk menerapkan.';
                    },

                    addNewRuleInline() {
                        this.rules.push({
                            id: String(Date.now()),
                            text: '',
                            description: null,
                        });
                        this.$nextTick(() => {
                            const textareas = this.$refs.rulesList?.querySelectorAll('textarea');
                            if (textareas && textareas.length > 0) {
                                textareas[textareas.length - 1].focus();
                            }
                        });
                    },

                    removeRuleInMemory(index) {
                        this.rules.splice(index, 1);
                    },

                    installDefaultRulesInMemory() {
                        if (this.rules.length > 0 && !confirm('Ganti aturan saat ini dengan 3 aturan rekomendasi default CoHub?')) return;
                        const now = Date.now();
                        this.rules = defaultPresets.map((preset, idx) => ({
                            id: String(now) + String(idx + 1),
                            text: preset.title,
                            description: preset.description,
                        }));
                    },

                    lookupAndAddFromSearch() {
                        const query = this.memberSearchQuery.trim();
                        if (!query) {
                            this.modAlert = 'Ketik email atau username anggota yang ingin dicari.';
                            this.modAlertSuccess = false;
                            return;
                        }

                        this.loadingMod = true;
                        this.modAlert = '';

                        fetch('{{ route('communities.moderators.lookup', $community->name) }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}'
                            },
                            body: JSON.stringify({ query: query, email: query })
                        })
                        .then(async r => {
                            const d = await r.json();
                            if (!r.ok) throw new Error(d.message || 'Anggota tidak ditemukan.');
                            return d;
                        })
                        .then(d => {
                            if (this.isModerator(d.user.id)) {
                                throw new Error('Pengguna ini sudah terdaftar sebagai moderator.');
                            }
                            this.moderators.push(d.user);
                            if (!this.allMembers.some(m => m.id === d.user.id)) {
                                this.allMembers.push(d.user);
                            }
                            this.modAlertSuccess = true;
                            this.modAlert = d.user.name + ' berhasil ditambahkan. Klik simpan untuk menerapkan.';
                            this.memberSearchQuery = '';
                        })
                        .catch(e => {
                            this.modAlertSuccess = false;
                            this.modAlert = e.message;
                        })
                        .finally(() => {
                            this.loadingMod = false;
                        });
                    },

                    removeModerator(index, name) {
                        const mod = this.moderators[index];
                        if (mod && mod.is_owner) {
                            alert('Pembuat komunitas (Owner) tidak dapat dicopot dari peran moderator.');
                            return;
                        }
                        if (!confirm(`Hapus ${name} dari daftar moderator?`)) return;
                        this.moderators.splice(index, 1);
                    }
                };
            }

            function syncSidebarInputsBeforeSubmit(form) {
                const sidebarEl = document.querySelector('[data-sidebar-manager]');
                if (sidebarEl && window.Alpine) {
                    const state = window.Alpine.$data(sidebarEl);
                    if (state) {
                        let rulesInput = form.querySelector('input[name="rules"]');
                        if (!rulesInput) {
                            rulesInput = document.createElement('input');
                            rulesInput.type = 'hidden';
                            rulesInput.name = 'rules';
                            form.appendChild(rulesInput);
                        }
                        rulesInput.value = JSON.stringify(state.rules);

                        form.querySelectorAll('input[data-sync-mod]').forEach(el => el.remove());
                        state.moderators.forEach(mod => {
                            const modInput = document.createElement('input');
                            modInput.type = 'hidden';
                            modInput.name = 'moderators[]';
                            modInput.value = mod.id;
                            modInput.setAttribute('data-sync-mod', '1');
                            form.appendChild(modInput);
                        });
                    }
                }
            }
        </script>
    </div>

    <style>
        @media (min-width: 1024px) {
            html, body {
                height: 100vh !important;
                overflow: hidden !important;
            }

            .cohub-scroll-left,
            .cohub-scroll-right {
                height: calc(100vh - 7rem);
                max-height: calc(100vh - 7rem);
                overflow-y: scroll !important;
                overscroll-behavior: contain;
            }
        }

        .cohub-scroll-left,
        .cohub-scroll-right {
            scrollbar-width: thin;
            scrollbar-color: #cbd5e1 #f1f5f9;
        }
        .cohub-scroll-left::-webkit-scrollbar,
        .cohub-scroll-right::-webkit-scrollbar {
            width: 6px;
        }
        .cohub-scroll-left::-webkit-scrollbar-track,
        .cohub-scroll-right::-webkit-scrollbar-track {
            background: #f1f5f9;
            border-radius: 9999px;
        }
        .cohub-scroll-left::-webkit-scrollbar-thumb,
        .cohub-scroll-right::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 9999px;
        }
        .cohub-scroll-left::-webkit-scrollbar-thumb:hover,
        .cohub-scroll-right::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }

        .custom-member-scroll {
            scrollbar-width: thin;
            scrollbar-color: #cbd5e1 transparent;
        }
        .custom-member-scroll::-webkit-scrollbar {
            width: 4px;
        }
        .custom-member-scroll::-webkit-scrollbar-track {
            background: transparent;
        }
        .custom-member-scroll::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 9999px;
        }
        .custom-member-scroll::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }
    </style>

    <script>
        if (typeof history !== 'undefined' && 'scrollRestoration' in history) {
            history.scrollRestoration = 'manual';
        }
        window.scrollTo(0, 0);
        document.addEventListener('DOMContentLoaded', function() {
            window.scrollTo(0, 0);
        });
    </script>
</x-app-layout>
