<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\ModerationNotification;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class NotificationController extends Controller
{
    private static function isModeratorOrAdmin(User $user): bool
    {
        return $user->isAdmin()
            || $user->moderatedCommunities()->exists()
            || $user->createdCommunities()->exists();
    }

    public static function visibleUnreadCountFor(User $user): int
    {
        $unreadQuery = $user->unreadNotifications();
        self::applyModerationVisibility($unreadQuery, $user, self::isModeratorOrAdmin($user));

        return $unreadQuery->count();
    }

    private static function applyModerationVisibility($query, User $user, bool $isModOrAdmin): void
    {
        if ($isModOrAdmin) {
            return;
        }

        $isPgsql = DB::connection()->getDriverName() === 'pgsql';
        $userActions = ModerationNotification::USER_VISIBLE_ACTIONS;

        if ($isPgsql) {
            $allowedSql = collect($userActions)->map(fn ($a) => "'" . $a . "'")->implode(', ');
            $query->where(function ($q) use ($user, $allowedSql) {
                $q->whereRaw("(data::jsonb ->> 'category') IS DISTINCT FROM 'moderation'")
                    ->orWhere(function ($sub) use ($user, $allowedSql) {
                        $sub->whereRaw("(data::jsonb ->> 'category') = 'moderation'")
                            ->whereRaw("(data::jsonb ->> 'action_type') IN ({$allowedSql})")
                            ->whereRaw("(data::jsonb ->> 'target_user_id') = ?", [(string) $user->id]);
                    });
            });

            return;
        }

        $query->where(function ($q) use ($user, $userActions) {
            $q->whereNull('data->category')
                ->orWhere('data->category', '!=', 'moderation')
                ->orWhere(function ($sub) use ($user, $userActions) {
                    $sub->where('data->category', 'moderation')
                        ->whereIn('data->action_type', $userActions)
                        ->where(function ($target) use ($user) {
                            $target->where('data->target_user_id', (int) $user->id)
                                ->orWhere('data->target_user_id', (string) $user->id);
                        });
                });
        });
    }

    private function userHasOwnModerationNotices(User $user): bool
    {
        $isPgsql = DB::connection()->getDriverName() === 'pgsql';
        $userActions = ModerationNotification::USER_VISIBLE_ACTIONS;

        $query = $user->notifications();

        if ($isPgsql) {
            $allowedSql = collect($userActions)->map(fn ($a) => "'" . $a . "'")->implode(', ');

            return $query
                ->whereRaw("(data::jsonb ->> 'category') = 'moderation'")
                ->whereRaw("(data::jsonb ->> 'action_type') IN ({$allowedSql})")
                ->whereRaw("(data::jsonb ->> 'target_user_id') = ?", [(string) $user->id])
                ->exists();
        }

        return $query
            ->where('data->category', 'moderation')
            ->whereIn('data->action_type', $userActions)
            ->where(function ($target) use ($user) {
                $target->where('data->target_user_id', (int) $user->id)
                    ->orWhere('data->target_user_id', (string) $user->id);
            })
            ->exists();
    }

    // Menampilkan daftar notifikasi pengguna
    public function index(Request $request): View
    {
        $user = $request->user();
        $filter = $request->query('filter', 'all');

        $isModOrAdmin = self::isModeratorOrAdmin($user);
        $canSeeModeration = $isModOrAdmin || $this->userHasOwnModerationNotices($user);

        $allowedFilters = ['all', 'comment', 'reply', 'vote', 'moderation'];

        if (!in_array($filter, $allowedFilters, true)) {
            $filter = 'all';
        }

        if ($filter === 'moderation' && !$canSeeModeration) {
            $filter = 'all';
        }

        $query = $user->notifications()->latest();
        $isPgsql = DB::connection()->getDriverName() === 'pgsql';

        self::applyModerationVisibility($query, $user, $isModOrAdmin);

        if ($filter !== 'all') {
            if ($isPgsql) {
                $query->whereRaw(
                    "(data::jsonb ->> 'category') = ?",
                    [$filter]
                );
            } else {
                $query->where('data->category', $filter);
            }
        }

        $notifications = $query
            ->paginate(10)
            ->withQueryString();

        $actorIds = $notifications->getCollection()
            ->map(fn ($notification) => $notification->data['actor_id'] ?? null)
            ->filter()
            ->unique()
            ->values();

        $actorsById = $actorIds->isNotEmpty()
            ? User::whereIn('id', $actorIds)->get(['id', 'name', 'avatar_path'])->keyBy('id')
            : collect();

        // Menghitung notifikasi yang belum dibaca
        $unreadQuery = $user->unreadNotifications();
        self::applyModerationVisibility($unreadQuery, $user, $isModOrAdmin);
        $unreadCount = $unreadQuery->count();

        // Menghitung notifikasi yang sudah dibaca
        $readQuery = $user->notifications()->whereNotNull('read_at');
        self::applyModerationVisibility($readQuery, $user, $isModOrAdmin);
        $readCount = $readQuery->count();

        return view('notifications.index', compact(
            'notifications',
            'actorsById',
            'unreadCount',
            'readCount',
            'filter',
            'canSeeModeration'
        ));
    }

    // Menandai satu notifikasi sebagai sudah dibaca
    public function markAsRead(
        Request $request,
        string $notification
    ): RedirectResponse {

        $item = $request->user()
            ->notifications()
            ->where('id', $notification)
            ->firstOrFail();

        $item->markAsRead();

        // Mengarahkan pengguna ke postingan terkait
        $targetUrl = data_get($item->data, 'url');

        if (is_string($targetUrl) && $targetUrl !== '') {
            $targetHost = parse_url($targetUrl, PHP_URL_HOST);

            if ($targetHost === null || $targetHost === $request->getHost()) {
                return redirect()->to($targetUrl);
            }
        }

        return redirect()->route('notifications.index');
    }

    // Menandai seluruh notifikasi sebagai sudah dibaca
    public function markAllAsRead(Request $request): RedirectResponse
    {
        $request->user()
            ->unreadNotifications()
            ->update([
                'read_at' => now(),
            ]);

        return back()->with(
            'success',
            'Semua notifikasi berhasil ditandai sebagai dibaca.'
        );
    }

    // Menghapus satu notifikasi yang sudah dibaca
    public function destroy(
        Request $request,
        string $notification
    ): RedirectResponse {
        $item = $request->user()
            ->notifications()
            ->where('id', $notification)
            ->firstOrFail();

        if ($item->read_at === null) {
            return back()->with('error', 'Hanya notifikasi yang sudah dibaca yang dapat dihapus.');
        }

        $item->delete();

        return back()->with('success', 'Notifikasi berhasil dihapus.');
    }

    // Menghapus seluruh notifikasi yang sudah dibaca
    public function destroyAllRead(Request $request): RedirectResponse
    {
        $user = $request->user();
        $isModOrAdmin = $this->isModeratorOrAdmin($user);

        $query = $user->notifications()->whereNotNull('read_at');
        $this->applyModerationVisibility($query, $user, $isModOrAdmin);

        $query->delete();

        return back()->with('success', 'Semua notifikasi yang sudah dibaca berhasil dihapus.');
    }
}