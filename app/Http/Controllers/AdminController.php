<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Community;
use App\Models\ModerationLog;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use App\Notifications\ModerationNotification;
use App\Services\CommunityService;
use App\Services\ModerationService;
use App\Support\SafeSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;

class AdminController extends Controller
{
    private function sidebarSummary(): array
    {
        $hasClosedCol = SafeSchema::hasColumn('communities', 'is_closed');
        $hasReportsTable = SafeSchema::hasTable('reports');

        return [
            'total_users'        => User::count(),
            'active_communities' => $hasClosedCol ? Community::where('is_closed', false)->count() : Community::count(),
            'total_posts'        => Post::count(),
            'pending_reports'    => $hasReportsTable ? Report::whereIn('status', ['new', 'reviewed'])->count() : 0,
        ];
    }

    private function formatShortRelative($date): string
    {
        if (! $date) {
            return '-';
        }

        $minutes = (int) $date->diffInMinutes(now());
        if ($minutes < 1) {
            return 'baru saja';
        }
        if ($minutes < 60) {
            return $minutes . 'm';
        }

        $hours = (int) $date->diffInHours(now());
        if ($hours < 24) {
            return $hours . 'j';
        }

        return (int) $date->diffInDays(now()) . 'h';
    }

    public function dashboard()
    {
        $sidebarStats = $this->sidebarSummary();
        $hasClosedCol = SafeSchema::hasColumn('communities', 'is_closed');
        $hasBlockedCol = SafeSchema::hasColumn('users', 'is_blocked');

        $tz = config('app.timezone', 'UTC');
        $todayStart = now($tz)->startOfDay();
        $rangeStart = $todayStart->copy()->subDays(6);
        $rangeEnd = $todayStart->copy()->endOfDay();

        $rangeStartUtc = $rangeStart->copy()->utc();
        $todayStartUtc = $todayStart->copy()->utc();
        $rangeEndUtc = $rangeEnd->copy()->utc();

        $stats = [
            'total_users'        => $sidebarStats['total_users'],
            'users_this_week'    => User::where('created_at', '>=', $rangeStartUtc)->count(),
            'total_communities'  => Community::count(),
            'active_communities' => $sidebarStats['active_communities'],
            'communities_new'    => Community::where('created_at', '>=', $rangeStartUtc)->count(),
            'total_posts'        => $sidebarStats['total_posts'],
            'posts_today'        => Post::where('created_at', '>=', $todayStartUtc)
                ->where('created_at', '<=', $rangeEndUtc)
                ->count(),
            'pending_reports'    => $sidebarStats['pending_reports'],
            'total_comments'     => Comment::whereNull('deleted_at')->count(),
            'closed_communities' => $hasClosedCol ? Community::where('is_closed', true)->count() : 0,
            'admin_count'        => User::where('role', 'admin')->count(),
            'blocked_count'      => $hasBlockedCol ? User::where('is_blocked', true)->count() : 0,
        ];

        $postBuckets = Post::where('created_at', '>=', $rangeStartUtc)
            ->where('created_at', '<=', $rangeEndUtc)
            ->get(['created_at'])
            ->groupBy(fn ($p) => $p->created_at->copy()->timezone($tz)->toDateString());

        $commentBuckets = Comment::whereNull('deleted_at')
            ->where('created_at', '>=', $rangeStartUtc)
            ->where('created_at', '<=', $rangeEndUtc)
            ->get(['created_at'])
            ->groupBy(fn ($c) => $c->created_at->copy()->timezone($tz)->toDateString());

        $activityData = [];
        for ($i = 6; $i >= 0; $i--) {
            $dateObj = $todayStart->copy()->subDays($i);
            $dateKey = $dateObj->toDateString();
            $posts = isset($postBuckets[$dateKey]) ? $postBuckets[$dateKey]->count() : 0;
            $comments = isset($commentBuckets[$dateKey]) ? $commentBuckets[$dateKey]->count() : 0;

            $activityData[] = [
                'date'      => $dateObj->format('d M'),
                'full_date' => $dateKey,
                'is_today'  => $i === 0,
                'posts'     => $posts,
                'comments'  => $comments,
                'total'     => $posts + $comments,
            ];
        }

        $maxTotal = collect($activityData)->max('total') ?? 0;
        $peakIndex = null;
        if ($maxTotal > 0) {
            foreach ($activityData as $idx => $item) {
                if ($item['total'] === $maxTotal) {
                    $peakIndex = $idx;
                }
            }
        }

        $activitySummary = [
            'posts_7d'    => collect($activityData)->sum('posts'),
            'comments_7d' => collect($activityData)->sum('comments'),
            'total_7d'    => collect($activityData)->sum('total'),
            'range_label' => $rangeStart->format('d M Y') . ' - ' . $todayStart->format('d M Y'),
        ];

        $recentUsers = User::latest()->take(5)->get()->map(function ($u) {
            return [
                'type'       => 'user',
                'actor'      => $u->name,
                'action'     => 'mendaftar akun baru',
                'time_short' => $this->formatShortRelative($u->created_at),
                'created_at' => $u->created_at,
            ];
        });

        $recentCommunities = Community::with('creator')->latest()->take(5)->get()->map(function ($c) {
            return [
                'type'       => 'community',
                'actor'      => $c->creator?->name ?? 'Administrator',
                'action'     => 'membuat komunitas c/' . $c->name,
                'time_short' => $this->formatShortRelative($c->created_at),
                'created_at' => $c->created_at,
            ];
        });

        $recentPosts = Post::with(['user', 'community'])->latest()->take(5)->get()->map(function ($p) {
            $target = $p->community ? ' di c/' . $p->community->name : '';

            return [
                'type'       => 'post',
                'actor'      => $p->user?->name ?? 'Pengguna',
                'action'     => 'membuat postingan "' . str($p->title)->limit(45) . '"' . $target,
                'time_short' => $this->formatShortRelative($p->created_at),
                'created_at' => $p->created_at,
            ];
        });

        $recentActivities = $recentUsers
            ->concat($recentCommunities)
            ->concat($recentPosts)
            ->sortByDesc('created_at')
            ->take(6)
            ->values();

        return view('admin.dashboard', compact('stats', 'sidebarStats', 'activityData', 'peakIndex', 'activitySummary', 'recentActivities'));
    }

