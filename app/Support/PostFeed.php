<?php

namespace App\Support;

use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;

class PostFeed
{
    public const TABS = ['untuk-anda', 'terbaru', 'teratas', 'polling'];

    public static function normalizeTab(?string $tab): string
    {
        return in_array($tab, self::TABS, true) ? $tab : 'untuk-anda';
    }

    public static function get(?string $tab = null, int $limit = 30, ?User $user = null): Collection
    {
        $user = $user ?? auth()->user();

        $hasCommentHidden = SafeSchema::hasColumn('comments', 'is_hidden');
        $hasPostImages = SafeSchema::hasTable('post_images');
        $hasPolls = SafeSchema::hasTable('polls')
            && SafeSchema::hasTable('poll_options')
            && SafeSchema::hasTable('poll_votes');

        $relations = ['user.moderatedCommunities', 'community', 'votes', 'comments.user', 'comments.votes'];
        if ($hasPostImages) {
            $relations[] = 'images';
        }
        if ($hasPolls) {
            $relations[] = 'poll.options.votes.user';
            $relations[] = 'poll.votes';
        }

        $query = Post::query()
            ->where('status', 'published')
            ->with($relations)
            ->withCount([
                'comments' => fn($q) => $q->whereNull('deleted_at')->when($hasCommentHidden, fn ($c) => $c->where('is_hidden', false)),
                'votes as upvotes_count' => fn($q) => $q->where('vote_type', 'upvote'),
                'votes as downvotes_count' => fn($q) => $q->where('vote_type', 'downvote'),
            ]);

        self::applyVisibility($query, $user);
        self::applyTabFilter($query, $tab);
        self::applyOrder($query, $tab, $user);

        return $query->limit($limit)->get();
    }

    public static function ids(?string $tab = null, ?User $user = null): SupportCollection
    {
        $user = $user ?? auth()->user();

        $query = Post::query()
            ->where('status', 'published')
            ->select('posts.id');

        self::applyVisibility($query, $user);
        self::applyTabFilter($query, $tab);
        self::applyOrder($query, $tab, $user);

        return $query->pluck('id');
    }

    public static function applyTabFilter(Builder|Relation $query, ?string $tab): void
    {
        if (self::normalizeTab($tab) !== 'polling') {
            return;
        }

        if (! SafeSchema::hasTable('polls')) {
            $query->whereRaw('1 = 0');
            return;
        }

        $query->whereHas('poll');
    }

    public static function applyVisibility(Builder|Relation $query, ?User $user = null): void
    {
        $user = $user ?? auth()->user();

        if (SafeSchema::hasColumn('users', 'posts_hidden')) {
            $query->whereHas('user', fn ($u) => $u->where('posts_hidden', false));
        }

        self::applyCommunityVisibility($query, $user);
    }

    public static function applyCommunityVisibility(Builder|Relation $query, ?User $user = null): void
    {
        $user = $user ?? auth()->user();

        $query->where(function (Builder $q) use ($user) {
            $q->whereNull('posts.community_id')
                ->orWhereHas('community', fn (Builder $c) => $c->visibleTo($user));
        });
    }

    public static function applyOrder(Builder|Relation $query, ?string $tab, ?User $user = null): void
    {
        $tab = self::normalizeTab($tab);
        $user = $user ?? auth()->user();

        if ($tab === 'teratas') {
            $query->orderByRaw(
                "(select count(*) from votes where votes.post_id = posts.id and votes.vote_type = 'upvote')"
                . " - (select count(*) from votes where votes.post_id = posts.id and votes.vote_type = 'downvote') desc"
            )->orderBy('posts.created_at', 'desc')->orderBy('posts.id', 'desc');
        } elseif ($tab === 'terbaru' || $tab === 'polling') {
            $query->orderBy('posts.created_at', 'desc')->orderBy('posts.id', 'desc');
        } elseif ($tab === 'untuk-anda') {
            if ($user) {
                $query->orderByRaw(
                    "case when posts.community_id in (select community_id from community_members where user_id = ?) then 1 else 0 end desc",
                    [$user->id]
                );
            }

            $hasCommentHidden = SafeSchema::hasColumn('comments', 'is_hidden');
            $hiddenFilterSql = $hasCommentHidden
                ? (DB::connection()->getDriverName() === 'pgsql'
                    ? ' and comments.is_hidden is false'
                    : ' and comments.is_hidden = 0')
                : '';

            $query->orderByRaw(
                "((select count(*) from comments where comments.post_id = posts.id and comments.deleted_at is null{$hiddenFilterSql})"
                . " + (select count(*) from votes where votes.post_id = posts.id and votes.vote_type = 'upvote')) desc"
            )->orderBy('posts.created_at', 'desc')->orderBy('posts.id', 'desc');
        }
    }
}
