<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Post;
use App\Notifications\CommentReplyNotification;
use App\Notifications\NewCommentNotification;
use App\Services\ModerationService;
use App\Support\SafeSchema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CommentController extends Controller
{
    public function index(Request $request, Post $post)
    {
        if ($post->community && $post->community->is_private) {
            Gate::authorize('view', $post->community);
        }

        $post->loadMissing('user');
        $viewer = $request->user();
        $postStatus = $post->status ?? 'published';

        if ($postStatus === 'draft' && (! $viewer || ($viewer->id !== $post->user_id && ! $viewer->isAdmin()))) {
            abort(404);
        }

        if ($postStatus === 'hidden' && (! $viewer || (! $viewer->isAdmin() && ! ($post->community_id && $viewer->isAuthorizedOf($post->community_id))))) {
            abort(404);
        }

        if (SafeSchema::hasColumn('users', 'posts_hidden') && ($post->user?->posts_hidden ?? false) && ! ($viewer && $viewer->isAdmin())) {
            abort(404);
        }

        $post->load(['user.moderatedCommunities', 'community', 'votes', 'comments.user.moderatedCommunities', 'comments.votes']);
        $post->buildCommentTree();

        $page = max(1, (int) $request->query('page', 1));
        $perPage = 10;
        $tree = $post->commentTree;
        $total = $tree->count();

        $comments = $tree->slice(($page - 1) * $perPage, $perPage)->values();
        $hasMore = ($page * $perPage) < $total;

        $html = view('components.comment-tree', [
            'comments' => $comments,
            'depth' => 0,
        ])->render();

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'html' => $html,
                'has_more' => $hasMore,
                'next_page' => $page + 1,
                'total' => $total,
                'count' => $comments->count(),
            ]);
        }

        return $html;
    }

    public function store(Request $request, Post $post)
    {
        Gate::authorize('create', [Comment::class, $post]);

        if (($post->status ?? 'published') !== 'published') {
            $msg = 'Postingan ini tidak dapat dikomentari.';
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 403)
                : back()->with('error', $msg);
        }

        if ($post->community && $post->community->isClosed()) {
            $msg = 'Komunitas ini telah ditutup oleh Administrator.';
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 403)
                : back()->with('error', $msg);
        }

        $validated = $request->validate([
            'content' => ['required', 'string', 'max:5000'],
        ]);

        $comment = $post->comments()->create([
            'user_id' => $request->user()->id,
            'parent_id' => null,
            'content' => $validated['content'],
        ]);

        $comment->load(['user', 'post.user', 'votes']);

        $recipient = $comment->post->user;

        if ($recipient && $recipient->id !== $request->user()->id) {
            $recipient->notify(
                new NewCommentNotification($comment)
            );
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Komentar berhasil ditambahkan.',
                'html' => $this->renderComment($comment),
                'comment_id' => $comment->id,
                'parent_id' => null,
            ], 201);
        }

        return back()->with('success', 'Komentar berhasil ditambahkan.');
    }

    public function reply(Request $request, Comment $comment)
    {
        $comment->loadMissing('post.community');
        Gate::authorize('create', [Comment::class, $comment->post]);

        if (! $comment->post || ($comment->post->status ?? 'published') !== 'published') {
            $msg = 'Komentar tidak dapat ditambahkan pada postingan ini.';
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 403)
                : back()->with('error', $msg);
        }

        if ($comment->deleted_at !== null || $comment->isHidden()) {
            $msg = 'Komentar ini tidak dapat dibalas.';
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->with('error', $msg);
        }

        if ($comment->post->community && $comment->post->community->isClosed()) {
            $msg = 'Komunitas ini telah ditutup oleh Administrator.';
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 403)
                : back()->with('error', $msg);
        }

        $validated = $request->validate([
            'content' => ['required', 'string', 'max:5000'],
        ]);

        $reply = $comment->replies()->create([
            'user_id' => $request->user()->id,
            'post_id' => $comment->post_id,
            'content' => $validated['content'],
        ]);

        $reply->load(['user', 'post', 'votes']);

        $recipient = $comment->user;

        if ($recipient && $recipient->id !== $request->user()->id) {
            $recipient->notify(
                new CommentReplyNotification($reply)
            );
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Balasan berhasil ditambahkan.',
                'html' => $this->renderComment($reply),
                'comment_id' => $reply->id,
                'parent_id' => $comment->id,
            ], 201);
        }

        return back()->with('success', 'Balasan berhasil ditambahkan.');
    }

    public function update(Request $request, Comment $comment)
    {
        Gate::authorize('update', $comment);

        $validated = $request->validate([
            'content' => ['required', 'string', 'max:5000'],
        ]);

        $comment->update([
            'content' => $validated['content'],
        ]);

        if ($request->expectsJson()) {
            $comment->load(['user', 'post', 'votes']);

            return response()->json([
                'message' => 'Komentar berhasil diperbarui.',
                'html' => $this->renderComment($comment),
                'comment_id' => $comment->id,
            ]);
        }

        return back()->with('success', 'Komentar berhasil diperbarui.');
    }

    public function destroy(Request $request, Comment $comment)
    {
        Gate::authorize('delete', $comment);

        $comment->loadMissing('post.community');
        if ($request->user() && $request->user()->id !== $comment->user_id) {
            ModerationService::recordExternalDeletion($comment, $request->user());
        }

        $comment->content = '';
        $comment->deleted_at = now();
        if (SafeSchema::hasColumn('comments', 'is_hidden')) {
            $comment->is_hidden = false;
        }
        $comment->save();

        if ($request->expectsJson()) {
            $comment->load(['user', 'post', 'votes']);

            return response()->json([
                'message' => 'Komentar berhasil dihapus.',
                'html' => $this->renderComment($comment),
                'comment_id' => $comment->id,
            ]);
        }

        return back()->with('success', 'Komentar berhasil dihapus.');
    }

    private function renderComment(Comment $comment)
    {
        $comment->loadMissing(['user.moderatedCommunities', 'post.community']);

        $depth = 0;
        $parent = $comment->parent;

        while ($parent) {
            $depth++;
            $parent = $parent->parent;
        }

        $comment->setRelation('replies', collect());

        return view('components.comment-item', [
            'comment' => $comment,
            'depth' => $depth,
        ])->render();
    }
}
