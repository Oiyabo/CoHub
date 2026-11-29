<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Support\PostFeed;
use App\Support\SafeSchema;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class SavedPostController extends Controller
{
    public function index(Request $request): View
    {
        $relations = ['user', 'community', 'votes'];
        if (SafeSchema::hasTable('post_images')) {
            $relations[] = 'images';
        }

        $postsQuery = $request->user()
            ->savedPosts()
            ->where('status', 'published')
            ->with($relations)
            ->withCount('comments')
            ->orderBy('saved_posts.created_at', 'desc');

        PostFeed::applyCommunityVisibility($postsQuery, $request->user());

        $posts = $postsQuery->paginate(10);

        return view('saved.index', compact('posts'));
    }

    public function store(Request $request, Post $post): RedirectResponse
    {
        if ($post->community && $post->community->is_private) {
            Gate::authorize('view', $post->community);
        }

        $request->user()
            ->savedPosts()
            ->syncWithoutDetaching([$post->id]);

        return back()->with('success', 'Postingan berhasil disimpan.');
    }

    public function destroy(Request $request, Post $post): RedirectResponse
    {
        $request->user()
            ->savedPosts()
            ->detach($post->id);

        return back()->with('success', 'Postingan dihapus dari Tersimpan.');
    }
}
