<?php

namespace App\Providers;

use App\Mail\BrevoTransport;
use App\Models\Community;
use Illuminate\Support\Facades\Auth;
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
            $featuredCommunities = Community::publicActive()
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

            $trendingCommunities = Community::trending(3)->get();

            $view->with(compact(
                'joinedCommunities',
                'joinedCommunityIds',
                'featuredCommunities',
                'globalCommunities',
                'trendingCommunities'
            ));
        });
    }
}
