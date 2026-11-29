<?php

namespace App\Policies;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;

class CommentPolicy
{
    public function create(User $user, Post $post): bool
    {
        if ($post->community && !$post->community->canBeViewedBy($user)) {
            return false;
        }

        return true;
    }

    public function update(User $user, Comment $comment): bool
    {
        return $comment->user_id === $user->id
            && $comment->deleted_at === null
            && ! $comment->isHidden();
    }

    public function delete(User $user, Comment $comment): bool
    {
        if ($comment->deleted_at !== null) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if ($comment->user_id === $user->id) {
            return true;
        }

        return $user->isModeratorOf(
            $comment->post->community_id
        );
    }

    public function moderate(User $user, Comment $comment): bool
    {
        if ($comment->deleted_at !== null) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        $communityId = $comment->post?->community_id;

        return $communityId !== null
            && $user->isAuthorizedOf($communityId);
    }
}
