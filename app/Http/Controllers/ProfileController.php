<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\User;
use App\Services\ImageService;
use App\Support\PostFeed;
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

        // Statistik profil (hanya menghitung konten/komunitas yang boleh dilihat viewer)
        $postCount = $user->posts()
            ->tap(fn ($q) => PostFeed::applyCommunityVisibility($q, $viewer))
            ->count();
        $commentCount = $user->comments()
            ->whereHas('post', fn ($q) => PostFeed::applyCommunityVisibility($q, $viewer))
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
            $posts = $user->posts()
                ->tap(fn ($q) => PostFeed::applyCommunityVisibility($q, $viewer))
                ->with(['user', 'community', 'votes'])
                ->withCount('comments')
                ->latest()
                ->paginate(6, ['*'], 'posts_page')
                ->withQueryString();
        }

        // Tab Balasan
        if ($tab === 'replies') {
            $replies = $user->comments()
                ->whereNotNull('parent_id')
                ->whereHas('post', fn ($q) => PostFeed::applyCommunityVisibility($q, $viewer))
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
                ->whereHas('post', fn ($q) => PostFeed::applyCommunityVisibility($q, $viewer))
                ->with([
                    'post.user',
                    'post.community',
                ])
                ->latest()
                ->limit(20)
                ->get();

            $commentVotes = $user->commentVotes()
                ->whereHas('comment.post', fn ($q) => PostFeed::applyCommunityVisibility($q, $viewer))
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
                maxWidth: 400,
                disk: 'public'
            );
            $user->avatar_path = $newAvatar;

            if ($oldAvatar) {
                ImageService::delete($oldAvatar, disk: 'public');
            }
        }

        if ($request->hasFile('banner')) {
            $oldBanner = $user->banner_path;
            $newBanner = ImageService::compressAndStore(
                $request->file('banner'),
                'banners',
                maxWidth: 1600,
                disk: 'public'
            );
            $user->banner_path = $newBanner;

            if ($oldBanner) {
                ImageService::delete($oldBanner, disk: 'public');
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

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