    public function manageUsers(Request $request)
    {
        $search = trim((string) $request->get('search', ''));
        $filter = $request->get('filter', 'all');
        $hasBlockedCol = SafeSchema::hasColumn('users', 'is_blocked');

        $query = User::withCount(['posts', 'comments']);

        if ($search !== '') {
            $term = '%' . mb_strtolower($search) . '%';
            $query->where(function ($q) use ($term) {
                $q->whereRaw('LOWER(name) LIKE ?', [$term])
                  ->orWhereRaw("LOWER(COALESCE(username, '')) LIKE ?", [$term])
                  ->orWhereRaw('LOWER(email) LIKE ?', [$term]);
            });
        }

        if ($filter === 'admin') {
            $query->where('role', 'admin');
        } elseif ($filter === 'blocked' && $hasBlockedCol) {
            $query->where('is_blocked', true);
        } elseif ($filter === 'user') {
            $query->where('role', 'user');
        }

        $users = $query
            ->orderByRaw("case when role = 'admin' then 0 else 1 end asc")
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $sidebarStats = $this->sidebarSummary();

        return view('admin.users', compact('users', 'search', 'filter', 'sidebarStats'));
    }

    public function toggleBlockUser(Request $request, User $user)
    {
        if (! SafeSchema::hasColumn('users', 'is_blocked')) {
            return response()->json([
                'success' => false,
                'message' => 'Kolom blokir belum tersedia di database. Jalankan php artisan migrate terlebih dahulu.',
            ], 503);
        }

        if ($user->id === Auth::id()) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak dapat memblokir akun sendiri.',
            ], 403);
        }

        if ($user->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Admin tidak dapat diblokir.',
            ], 403);
        }

        $willBlock = ! $user->isBlocked();
        $hasReasonCol = SafeSchema::hasColumn('users', 'blocked_reason');
        $hasHidePostsCol = SafeSchema::hasColumn('users', 'posts_hidden');

        if ($willBlock) {
            $validated = $request->validate([
                'reason'     => ['nullable', 'string', 'max:255'],
                'hide_posts' => ['nullable', 'boolean'],
            ]);

            $payload = ['is_blocked' => true];
            if ($hasReasonCol) {
                $payload['blocked_reason'] = $validated['reason'] ?? null;
            }
            if ($hasHidePostsCol) {
                $payload['posts_hidden'] = $request->boolean('hide_posts', false);
            }

            $user->update($payload);
        } else {
            $payload = ['is_blocked' => false];
            if ($hasReasonCol) {
                $payload['blocked_reason'] = null;
            }
            if ($hasHidePostsCol) {
                $payload['posts_hidden'] = false;
            }

            $user->update($payload);
        }

        $action = $user->isBlocked() ? 'block_user' : 'unblock_user';
        ModerationService::recordLog(
            community: null,
            actor: Auth::user(),
            action: $user->isBlocked() ? 'block' : 'unblock',
            targetType: 'user',
            targetId: $user->id,
            snapshot: $user->username ? '@' . $user->username : $user->name,
            authorId: $user->id,
            note: $user->isBlocked() ? ($user->blocked_reason ?? null) : null,
            reportsAffected: 0
        );

        ModerationNotification::send(
            actor: Auth::user(),
            actionType: $action,
            targetUser: $user
        );

        return response()->json([
            'success'      => true,
            'is_blocked'   => $user->isBlocked(),
            'posts_hidden' => (bool) ($user->posts_hidden ?? false),
            'message'      => $user->isBlocked()
                ? "Akun {$user->name} berhasil diblokir."
                : "Akun {$user->name} berhasil diaktifkan kembali.",
        ]);
    }

    public function manageCommunities(Request $request)
    {
        $search = trim((string) $request->get('search', ''));
        $status = $request->get('status', 'all');
        $hasClosedCol = SafeSchema::hasColumn('communities', 'is_closed');

        $openReportsByCommunity = SafeSchema::hasTable('reports')
            ? Report::where('reportable_type', 'community')
                ->whereIn('status', ['new', 'reviewed'])
                ->selectRaw('reportable_id, count(*) as total')
                ->groupBy('reportable_id')
                ->pluck('total', 'reportable_id')
            : collect();

        $communities = Community::with('creator')
            ->withCount(['posts', 'members'])
            ->when($search !== '', fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', ['%' . mb_strtolower($search) . '%']))
            ->when($hasClosedCol && $status === 'active', fn ($q) => $q->where('is_closed', false))
            ->when($hasClosedCol && $status === 'closed', fn ($q) => $q->where('is_closed', true))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $sidebarStats = $this->sidebarSummary();

        return view('admin.communities', compact('communities', 'search', 'status', 'openReportsByCommunity', 'sidebarStats'));
    }

    public function toggleCloseCommunity(Community $community)
    {
        if (! SafeSchema::hasColumn('communities', 'is_closed')) {
            return response()->json([
                'success' => false,
                'message' => 'Kolom status tutup komunitas belum tersedia di database. Jalankan php artisan migrate terlebih dahulu.',
            ], 503);
        }

        $community->update(['is_closed' => ! $community->isClosed()]);

        $action = $community->isClosed() ? 'close_community' : 'reopen_community';
        ModerationService::recordLog(
            community: $community,
            actor: Auth::user(),
            action: $community->isClosed() ? 'close' : 'reopen',
            targetType: 'community',
            targetId: $community->id,
            snapshot: 'c/' . $community->name,
            authorId: $community->created_by,
            reportsAffected: 0
        );

        ModerationNotification::send(
            actor: Auth::user(),
            actionType: $action,
            community: $community
        );

        return response()->json([
            'success'   => true,
            'is_closed' => $community->isClosed(),
            'message'   => $community->isClosed()
                ? "Komunitas c/{$community->name} berhasil ditutup."
                : "Komunitas c/{$community->name} berhasil dibuka kembali.",
        ]);
    }

    public function deleteCommunity(Community $community)
    {
        $name = $community->name;
        $communityId = $community->id;
        $creatorId = $community->created_by;
        $deletedReportsCount = SafeSchema::hasTable('reports')
            ? Report::where('reportable_type', 'community')->where('reportable_id', $communityId)->count()
            : 0;

        CommunityService::deleteCommunity($community);

        ModerationService::recordLog(
            community: null,
            actor: Auth::user(),
            action: 'delete',
            targetType: 'community',
            targetId: $communityId,
            snapshot: 'c/' . $name,
            authorId: $creatorId,
            reportsAffected: $deletedReportsCount
        );

        return response()->json([
            'success' => true,
            'message' => "Komunitas c/{$name} berhasil dihapus.",
        ]);
    }

    public function manageReports(Request $request)
    {
        $sidebarStats = $this->sidebarSummary();

        $tab = in_array($request->get('tab', 'reports'), ['reports', 'logs'], true)
            ? $request->get('tab', 'reports')
            : 'reports';

        $allowedStatuses = ['all', 'new', 'reviewed', 'resolved', 'dismissed'];
        $allowedTypes = ['all', 'post', 'comment', 'user', 'community'];
        $allowedActions = ['all', 'approve', 'hide', 'delete', 'dismiss', 'resolve', 'block', 'unblock', 'close', 'reopen'];
        $allowedSorts = ['latest', 'most_reported', 'priority'];

        $statusFilter = in_array($request->get('status', 'all'), $allowedStatuses, true)
            ? $request->get('status', 'all')
            : 'all';
        $typeFilter = in_array($request->get('type', 'all'), $allowedTypes, true)
            ? $request->get('type', 'all')
            : 'all';
        $actionFilter = in_array($request->get('action', 'all'), $allowedActions, true)
            ? $request->get('action', 'all')
            : 'all';
        $sort = in_array($request->get('sort', 'latest'), $allowedSorts, true)
            ? $request->get('sort', 'latest')
            : 'latest';
        $search = trim((string) $request->get('search', ''));

        $counters = $this->buildReportCounters($tab, $statusFilter, $actionFilter);
        $statusCounts = $counters['status_counts'];
        $typeCounts = $counters['type_counts'];
        $actionCounts = $counters['action_counts'];

        $hasReportsTable = SafeSchema::hasTable('reports');
        $hasLogsTable = SafeSchema::hasTable('moderation_logs');

        $logs = new LengthAwarePaginator([], 0, 15);
        $reports = new LengthAwarePaginator([], 0, 15);

        if ($tab === 'logs') {
            if ($hasLogsTable) {
                $logs = ModerationLog::with(['community', 'moderator', 'targetAuthor'])
                    ->when($actionFilter !== 'all', fn ($q) => $q->where('action', $actionFilter))
                    ->when($typeFilter !== 'all', fn ($q) => $q->where('target_type', $typeFilter))
                    ->when($search !== '', function (Builder $q) use ($search) {
                        $term = '%' . mb_strtolower($search) . '%';
                        $q->where(function (Builder $sub) use ($term) {
                            $sub->whereRaw('LOWER(target_snapshot) LIKE ?', [$term])
                                ->orWhereRaw("LOWER(COALESCE(note, '')) LIKE ?", [$term])
                                ->orWhereHas('community', fn ($c) => $c->whereRaw('LOWER(name) LIKE ?', [$term]))
                                ->orWhereHas('moderator', fn ($m) => $m->whereRaw('LOWER(name) LIKE ?', [$term]))
                                ->orWhereHas('targetAuthor', fn ($a) => $a->whereRaw('LOWER(name) LIKE ?', [$term]));
                        });
                    })
                    ->latest()
                    ->paginate(15)
                    ->withQueryString();
            }

            return view('admin.reports', compact(
                'tab',
                'reports',
                'logs',
                'sidebarStats',
                'statusFilter',
                'typeFilter',
                'actionFilter',
                'sort',
                'search',
                'statusCounts',
                'typeCounts',
                'actionCounts'
            ));
        }

        if (! $hasReportsTable) {
            return view('admin.reports', compact(
                'tab',
                'reports',
                'logs',
                'sidebarStats',
                'statusFilter',
                'typeFilter',
                'actionFilter',
                'sort',
                'search',
                'statusCounts',
                'typeCounts',
                'actionCounts'
            ));
        }

        $matchingReports = Report::with(['reporter', 'reviewer'])
            ->when($statusFilter !== 'all', fn ($q) => $q->where('status', $statusFilter))
            ->when($typeFilter !== 'all', fn ($q) => $q->where('reportable_type', $typeFilter))
            ->latest()
            ->get();

        $resolvedTargets = [];
        $grouped = $matchingReports->groupBy(fn ($r) => $r->reportable_type . ':' . $r->reportable_id);

        $groups = $grouped->map(function ($items) use (&$resolvedTargets) {
            $representative = $items->first();
            $cacheKey = $representative->reportable_type . ':' . $representative->reportable_id;

            if (! array_key_exists($cacheKey, $resolvedTargets)) {
                $resolvedTargets[$cacheKey] = $representative->resolveTarget();
            }

            $targetMeta = $this->formatReportTargetMeta($representative, $resolvedTargets[$cacheKey]);

            $mappedItems = $items->map(function ($item) {
                $reporterDisplay = $item->reporter
                    ? $item->reporter->name . ($item->reporter->username ? ' (@' . $item->reporter->username . ')' : '')
                    : 'Pengguna tidak dikenal';

                return [
                    'id' => $item->id,
                    'reporter_id' => $item->reporter_id,
                    'reporter' => $reporterDisplay,
                    'reason' => $item->reason,
                    'status' => $item->status,
                    'status_label' => $item->status_label,
                    'reported_at_human' => $item->created_at?->locale('id')->diffForHumans() ?? '-',
                    'reported_at_formatted' => $item->created_at?->format('d M Y, H:i') ?? '-',
                ];
            })->values();

            $groupStatus = 'dismissed';
            if ($items->contains('status', 'new')) {
                $groupStatus = 'new';
            } elseif ($items->contains('status', 'reviewed')) {
                $groupStatus = 'reviewed';
            } elseif ($items->contains('status', 'resolved')) {
                $groupStatus = 'resolved';
            }

            $groupStatusLabel = match ($groupStatus) {
                'new' => 'Baru',
                'reviewed' => 'Ditinjau',
                'resolved' => 'Selesai',
                'dismissed' => 'Diabaikan',
                default => ucfirst($groupStatus),
            };

            $firstItem = $mappedItems->first();
            $uniqueReporters = $items->pluck('reporter_id')->filter()->unique()->count();
            $distinctReasons = $items->pluck('reason')->map(fn ($r) => trim((string) $r))->filter()->unique()->count();

            $representative->display_title = $targetMeta['display_title'];
            $representative->display_meta = $targetMeta['display_meta'];
            $representative->target_url = $targetMeta['target_url'];
            $representative->moderation_url = $targetMeta['moderation_url'];
            $representative->target_state = $targetMeta['target_state'];
            $representative->target_state_label = $targetMeta['target_state_label'];
            $representative->can_moderate_content = $targetMeta['can_moderate_content'];
            $representative->can_delete_target = $targetMeta['can_delete_target'];
            $representative->reporter_display = $firstItem['reporter'];
            $representative->reported_at_human = $firstItem['reported_at_human'];
            $representative->reported_at_formatted = $firstItem['reported_at_formatted'];
            $representative->report_count = $items->count();
            $representative->active_count = $items->whereIn('status', ['new', 'reviewed'])->count();
            $representative->unique_reporters_count = $uniqueReporters > 0 ? $uniqueReporters : $items->count();
            $representative->distinct_reasons_count = $distinctReasons;
            $representative->group_status = $groupStatus;
            $representative->group_status_label = $groupStatusLabel;
            $representative->group_items = $mappedItems->all();
            $representative->latest_timestamp = $representative->created_at?->timestamp ?? 0;

            return $representative;
        })->values();

        if ($search !== '') {
            $term = mb_strtolower($search);
            $groups = $groups->filter(function ($group) use ($term) {
                if (
                    str_contains(mb_strtolower($group->display_title), $term)
                    || str_contains(mb_strtolower($group->display_meta), $term)
                    || str_contains(mb_strtolower($group->type_label), $term)
                    || str_contains(mb_strtolower($group->group_status_label), $term)
                ) {
                    return true;
                }

                foreach ($group->group_items as $item) {
                    if (
                        str_contains(mb_strtolower($item['reporter']), $term)
                        || str_contains(mb_strtolower($item['reason']), $term)
                    ) {
                        return true;
                    }
                }

                return false;
            })->values();
        }

        $statusPriority = ['new' => 0, 'reviewed' => 1, 'resolved' => 2, 'dismissed' => 3];

        $groups = $groups->sort(function ($a, $b) use ($sort, $statusPriority) {
            if ($sort === 'most_reported') {
                return ($b->report_count <=> $a->report_count)
                    ?: ($b->active_count <=> $a->active_count)
                    ?: ($b->latest_timestamp <=> $a->latest_timestamp);
            }

            if ($sort === 'priority') {
                $pa = $statusPriority[$a->group_status] ?? 4;
                $pb = $statusPriority[$b->group_status] ?? 4;

                return ($pa <=> $pb)
                    ?: ($b->report_count <=> $a->report_count)
                    ?: ($b->latest_timestamp <=> $a->latest_timestamp);
            }

            return $b->latest_timestamp <=> $a->latest_timestamp;
        })->values();

        $perPage = 15;
        $page = LengthAwarePaginator::resolveCurrentPage();
        $pagedItems = $groups->slice(($page - 1) * $perPage, $perPage)->values();

        $reports = (new LengthAwarePaginator(
            $pagedItems,
            $groups->count(),
            $perPage,
            $page,
            ['path' => route('admin.reports.index')]
        ))->withQueryString();

        return view('admin.reports', compact(
            'tab',
            'reports',
            'logs',
            'sidebarStats',
            'statusFilter',
            'typeFilter',
            'actionFilter',
            'sort',
            'search',
            'statusCounts',
            'typeCounts',
            'actionCounts'
        ));
    }

    private function formatReportTargetMeta(Report $report, $target): array
    {
        $title = 'Konten tidak tersedia';
        $meta = 'Target sudah tidak tersedia';
        $targetUrl = null;
        $moderationUrl = null;
        $targetState = 'deleted';
        $targetStateLabel = 'Terhapus';
        $canModerateContent = false;
        $canDeleteTarget = $target !== null;

        if ($report->reportable_type === 'community' && $target) {
            $title = 'c/' . $target->name;
            $creator = $target->creator?->name ?? 'Administrator';
            $meta = 'dibuat oleh ' . $creator;
            $targetUrl = route('communities.show', $target->name);
            $isClosed = $target->isClosed();
            $targetState = $isClosed ? 'closed' : 'active';
            $targetStateLabel = $isClosed ? 'Ditutup' : 'Aktif';
        } elseif ($report->reportable_type === 'post' && $target) {
            $title = '"' . $target->title . '"';
            $comm = $target->community ? 'c/' . $target->community->name : 'Postingan umum';
            $authorName = $target->user?->name ?? 'Pengguna';
            $meta = $comm . ' · oleh ' . $authorName;
            $targetUrl = route('posts.show', $target);
            if ($target->community) {
                $moderationUrl = route('communities.moderation.index', $target->community->name);
            }
            $state = ModerationService::resolveTargetState($target);
            $targetState = $state['state'];
            $targetStateLabel = $state['label'];
            $canModerateContent = ($target->status ?? 'published') !== 'draft';
        } elseif ($report->reportable_type === 'comment' && $target) {
            $postTitle = $target->post?->title ?? 'Postingan';
            $title = 'Komentar pada "' . str($postTitle)->limit(38) . '"';
            $comm = $target->post?->community ? 'c/' . $target->post->community->name : 'Postingan umum';
            $snippet = $target->deleted_at ? '[Komentar telah dihapus]' : '"' . str($target->content)->limit(55) . '"';
            $meta = $comm . ' · ' . $snippet;
            $targetUrl = $target->post ? route('posts.show', $target->post) : null;
            if ($target->post?->community) {
                $moderationUrl = route('communities.moderation.index', $target->post->community->name);
            }
            $state = ModerationService::resolveTargetState($target);
            $targetState = $state['state'];
            $targetStateLabel = $state['label'];
            $canModerateContent = $target->deleted_at === null;
            $canDeleteTarget = $target->deleted_at === null;
        } elseif ($report->reportable_type === 'user' && $target) {
            $title = $target->username ? '@' . $target->username : $target->name;
            $meta = $target->name;
            $targetUrl = $target->username ? route('profile.show', ['user' => $target->username]) : null;
            $isBlocked = $target->isBlocked();
            $targetState = $isBlocked ? 'blocked' : 'active';
            $targetStateLabel = $isBlocked ? 'Diblokir' : 'Aktif';
            $canDeleteTarget = ! $target->isAdmin() && $target->id !== Auth::id();
        }

        return [
            'display_title'        => $title,
            'display_meta'         => $meta,
            'target_url'           => $targetUrl,
            'moderation_url'       => $moderationUrl,
            'target_state'         => $targetState,
            'target_state_label'   => $targetStateLabel,
            'can_moderate_content' => $canModerateContent,
            'can_delete_target'    => $canDeleteTarget,
        ];
    }

    private function buildReportCounters(string $tab = 'reports', string $statusFilter = 'all', string $actionFilter = 'all'): array
    {
        $hasReportsTable = SafeSchema::hasTable('reports');
        $hasLogsTable = SafeSchema::hasTable('moderation_logs');

        $statusCounts = [
            'all' => 0,
            'new' => 0,
            'reviewed' => 0,
            'resolved' => 0,
            'dismissed' => 0,
        ];
        $typeCounts = [
            'all' => 0,
            'post' => 0,
            'comment' => 0,
            'user' => 0,
            'community' => 0,
        ];
        $actionCounts = [
            'all' => 0,
            'approve' => 0,
            'hide' => 0,
            'delete' => 0,
            'dismiss' => 0,
            'resolve' => 0,
            'block' => 0,
            'unblock' => 0,
            'close' => 0,
            'reopen' => 0,
        ];

        if ($hasLogsTable) {
            $logRaw = ModerationLog::selectRaw('action, count(*) as total')
                ->groupBy('action')
                ->pluck('total', 'action');

            $actionCounts = [
                'all' => (int) $logRaw->sum(),
                'approve' => (int) ($logRaw['approve'] ?? 0),
                'hide' => (int) ($logRaw['hide'] ?? 0),
                'delete' => (int) ($logRaw['delete'] ?? 0),
                'dismiss' => (int) ($logRaw['dismiss'] ?? 0),
                'resolve' => (int) ($logRaw['resolve'] ?? 0),
                'block' => (int) ($logRaw['block'] ?? 0),
                'unblock' => (int) ($logRaw['unblock'] ?? 0),
                'close' => (int) ($logRaw['close'] ?? 0),
                'reopen' => (int) ($logRaw['reopen'] ?? 0),
            ];
        }

        if ($hasReportsTable) {
            $statusRaw = Report::selectRaw('status, count(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status');

            $statusCounts = [
                'all' => (int) $statusRaw->sum(),
                'new' => (int) ($statusRaw['new'] ?? 0),
                'reviewed' => (int) ($statusRaw['reviewed'] ?? 0),
                'resolved' => (int) ($statusRaw['resolved'] ?? 0),
                'dismissed' => (int) ($statusRaw['dismissed'] ?? 0),
            ];
        }

        if ($tab === 'logs' && $hasLogsTable) {
            $logTypeRaw = ModerationLog::when($actionFilter !== 'all', fn ($q) => $q->where('action', $actionFilter))
                ->selectRaw('target_type, count(*) as total')
                ->groupBy('target_type')
                ->pluck('total', 'target_type');

            $typeCounts = [
                'all' => (int) $logTypeRaw->sum(),
                'post' => (int) ($logTypeRaw['post'] ?? 0),
                'comment' => (int) ($logTypeRaw['comment'] ?? 0),
                'user' => (int) ($logTypeRaw['user'] ?? 0),
                'community' => (int) ($logTypeRaw['community'] ?? 0),
            ];
        } elseif ($hasReportsTable) {
            $typeRaw = Report::when($statusFilter !== 'all', fn ($q) => $q->where('status', $statusFilter))
                ->selectRaw('reportable_type, count(*) as total')
                ->groupBy('reportable_type')
                ->pluck('total', 'reportable_type');

            $typeCounts = [
                'all' => (int) $typeRaw->sum(),
                'post' => (int) ($typeRaw['post'] ?? 0),
                'comment' => (int) ($typeRaw['comment'] ?? 0),
                'user' => (int) ($typeRaw['user'] ?? 0),
                'community' => (int) ($typeRaw['community'] ?? 0),
            ];
        }

        return [
            'status_counts'   => $statusCounts,
            'type_counts'     => $typeCounts,
            'action_counts'   => $actionCounts,
            'pending_reports' => $statusCounts['new'] + $statusCounts['reviewed'],
        ];
    }

    private function buildGroupReportState(Report $report): array
    {
        $items = Report::with('reporter')
            ->where('reportable_type', $report->reportable_type)
            ->where('reportable_id', $report->reportable_id)
            ->latest()
            ->get();

        $groupStatus = 'dismissed';
        if ($items->contains('status', 'new')) {
            $groupStatus = 'new';
        } elseif ($items->contains('status', 'reviewed')) {
            $groupStatus = 'reviewed';
        } elseif ($items->contains('status', 'resolved')) {
            $groupStatus = 'resolved';
        }

        $groupStatusLabel = match ($groupStatus) {
            'new'       => 'Baru',
            'reviewed'  => 'Ditinjau',
            'resolved'  => 'Selesai',
            'dismissed' => 'Diabaikan',
            default     => ucfirst($groupStatus),
        };

        $mappedItems = $items->map(function ($item) {
            $reporterDisplay = $item->reporter
                ? $item->reporter->name . ($item->reporter->username ? ' (@' . $item->reporter->username . ')' : '')
                : 'Pengguna tidak dikenal';

            return [
                'id'                    => $item->id,
                'reporter_id'           => $item->reporter_id,
                'reporter'              => $reporterDisplay,
                'reason'                => $item->reason,
                'status'                => $item->status,
                'status_label'          => $item->status_label,
                'reported_at_human'     => $item->created_at?->locale('id')->diffForHumans() ?? '-',
                'reported_at_formatted' => $item->created_at?->format('d M Y, H:i') ?? '-',
            ];
        })->values()->all();

        return [
            'group_status'       => $groupStatus,
            'group_status_label' => $groupStatusLabel,
            'group_items'        => $mappedItems,
        ];
    }

    public function reviewReport(Request $request, Report $report)
    {
        $validated = $request->validate([
            'status'         => ['required_without:content_action', 'nullable', 'in:reviewed,resolved,dismissed'],
            'content_action' => ['nullable', 'in:approve,hide,delete'],
            'note'           => ['nullable', 'string', 'max:255'],
            'apply_to_group' => ['sometimes', 'boolean'],
            'status_filter'  => ['nullable', 'string'],
        ]);

        $statusFilter = in_array($request->input('status_filter', 'all'), ['all', 'new', 'reviewed', 'resolved', 'dismissed'], true)
            ? $request->input('status_filter', 'all')
            : 'all';

        if (! empty($validated['content_action'])) {
            $target = $report->resolveTarget();
            if (! ($target instanceof Post || $target instanceof Comment)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aksi moderasi konten hanya berlaku untuk postingan atau komentar yang masih tersedia.',
                ], 422);
            }

            if ($target instanceof Comment && $target->deleted_at !== null) {
                return response()->json([
                    'success' => false,
                    'message' => 'Komentar ini sudah dihapus permanen.',
                ], 422);
            }

            $community = $target instanceof Post ? $target->community : $target->post?->community;
            $result = ModerationService::applyAction(
                target: $target,
                action: $validated['content_action'],
                actor: Auth::user(),
                community: $community,
                triggerReport: $report,
                note: $validated['note'] ?? null
            );

            if ($result['error_status'] !== null) {
                return response()->json([
                    'success' => false,
                    'message' => $result['message'],
                ], $result['error_status']);
            }

            $actionMsg = match ($validated['content_action']) {
                'hide'    => 'Konten disembunyikan dari publik dan laporan diselesaikan.',
                'approve' => 'Konten ditampilkan kembali dan laporan diselesaikan.',
                'delete'  => 'Konten dihapus dan laporan diselesaikan.',
            };

            $counters = $this->buildReportCounters('reports', $statusFilter);
            $groupState = $this->buildGroupReportState($report);

            return response()->json([
                'success'              => true,
                'status'               => $result['report_status'],
                'status_label'         => $result['report_status_label'],
                'target_state'         => $result['target_state'],
                'target_state_label'   => $result['target_state_label'],
                'can_moderate_content' => $validated['content_action'] !== 'delete',
                'target_url'           => $validated['content_action'] === 'delete' && $target instanceof Post ? null : ($target instanceof Post ? route('posts.show', $target) : ($target->post ? route('posts.show', $target->post) : null)),
                'updated_count'        => $result['updated_count'],
                'group_status'         => $groupState['group_status'],
                'group_status_label'   => $groupState['group_status_label'],
                'group_items'          => $groupState['group_items'],
                'status_counts'        => $counters['status_counts'],
                'type_counts'          => $counters['type_counts'],
                'action_counts'        => $counters['action_counts'],
                'pending_reports'      => $counters['pending_reports'],
                'message'              => $actionMsg,
            ]);
        }

        $payload = [
            'status'      => $validated['status'],
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
        ];

        $updatedCount = 1;
        $reporterIds = [$report->reporter_id];

        if ($request->boolean('apply_to_group', false)) {
            $groupQuery = Report::where('reportable_type', $report->reportable_type)
                ->where('reportable_id', $report->reportable_id);

            $activeQuery = (clone $groupQuery)->whereIn('status', ['new', 'reviewed']);
            if ($activeQuery->count() > 0) {
                $reporterIds = (clone $activeQuery)->pluck('reporter_id')->all();
                $updatedCount = $activeQuery->update($payload);
            } else {
                $reporterIds = (clone $groupQuery)->pluck('reporter_id')->all();
                $updatedCount = $groupQuery->update($payload);
            }

            $report->refresh();
        } else {
            $report->update($payload);
        }

        if (in_array($validated['status'], ['resolved', 'dismissed'], true)) {
            $target = $report->resolveTarget();
            $targetMeta = $this->formatReportTargetMeta($report, $target);
            $community = match (true) {
                $target instanceof Community => $target,
                $target instanceof Post      => $target->community,
                $target instanceof Comment   => $target->post?->community,
                default                      => null,
            };

            $snapshot = match (true) {
                $target instanceof Post || $target instanceof Comment => ModerationService::snapshotFor($target),
                default => $targetMeta['display_title'],
            };

            $authorId = match (true) {
                $target instanceof Post || $target instanceof Comment => $target->user_id,
                $target instanceof Community => $target->created_by,
                $target instanceof User => $target->id,
                default => null,
            };

            ModerationService::recordLog(
                community: $community,
                actor: Auth::user(),
                action: $validated['status'] === 'dismissed' ? 'dismiss' : 'resolve',
                targetType: $report->reportable_type,
                targetId: (int) $report->reportable_id,
                snapshot: $snapshot,
                authorId: $authorId,
                reportId: $report->id,
                note: $validated['note'] ?? null,
                reportsAffected: max(1, $updatedCount)
            );

            ModerationService::notifyReporters(
                reporterIds: $reporterIds,
                outcome: $validated['status'],
                actor: Auth::user(),
                community: $community,
                targetLabel: $targetMeta['display_title'],
                contentUrl: $targetMeta['target_url'],
                authorId: $authorId
            );
        }

        $msg = $updatedCount > 1
            ? "{$updatedCount} laporan untuk target ini diperbarui menjadi {$report->status_label}."
            : "Status laporan #{$report->id} diperbarui menjadi {$report->status_label}.";

        $counters = $this->buildReportCounters('reports', $statusFilter);
        $groupState = $this->buildGroupReportState($report);

        return response()->json([
            'success'            => true,
            'status'             => $report->status,
            'status_label'       => $report->status_label,
            'updated_count'      => $updatedCount,
            'group_status'       => $groupState['group_status'],
            'group_status_label' => $groupState['group_status_label'],
            'group_items'        => $groupState['group_items'],
            'status_counts'      => $counters['status_counts'],
            'type_counts'        => $counters['type_counts'],
            'action_counts'      => $counters['action_counts'],
            'pending_reports'    => $counters['pending_reports'],
            'message'            => $msg,
        ]);
    }

    public function deleteReport(Request $request, Report $report)
    {
        $deleteTarget = $request->boolean('delete_target', false);
        $applyToGroup = $request->boolean('apply_to_group', false);
        $statusFilter = in_array($request->input('status_filter', 'all'), ['all', 'new', 'reviewed', 'resolved', 'dismissed'], true)
            ? $request->input('status_filter', 'all')
            : 'all';

        $affectedReportsCount = $applyToGroup
            ? Report::where('reportable_type', $report->reportable_type)->where('reportable_id', $report->reportable_id)->count()
            : 1;

        if ($deleteTarget) {
            $target = $report->resolveTarget();
            if ($target instanceof Community) {
                $commName = $target->name;
                $commId = $target->id;
                $commCreator = $target->created_by;
                CommunityService::deleteCommunity($target);
                ModerationService::recordLog(
                    community: null,
                    actor: Auth::user(),
                    action: 'delete',
                    targetType: 'community',
                    targetId: $commId,
                    snapshot: 'c/' . $commName,
                    authorId: $commCreator,
                    note: $report->reason,
                    reportsAffected: $affectedReportsCount
                );
            } elseif ($target instanceof Post) {
                ModerationService::recordExternalDeletion($target, Auth::user());
                ModerationService::deletePostAssets($target);
                $target->delete();
            } elseif ($target instanceof Comment) {
                ModerationService::recordExternalDeletion($target, Auth::user());
                $target->content = '';
                $target->deleted_at = now();
                if (SafeSchema::hasColumn('comments', 'is_hidden')) {
                    $target->is_hidden = false;
                }
                $target->save();
            } elseif ($target instanceof User && ! $target->isAdmin() && $target->id !== Auth::id() && SafeSchema::hasColumn('users', 'is_blocked')) {
                $payload = ['is_blocked' => true];
                if (SafeSchema::hasColumn('users', 'blocked_reason')) {
                    $payload['blocked_reason'] = $report->reason;
                }
                $target->update($payload);
                ModerationService::recordLog(
                    community: null,
                    actor: Auth::user(),
                    action: 'block',
                    targetType: 'user',
                    targetId: $target->id,
                    snapshot: $target->username ? '@' . $target->username : $target->name,
                    authorId: $target->id,
                    note: $report->reason,
                    reportsAffected: $affectedReportsCount
                );
                ModerationNotification::send(
                    actor: Auth::user(),
                    actionType: 'block_user',
                    targetUser: $target
                );
            }
        }

        if ($applyToGroup) {
            $deletedCount = Report::where('reportable_type', $report->reportable_type)
                ->where('reportable_id', $report->reportable_id)
                ->delete();
        } else {
            $report->delete();
            $deletedCount = 1;
        }

        $message = $deleteTarget
            ? 'Target pelanggaran dan laporan berhasil ditindak.'
            : ($deletedCount > 1
                ? "{$deletedCount} laporan untuk target ini berhasil dihapus."
                : 'Laporan berhasil dihapus.');

        $counters = $this->buildReportCounters('reports', $statusFilter);

        return response()->json([
            'success'         => true,
            'deleted_count'   => $deletedCount,
            'status_counts'   => $counters['status_counts'],
            'type_counts'     => $counters['type_counts'],
            'action_counts'   => $counters['action_counts'],
            'pending_reports' => $counters['pending_reports'],
            'message'         => $message,
        ]);
    }

    public function storeReport(Request $request)
    {
        if (! SafeSchema::hasTable('reports')) {
            return $this->reportErrorResponse(
                $request,
                'Fitur laporan belum aktif di database. Jalankan php artisan migrate terlebih dahulu.',
                503
            );
        }

        $request->merge([
            'reason' => trim((string) $request->input('reason', '')),
        ]);

        $validated = $request->validate([
            'reportable_type' => ['required', 'in:community,post,comment,user'],
            'reportable_id'   => ['required', 'integer', 'min:1'],
            'reason'          => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $target = match ($validated['reportable_type']) {
            'community' => Community::find($validated['reportable_id']),
            'post'      => Post::with('community')->find($validated['reportable_id']),
            'comment'   => Comment::with('post.community')->find($validated['reportable_id']),
            'user'      => User::find($validated['reportable_id']),
            default     => null,
        };

        if (! $target || ($target instanceof Comment && $target->deleted_at !== null)) {
            return $this->reportErrorResponse(
                $request,
                'Target yang dilaporkan tidak ditemukan atau sudah dihapus.',
                $target ? 422 : 404
            );
        }

        $reporter = Auth::user();

        if ($target instanceof Post) {
            if (($target->status ?? 'published') === 'draft') {
                return $this->reportErrorResponse(
                    $request,
                    'Postingan draft tidak dapat dilaporkan.',
                    404
                );
            }

            if ($target->community && ! $target->community->canBeViewedBy($reporter)) {
                return $this->reportErrorResponse(
                    $request,
                    'Anda tidak memiliki akses untuk melaporkan konten komunitas privat ini.',
                    403
                );
            }

            if ($target->isHidden() && ! $reporter->isAdmin() && ! ($target->community_id && $reporter->isAuthorizedOf($target->community_id))) {
                return $this->reportErrorResponse(
                    $request,
                    'Konten ini sudah disembunyikan oleh moderator.',
                    422
                );
            }
        }

        if ($target instanceof Comment) {
            if ($target->post?->community && ! $target->post->community->canBeViewedBy($reporter)) {
                return $this->reportErrorResponse(
                    $request,
                    'Anda tidak memiliki akses untuk melaporkan komentar komunitas privat ini.',
                    403
                );
            }

            if ($target->isHidden() && ! $reporter->isAdmin() && ! ($target->post?->community_id && $reporter->isAuthorizedOf($target->post->community_id))) {
                return $this->reportErrorResponse(
                    $request,
                    'Komentar ini sudah disembunyikan oleh moderator.',
                    422
                );
            }
        }

        $ownerId = match (true) {
            $target instanceof Community => $target->created_by,
            $target instanceof Post      => $target->user_id,
            $target instanceof Comment   => $target->user_id,
            $target instanceof User      => $target->id,
            default                      => null,
        };

        if ((int) $ownerId === (int) Auth::id()) {
            return $this->reportErrorResponse(
                $request,
                'Anda tidak dapat melaporkan konten atau akun Anda sendiri.',
                422
            );
        }

        $alreadyReported = Report::where('reporter_id', Auth::id())
            ->where('reportable_type', $validated['reportable_type'])
            ->where('reportable_id', $validated['reportable_id'])
            ->whereIn('status', ['new', 'reviewed'])
            ->exists();

        if ($alreadyReported) {
            return $this->reportErrorResponse(
                $request,
                'Anda sudah melaporkan target ini dan laporan sedang dalam proses tinjauan.',
                422
            );
        }

        $report = Report::create([
            'reporter_id'     => Auth::id(),
            'reportable_type' => $validated['reportable_type'],
            'reportable_id'   => $validated['reportable_id'],
            'reason'          => trim($validated['reason']),
            'status'          => 'new',
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Laporan Anda berhasil dikirim untuk ditinjau Admin.',
                'report'  => $report,
            ], 201);
        }

        return back()->with('status', 'Laporan berhasil dikirim untuk ditinjau Admin.');
    }

    private function reportErrorResponse(Request $request, string $message, int $status)
    {
        return $request->expectsJson()
            ? response()->json(['success' => false, 'message' => $message], $status)
            : back()->with('error', $message);
    }
}
