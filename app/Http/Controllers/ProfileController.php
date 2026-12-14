<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\User;
use App\Services\ImageService;
use App\Services\ModerationService;
use App\Support\PostFeed;
use App\Support\SafeSchema;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /** * Menampilkan profil publik pengguna.*/
    public function show(Request $request, User $user): View
    {
        $tab = $request->query('tab', 'posts');

        $allowedTabs = [
            'posts',
            'replies',
            'votes',
            'communities',
        ];

        if (!in_array($tab, $allowedTabs, true)) {
            $tab = 'posts';
        }

        $viewer = $request->user();
        $hasHiddenComments = SafeSchema::hasColumn('comments', 'is_hidden');

        // Statistik profil (hanya menghitung konten/komunitas yang boleh dilihat viewer)
        $postCount = $user->posts()
            ->where('status', 'published')
            ->tap(fn ($q) => PostFeed::applyCommunityVisibility($q, $viewer))
            ->count();
        $commentCount = $user->comments()
            ->whereNull('deleted_at')
            ->when($hasHiddenComments, fn ($q) => $q->where('is_hidden', false))
            ->whereHas('post', fn ($q) => $q->where('status', 'published')->tap(fn ($p) => PostFeed::applyCommunityVisibility($p, $viewer)))
            ->count();

        // Menggabungkan komunitas yang dibuat dan dimoderasi/diikuti yang terlihat oleh viewer.
        $communityCount = $user->joinedCommunities()
            ->visibleTo($viewer)
            ->count();

        // Data default untuk masing-masing tab.
        $posts = collect();
        $replies = collect();
        $postVotes = collect();
        $commentVotes = collect();
        $communities = collect();

        // Tab Postingan
        if ($tab === 'posts') {
            $postRelations = ['user', 'community', 'votes'];
            if (SafeSchema::hasTable('post_images')) {
                $postRelations[] = 'images';
            }
            if (SafeSchema::hasTable('polls') && SafeSchema::hasTable('poll_options') && SafeSchema::hasTable('poll_votes')) {
                $postRelations[] = 'poll.options.votes.user';
                $postRelations[] = 'poll.votes';
            }

            $posts = $user->posts()
                ->where('status', 'published')
                ->tap(fn ($q) => PostFeed::applyCommunityVisibility($q, $viewer))
                ->with($postRelations)
                ->withCount(['comments' => fn ($q) => $q->whereNull('deleted_at')->when($hasHiddenComments, fn ($c) => $c->where('is_hidden', false))])
                ->latest()
                ->paginate(6, ['*'], 'posts_page')
                ->withQueryString();
        }

        // Tab Balasan
        if ($tab === 'replies') {
            $replies = $user->comments()
                ->whereNull('deleted_at')
                ->when($hasHiddenComments, fn ($q) => $q->where('is_hidden', false))
                ->whereNotNull('parent_id')
                ->whereHas('post', fn ($q) => $q->where('status', 'published')->tap(fn ($p) => PostFeed::applyCommunityVisibility($p, $viewer)))
                ->with([
                    'post.community',
                    'parent.user',
                ])
                ->latest()
                ->paginate(6, ['*'], 'replies_page')
                ->withQueryString();
        }

        // Tab Vote
        if ($tab === 'votes') {
            $postVotes = $user->votes()
                ->whereHas('post', fn ($q) => $q->where('status', 'published')->tap(fn ($p) => PostFeed::applyCommunityVisibility($p, $viewer)))
                ->with([
                    'post.user',
                    'post.community',
                ])
                ->latest()
                ->limit(20)
                ->get();

            $commentVotes = $user->commentVotes()
                ->whereHas('comment', function ($q) use ($hasHiddenComments, $viewer) {
                    $q->whereNull('deleted_at')
                        ->when($hasHiddenComments, fn ($c) => $c->where('is_hidden', false))
                        ->whereHas('post', fn ($p) => $p->where('status', 'published')->tap(fn ($c) => PostFeed::applyCommunityVisibility($c, $viewer)));
                })
                ->with([
                    'comment.user',
                    'comment.post.community',
                ])
                ->latest()
                ->limit(20)
                ->get();
        }

        // Tab Komunitas
        if ($tab === 'communities') {
            $communities = $user->joinedCommunities()
                ->visibleTo($viewer)
                ->withCount('posts')
                ->orderBy('name')
                ->get();
        }

        return view('profiles.show', compact(
            'user',
            'tab',
            'posts',
            'replies',
            'postVotes',
            'commentVotes',
            'communities',
            'postCount',
            'commentCount',
            'communityCount'
        ));
    }

    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validated();
        unset($validated['avatar'], $validated['banner']);

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        if ($request->hasFile('avatar')) {
            $oldAvatar = $user->avatar_path;
            $newAvatar = ImageService::compressAndStore(
                $request->file('avatar'),
                'avatars',
                maxWidth: 400
            );
            $user->avatar_path = $newAvatar;

            if ($oldAvatar && ! User::whereKeyNot($user->id)->where('avatar_path', $oldAvatar)->exists()) {
                ImageService::delete($oldAvatar);
            }
        }

        if ($request->hasFile('banner')) {
            $oldBanner = $user->banner_path;
            $newBanner = ImageService::compressAndStore(
                $request->file('banner'),
                'banners',
                maxWidth: 1600
            );
            $user->banner_path = $newBanner;

            if ($oldBanner && ! User::whereKeyNot($user->id)->where('banner_path', $oldBanner)->exists()) {
                ImageService::delete($oldBanner);
            }
        }

        $user->save();

        return Redirect::route('profile.edit')
            ->with('status', 'profile-updated');
    }

    /**Menghapus akun pengguna.*/
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();
        $avatarPath = $user->avatar_path;
        $bannerPath = $user->banner_path;
        $userId = $user->id;

        $postQuery = $user->posts();
        if (SafeSchema::hasTable('post_images')) {
            $postQuery->with('images');
        }
        foreach ($postQuery->cursor() as $post) {
            ModerationService::deletePostAssets($post);
        }

        Auth::logout();

        $user->delete();

        if ($avatarPath && ! User::whereKeyNot($userId)->where('avatar_path', $avatarPath)->exists()) {
            ImageService::delete($avatarPath);
        }

        if ($bannerPath && ! User::whereKeyNot($userId)->where('banner_path', $bannerPath)->exists()) {
            ImageService::delete($bannerPath);
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
