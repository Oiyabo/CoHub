<?php

namespace App\Http\Controllers;

use App\Http\Requests\CommunityRequest;
use App\Http\Requests\UpdateCommunityAboutRequest;
use App\Http\Requests\CommunityRuleRequest;
use App\Http\Requests\AddModeratorRequest;
use App\Models\Community;
use App\Models\Report;
use App\Models\User;
use App\Notifications\ModerationNotification;
use App\Services\CommunityService;
use App\Services\ImageService;
use App\Support\SafeSchema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CommunityController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->query('search');
        $category = $request->query('category');

        $allowedCategories = [
            'Teknologi',
            'Akademik',
            'Kampus',
            'Data',
            'Karier',
        ];

        if (! in_array($category, $allowedCategories, true)) {
            $category = null;
        }

        $trendingCommunities = Community::trending(3)->get();

        $communities = Community::with('creator')
            ->visibleTo(Auth::user())
            ->withCount(['posts', 'moderators'])
            ->when($category, function ($query, $category) {
                $query->where('category', $category);
            })
            ->when($search, function ($query, $search) {
                $search = mb_strtolower(trim(preg_replace('/\s+/', ' ', str_replace('-', ' ', $search))));
                if ($search === '') {
                    return;
                }
                $like = "%{$search}%";
                $query->where(function ($subQuery) use ($like) {
                    $subQuery->whereRaw(
                        "REPLACE(LOWER(name), '-', ' ') LIKE ?",
                        [$like]
                    )
                    ->orWhereRaw(
                        "REPLACE(LOWER(COALESCE(description, '')), '-', ' ') LIKE ?",
                        [$like]
                    );
                });
            })
            ->latest()
            ->paginate(9)
            ->withQueryString();

        return view('communities.index', compact('communities', 'search', 'category', 'trendingCommunities'));
    }
    public function create(): View
    {
        return view('communities.create');
    }

    public function store(CommunityRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $bannerPath = null;
        if ($request->hasFile('banner')) {
            $bannerPath = ImageService::compressAndStore($request->file('banner'), 'community-banners', maxWidth: 1600);
        }
        $avatarPath = null;
        if ($request->hasFile('avatar')) {
            $avatarPath = ImageService::compressAndStore($request->file('avatar'), 'community-avatars', maxWidth: 400);
        }
        $community = Community::create([
            'name' => strtolower($validated['name']),
            'description' => $validated['description'] ?? null,
            'category' => $validated['category'] ?? null,
            'is_private' => $request->boolean('is_private'),
            'banner_path' => $bannerPath,
            'avatar_path' => $avatarPath,
            'created_by' => Auth::id(),
        ]);
        $community->members()->attach(Auth::id(), ['role' => 'admin']);

        return redirect()->route('communities.show', $community->name)
            ->with('success', "Komunitas c/{$community->name} berhasil dibuat!");
    }

    public function show(Community $community): View
    {
        $community->loadCount(['members', 'posts']);

        $user = Auth::user();
        $isMember = $community->isMember($user);
        $canViewContent = $community->canBeViewedBy($user);

        $hasCommentHidden = SafeSchema::hasColumn('comments', 'is_hidden');

        $postRelations = ['user', 'comments.user', 'comments.votes', 'votes'];
        if (SafeSchema::hasTable('post_images')) {
            $postRelations[] = 'images';
        }
        if (SafeSchema::hasTable('polls') && SafeSchema::hasTable('poll_options') && SafeSchema::hasTable('poll_votes')) {
            $postRelations[] = 'poll.options.votes.user';
            $postRelations[] = 'poll.votes';
        }

        $posts = $canViewContent
            ? $community->posts()
                ->where('status', 'published')
                ->when(SafeSchema::hasColumn('users', 'posts_hidden'), fn ($q) => $q->whereHas('user', fn ($u) => $u->where('posts_hidden', false)))
                ->with($postRelations)
                ->withCount([
                    'comments' => fn ($q) => $q->whereNull('deleted_at')->when($hasCommentHidden, fn ($c) => $c->where('is_hidden', false)),
                ])
                ->latest()
                ->paginate(10)
            : new \Illuminate\Pagination\LengthAwarePaginator([], 0, 10);

        $moderators = $canViewContent ? $community->moderators()->get() : collect();
        $moderatorIds = $moderators->pluck('id')->map(fn ($id) => (int) $id)->all();
        $members = $canViewContent
            ? $community->members()
                ->withPivot('role')
                ->latest('community_members.created_at')
                ->paginate(20, ['*'], 'members_page')
                ->withQueryString()
                ->appends(['tab' => 'anggota'])
            : new \Illuminate\Pagination\LengthAwarePaginator([], 0, 20);

        $rules = $canViewContent ? ($community->rules ?? []) : [];
        $about = $canViewContent ? ($community->about ?? $community->description) : null;
        $openModerationCount = 0;

        if ($canViewContent && $user && ($user->isAdmin() || $user->isAuthorizedOf($community->id)) && SafeSchema::hasTable('reports')) {
            $openModerationCount = Report::forCommunity($community)
                ->whereIn('status', ['new', 'reviewed'])
                ->count();
        }

        $activeInvite = ($user && $user->can('manageInvites', $community) && SafeSchema::hasTable('community_invites'))
            ? $community->activeInvite()->first()
            : null;

        return view('communities.show', compact(
            'community',
            'posts',
            'isMember',
            'canViewContent',
            'moderators',
            'moderatorIds',
            'members',
            'rules',
            'about',
            'openModerationCount',
            'activeInvite'
        ));
    }

    public function edit(Request $request, Community $community): View
    {
        Gate::authorize('manageRules', $community);
        $community->loadMissing(['moderators', 'members']);

        $activeInvite = ($request->user()?->can('manageInvites', $community) && SafeSchema::hasTable('community_invites'))
            ? $community->activeInvite()->first()
            : null;

        return view('communities.edit', compact('community', 'activeInvite'));
    }

    public function lookupModerator(Request $request, Community $community): JsonResponse
    {
        Gate::authorize('assignModerator', $community);

        $identifier = ltrim(trim((string) ($request->input('query') ?? $request->input('email', ''))), '@');
        if ($identifier === '') {
            return response()->json([
                'success' => false,
                'message' => 'Masukkan alamat email atau username pengguna.',
            ], 422);
        }

        $normalized = mb_strtolower($identifier);
        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$normalized])
            ->orWhere(function ($query) use ($normalized) {
                $query->whereNotNull('username')
                    ->whereRaw('LOWER(username) = ?', [$normalized]);
            })
            ->first();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Pengguna dengan email atau username tersebut tidak ditemukan di sistem.',
            ], 404);
        }

        if ($user->isBlocked()) {
            return response()->json([
                'success' => false,
                'message' => 'Pengguna yang sedang diblokir tidak dapat diangkat menjadi moderator.',
            ], 422);
        }

        if (! $community->isMember($user)) {
            return response()->json([
                'success' => false,
                'message' => 'Pengguna harus sudah bergabung sebagai anggota komunitas terlebih dahulu sebelum diangkat menjadi moderator.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'username' => $user->username ?? '',
                'initial' => strtoupper(substr($user->name, 0, 2)),
                'is_owner' => $user->id === $community->created_by,
            ],
        ]);
    }

    public function update(CommunityRequest $request, Community $community): RedirectResponse
    {
        Gate::authorize('update', $community);
        $validated = $request->validated();

        if ($request->has('moderators')) {
            Gate::authorize('assignModerator', $community);
        }

        DB::transaction(function () use ($request, $community, $validated) {
            if ($request->hasFile('banner')) {
                ImageService::delete($community->banner_path);
                $community->banner_path = ImageService::compressAndStore($request->file('banner'), 'community-banners', maxWidth: 1600);
            }
            if ($request->hasFile('avatar')) {
                ImageService::delete($community->avatar_path);
                $community->avatar_path = ImageService::compressAndStore($request->file('avatar'), 'community-avatars', maxWidth: 400);
            }
            $community->name = strtolower($validated['name']);
            $community->description = $validated['description'] ?? null;
            $community->category = $validated['category'] ?? null;
            $community->is_private = $request->boolean('is_private');

            $currentAbout = is_array($community->about) ? $community->about : [];
            $community->about = array_merge($currentAbout, [
                'content' => $validated['content'] ?? ($currentAbout['content'] ?? null),
                'guidelines' => $validated['guidelines'] ?? ($currentAbout['guidelines'] ?? null),
                'website' => $validated['website'] ?? ($currentAbout['website'] ?? null),
                'discord' => $validated['discord'] ?? ($currentAbout['discord'] ?? null),
                'github' => $validated['github'] ?? ($currentAbout['github'] ?? null),
            ]);

            if ($request->has('rules')) {
                $community->rules = CommunityService::sanitizeRules($request->input('rules'));
            }

            $community->save();

            if ($request->has('moderators')) {
                CommunityService::syncModerators(
                    community: $community,
                    submittedModIds: (array) $request->input('moderators', []),
                    actor: Auth::user()
                );
            }
        });

        return redirect()->route('communities.show', $community->name)
            ->with('success', 'Informasi komunitas, aturan, dan moderator berhasil diperbarui.');
    }

    public function destroy(Community $community): RedirectResponse
    {
        Gate::authorize('delete', $community);
        $name = $community->name;
        $deletedByGlobalAdmin = Auth::user()->isAdmin() && Auth::id() !== $community->created_by;

        CommunityService::deleteCommunity($community);

        $suffix = $deletedByGlobalAdmin ? ' oleh Administrator.' : '.';

        return redirect()->route('communities.index')
            ->with('success', "Komunitas c/{$name} berhasil dihapus{$suffix}");
    }

    public function checkName(Request $request): JsonResponse
    {
        $name = strtolower(trim((string) $request->query('name', '')));
        $currentId = $request->query('current_id');

        if (strlen($name) < 3) {
            return response()->json([
                'valid' => false,
                'available' => false,
                'normalized' => $name,
                'code' => 'too_short',
                'message' => 'Nama komunitas minimal 3 karakter.',
                'suggestion' => null,
            ]);
        }

        if (strlen($name) > 50) {
            return response()->json([
                'valid' => false,
                'available' => false,
                'normalized' => $name,
                'code' => 'too_long',
                'message' => 'Nama komunitas maksimal 50 karakter.',
                'suggestion' => null,
            ]);
        }

        if (! preg_match('/^[a-z0-9_-]+$/', $name)) {
            return response()->json([
                'valid' => false,
                'available' => false,
                'normalized' => $name,
                'code' => 'invalid_format',
                'message' => 'Hanya huruf kecil, angka, tanda strip (-), atau garis bawah (_).',
                'suggestion' => null,
            ]);
        }

        $ignoreId = $currentId ? (int) $currentId : null;
        $exists = Community::query()
            ->whereRaw('LOWER(name) = ?', [$name])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        $suggestion = $exists ? $this->suggestAvailableCommunityName($name, $ignoreId) : null;

        return response()->json([
            'valid' => true,
            'available' => ! $exists,
            'normalized' => $name,
            'code' => $exists ? 'taken' : 'available',
            'message' => $exists
                ? "c/{$name} sudah terpakai."
                : "c/{$name} tersedia dan siap digunakan.",
            'suggestion' => $suggestion,
        ]);
    }

    private function suggestAvailableCommunityName(string $base, ?int $ignoreId = null): ?string
    {
        $prefix = substr($base, 0, 44);
        for ($suffix = 2; $suffix <= 20; $suffix++) {
            $candidate = "{$prefix}-{$suffix}";
            $taken = Community::query()
                ->whereRaw('LOWER(name) = ?', [$candidate])
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists();

            if (! $taken) {
                return $candidate;
            }
        }

        return null;
    }

    public function moderatorsIndex(Community $community): RedirectResponse
    {
        Gate::authorize('assignModerator', $community);

        return redirect()->route('communities.edit', [
            'community' => $community->name,
            'tab' => 'moderator',
        ]);
    }

    public function addModerator(AddModeratorRequest $request, Community $community): JsonResponse|RedirectResponse
    {
        Gate::authorize('assignModerator', $community);

        $user = User::where('email', $request->email)->first();

        $community->members()->updateExistingPivot($user->id, ['role' => 'moderator']);

        ModerationNotification::send(
            actor: Auth::user(),
            actionType: 'add_moderator',
            targetUser: $user,
            community: $community
        );

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "{$user->name} berhasil ditambahkan sebagai moderator.",
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'initial' => strtoupper(substr($user->name, 0, 2)),
                ],
            ]);
        }

        return back()->with('success', "{$user->name} berhasil ditambahkan sebagai moderator.");
    }

    public function removeModerator(Request $request, Community $community, User $user): JsonResponse|RedirectResponse
    {
        Gate::authorize('assignModerator', $community);
        if ($user->id === $community->created_by) {
            $msg = 'Pembuat komunitas (Owner) tidak dapat dicopot dari peran moderator.';
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }

            return back()->with('error', $msg);
        }

        $isMod = $community->members()
            ->where('users.id', $user->id)
            ->wherePivotIn('role', ['admin', 'moderator'])
            ->exists();

        if ($isMod) {
            $community->members()->updateExistingPivot($user->id, ['role' => 'member']);

            ModerationNotification::send(
                actor: Auth::user(),
                actionType: 'remove_moderator',
                targetUser: $user,
                community: $community
            );
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Hak moderator {$user->name} berhasil dicopot.",
                'user_id' => $user->id,
            ]);
        }

        return back()->with('success', "Hak moderator {$user->name} berhasil dicopot.");
    }

    public function join(Community $community): RedirectResponse
    {
        if ($community->isClosed()) {
            return back()->with('error', "Komunitas c/{$community->name} sedang ditutup oleh Administrator.");
        }

        if ($community->is_private && !Auth::user()->isAdmin() && $community->created_by !== Auth::id() && !Auth::user()->isAdminOf($community->id)) {
            return back()->with('error', 'Komunitas ini bersifat privat. Akses masuk hanya melalui undangan atau persetujuan pengelola.');
        }

        if (!$community->isMember(Auth::user())) {
            $community->members()->attach(Auth::id(), ['role' => 'member']);
        }

        return back()->with('success', "Kamu berhasil bergabung dengan c/{$community->name}!");
    }

    public function leave(Community $community): RedirectResponse
    {
        if ($community->created_by === Auth::id()) {
            return back()->with('error', 'Pembuat komunitas tidak dapat keluar dari komunitasnya sendiri.');
        }

        $community->members()->detach(Auth::id());

        return back()->with('success', "Kamu telah keluar dari c/{$community->name}.");
    }

    public function updateAbout(UpdateCommunityAboutRequest $request, Community $community): RedirectResponse
    {
        Gate::authorize('manageRules', $community);

        $currentAbout = is_array($community->about) ? $community->about : [];
        $community->update([
            'about' => array_merge($currentAbout, $request->validated()),
        ]);

        return redirect()->route('communities.edit', ['community' => $community->name, 'tab' => 'tentang'])
            ->with('success', 'Informasi Tentang Komunitas berhasil diperbarui!');
    }

    public function syncRules(Request $request, Community $community): RedirectResponse
    {
        Gate::authorize('manageRules', $community);

        $community->rules = CommunityService::sanitizeRules($request->input('rules'));
        $community->save();

        return redirect()->route('communities.edit', ['community' => $community->name, 'tab' => 'aturan'])
            ->with('success', 'Aturan komunitas berhasil diperbarui.');
    }

    public function addRule(CommunityRuleRequest $request, Community $community): JsonResponse|RedirectResponse
    {
        Gate::authorize('manageRules', $community);
        $validated = $request->validated();

        $newRule = $community->addRule($validated);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Aturan berhasil ditambahkan!',
                'rule' => $newRule,
                'rules' => $community->rules,
            ]);
        }

        return redirect()->route('communities.edit', ['community' => $community->name, 'tab' => 'aturan'])
            ->with('success', 'Aturan berhasil ditambahkan.');
    }

    public function updateRule(CommunityRuleRequest $request, Community $community, $ruleId): JsonResponse|RedirectResponse
    {
        Gate::authorize('manageRules', $community);
        $validated = $request->validated();

        $community->updateRule($ruleId, $validated);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Aturan berhasil diperbarui!',
                'rules' => $community->rules,
            ]);
        }

        return redirect()->route('communities.edit', ['community' => $community->name, 'tab' => 'aturan'])
            ->with('success', 'Aturan berhasil diperbarui.');
    }

    public function deleteRule(Request $request, Community $community, $ruleId): JsonResponse|RedirectResponse
    {
        Gate::authorize('manageRules', $community);

        $community->deleteRule($ruleId);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Aturan berhasil dihapus.',
                'rules' => $community->rules,
            ]);
        }

        return redirect()->route('communities.edit', ['community' => $community->name, 'tab' => 'aturan'])
            ->with('success', 'Aturan berhasil dihapus.');
    }

    public function resetDefaultRules(Request $request, Community $community): JsonResponse|RedirectResponse
    {
        Gate::authorize('manageRules', $community);

        $defaultRules = $community->resetDefaultRules();

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => '3 aturan standar rekomendasi berhasil dipasang!',
                'rules' => $defaultRules,
            ]);
        }

        return redirect()->route('communities.edit', ['community' => $community->name, 'tab' => 'aturan'])
            ->with('success', '3 aturan standar rekomendasi berhasil dipasang!');
    }
}
