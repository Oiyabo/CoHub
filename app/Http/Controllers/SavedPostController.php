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
        $hasCommentHidden = SafeSchema::hasColumn('comments', 'is_hidden');

        $relations = ['user.moderatedCommunities', 'community', 'votes'];
        if (SafeSchema::hasTable('post_images')) {
            $relations[] = 'images';
        }
        if (SafeSchema::hasTable('polls') && SafeSchema::hasTable('poll_options') && SafeSchema::hasTable('poll_votes')) {
            $relations[] = 'poll.options.votes.user';
            $relations[] = 'poll.votes';
        }

        $postsQuery = $request->user()
            ->savedPosts()
            ->where('status', 'published')
            ->with($relations)
            ->withCount([
                'comments' => fn ($q) => $q->whereNull('deleted_at')->when($hasCommentHidden, fn ($c) => $c->where('is_hidden', false)),
                'votes as upvotes_count' => fn ($q) => $q->where('vote_type', 'upvote'),
                'votes as downvotes_count' => fn ($q) => $q->where('vote_type', 'downvote'),
            ])
            ->orderBy('saved_posts.created_at', 'desc');

        PostFeed::applyVisibility($postsQuery, $request->user());

        $posts = $postsQuery->paginate(10);

        return view('saved.index', compact('posts'));
    }

    public function store(Request $request, Post $post): RedirectResponse
    {
        $post->loadMissing(['community', 'user']);

        if ($post->community && $post->community->is_private) {
            Gate::authorize('view', $post->community);
        }

        if (($post->status ?? 'published') !== 'published') {
            abort(404);
        }

        if (SafeSchema::hasColumn('users', 'posts_hidden') && ($post->user?->posts_hidden ?? false)) {
            abort(404);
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
