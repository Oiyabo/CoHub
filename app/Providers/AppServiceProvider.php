<?php

namespace App\Providers;

use App\Mail\BrevoTransport;
use App\Models\Community;
use App\Support\SafeSchema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Mail::extend('brevo', function (array $config = []) {
            return new BrevoTransport(
                (string) ($config['key'] ?? config('services.brevo.key', ''))
            );
        });

        if (app()->environment('production')) {
            URL::forceScheme('https');
        }

        View::composer('layouts.app', function ($view) {
            $user = Auth::user();

            $joinedCommunities = $user
                ? $user->joinedCommunities()->orderBy('communities.name')->get()
                : collect();

            $joinedCommunityIds = $joinedCommunities->pluck('id');

            // Komunitas pilihan (publik, aktif, 3-5 teratas)
            $featuredCommunities = Community::query()
                ->whereRaw('communities.is_private IS FALSE')
                ->when(
                    SafeSchema::hasColumn('communities', 'is_closed'),
                    fn ($q) => $q->whereRaw('communities.is_closed IS FALSE')
                )
                ->withCount([
                    'posts as posts_count' => fn ($q) => $q->where('posts.status', 'published'),
                ])
                ->orderByDesc('posts_count')
                ->orderBy('communities.name')
                ->limit(5)
                ->get();

            $globalCommunities = Community::visibleTo($user)
                ->select(['communities.id', 'communities.name', 'communities.is_private'])
                ->get();

            $view->with(compact(
                'joinedCommunities',
                'joinedCommunityIds',
                'featuredCommunities',
                'globalCommunities'
            ));

            // Komunitas yang sedang ramai
            $trendingCommunities = Community::query()
                ->whereRaw('communities.is_private IS FALSE')
                ->when(
                    SafeSchema::hasColumn('communities', 'is_closed'),
                    fn ($q) => $q->whereRaw('communities.is_closed IS FALSE')
                )
                ->withCount([
                    'posts as posts_count' => function ($query) {
                        $query->where('posts.status', 'published');
                    },
                ])
                ->selectSub(
                    DB::table('posts')
                        ->join('votes', 'votes.post_id', '=', 'posts.id')
                        ->whereColumn('posts.community_id', 'communities.id')
                        ->where('posts.status', 'published')
                        ->selectRaw('COUNT(votes.id)'),
                    'votes_count'
                )
                ->orderByRaw(
                    '(SELECT COUNT(*) FROM posts
                        WHERE posts.community_id = communities.id
                        AND posts.status = ?) +
                     (SELECT COUNT(*) FROM posts
                        INNER JOIN votes ON votes.post_id = posts.id
                        WHERE posts.community_id = communities.id
                        AND posts.status = ?) DESC',
                    ['published', 'published']
                )
                ->limit(3)
                ->get();

            $view->with('trendingCommunities', $trendingCommunities);
        });
    }
}
