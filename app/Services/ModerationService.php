<?php

namespace App\Services;

use App\Models\Comment;
use App\Models\Community;
use App\Models\ModerationLog;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use App\Notifications\ModerationNotification;
use App\Support\SafeSchema;

class ModerationService
{
    public static function snapshotFor(Post|Comment $target): string
    {
        if ($target instanceof Post) {
            return str((string) $target->title)->limit(120)->toString();
        }

        $postTitle = $target->post?->title ?? 'Postingan';
        $snippet = $target->deleted_at !== null
            ? '[komentar dihapus]'
            : str((string) $target->content)->limit(60)->toString();

        return 'Komentar pada "' . str($postTitle)->limit(45) . '": "' . $snippet . '"';
    }

    public static function deletePostAssets(Post $post): void
    {
        $disk = filled(config('filesystems.disks.s3.bucket')) ? 's3' : 'public';

        try {
            if ($post->image_path) {
                ImageService::delete($post->image_path, $disk);
            }

            if (SafeSchema::hasTable('post_images')) {
                $post->loadMissing('images');
                foreach ($post->images as $image) {
                    ImageService::delete($image->image_path, $disk);
                }
            }
        } catch (\Throwable) {
        }
    }

    public static function recordLog(
        ?Community $community,
        User $actor,
        string $action,
        string $targetType,
        int $targetId,
        string $snapshot,
        ?int $authorId,
        ?int $reportId = null,
        ?string $note = null,
        int $reportsAffected = 1
    ): void {
        if (! $community || ! SafeSchema::hasTable('moderation_logs')) {
            return;
        }

        $cleanNote = $note !== null ? trim($note) : '';

        ModerationLog::create([
            'community_id'     => $community->id,
            'moderator_id'     => $actor->id,
            'report_id'        => $reportId,
            'target_type'      => $targetType,
            'target_id'        => $targetId,
            'target_snapshot'  => $snapshot,
            'target_author_id' => $authorId,
            'action'           => $action,
            'note'             => $cleanNote !== '' ? $cleanNote : null,
            'reports_affected' => max(0, $reportsAffected),
        ]);
    }

    public static function notifyAuthor(
        User $actor,
        string $actionType,
        Post|Comment $target,
        string $snapshot,
        ?Community $community,
        ?string $note = null,
        bool $isDeleted = false
    ): void {
        if (! $target->user_id || ! SafeSchema::hasTable('notifications')) {
            return;
        }

        $author = User::find($target->user_id);
        if (! $author) {
            return;
        }

        $contentTitle = $target instanceof Post
            ? str((string) $target->title)->limit(60)->toString()
            : str((string) ($target->content ?: $snapshot))->limit(60)->toString();

        $contentUrl = match (true) {
            $target instanceof Post && ! $isDeleted => route('posts.show', $target->id),
            $target instanceof Comment && ! $isDeleted && $target->post_id => route('posts.show', $target->post_id) . '#comment-' . $target->id,
            $target instanceof Comment && $isDeleted && $target->post_id => route('posts.show', $target->post_id),
            $community !== null => route('communities.show', $community->name),
            default => route('dashboard'),
        };

        ModerationNotification::sendToUser(
            actor: $actor,
            actionType: $actionType,
            recipient: $author,
            community: $community,
            extra: [
                'content_type'  => $target instanceof Comment ? 'comment' : 'post',
                'content_title' => $contentTitle,
                'content_url'   => $contentUrl,
                'note'          => $note !== null ? trim($note) : null,
            ]
        );
    }

    public static function notifyReporters(
        iterable $reporterIds,
        string $outcome,
        User $actor,
        ?Community $community,
        string $targetLabel,
        ?string $contentUrl = null,
        ?int $authorId = null
    ): void {
        if (! in_array($outcome, ['resolved', 'dismissed'], true) || ! SafeSchema::hasTable('notifications')) {
            return;
        }

        $notifAction = $outcome === 'dismissed' ? 'report_dismissed' : 'report_resolved';
        $uniqueIds = collect($reporterIds)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->reject(fn ($id) => $id === (int) $actor->id || ($authorId !== null && $id === $authorId))
            ->values();

        if ($uniqueIds->isEmpty()) {
            return;
        }

        $recipients = User::whereIn('id', $uniqueIds)->get();
        foreach ($recipients as $recipient) {
            ModerationNotification::sendToUser(
                actor: $actor,
                actionType: $notifAction,
                recipient: $recipient,
                community: $community,
                extra: [
                    'target_label' => $targetLabel,
                    'content_url'  => $contentUrl ?: ($community ? route('communities.show', $community->name) : route('dashboard')),
                ]
            );
        }
    }

    public static function resolveTargetState(Post|Comment $target): array
    {
        if ($target instanceof Post) {
            $hidden = ($target->status ?? 'published') === 'hidden';
            return [
                'state' => $hidden ? 'hidden' : 'published',
                'label' => $hidden ? 'Disembunyikan' : 'Publik',
            ];
        }

        if ($target->deleted_at !== null) {
            return ['state' => 'deleted', 'label' => 'Terhapus'];
        }

        if ($target->isHidden()) {
            return ['state' => 'hidden', 'label' => 'Disembunyikan'];
        }

        return ['state' => 'published', 'label' => 'Publik'];
    }

    /**
     * Execute approve/hide/delete/dismiss on a Post or Comment and synchronize
     * related reports, moderation logs, and author/reporter notifications.
     */
    public static function applyAction(
        Post|Comment $target,
        string $action,
        User $actor,
        ?Community $community = null,
        ?Report $triggerReport = null,
        ?string $note = null
    ): array {
        $targetType = $target instanceof Comment ? 'comment' : 'post';
        $targetId = $target->id;
        $targetAuthorId = $target->user_id;
        $snapshot = self::snapshotFor($target);

        if ($community === null) {
            $community = $target instanceof Post
                ? $target->community
                : $target->post?->community;
        }

        $wasHidden = $target instanceof Post
            ? ($target->status ?? 'published') === 'hidden'
            : $target->isHidden();

        $targetState = 'published';
        $targetStateLabel = 'Publik';
        $isDeleted = false;

        if ($action === 'approve') {
            if ($target instanceof Post) {
                $target->status = 'published';
                $target->save();
            } elseif ($target instanceof Comment && SafeSchema::hasColumn('comments', 'is_hidden') && $target->isHidden()) {
                $target->is_hidden = false;
                $target->save();
            }
            $reportOutcome = 'resolved';
        } elseif ($action === 'hide') {
            if ($target instanceof Post) {
                $target->status = 'hidden';
                $target->save();
            } elseif ($target instanceof Comment) {
                if (! SafeSchema::hasColumn('comments', 'is_hidden')) {
                    return [
                        'error_status' => 503,
                        'message' => 'Kolom status sembunyi komentar belum aktif di database. Jalankan php artisan migrate terlebih dahulu.',
                    ];
                }
                $target->is_hidden = true;
                $target->save();
            }
            $targetState = 'hidden';
            $targetStateLabel = 'Disembunyikan';
            $reportOutcome = 'resolved';
        } elseif ($action === 'delete') {
            $isDeleted = true;
            if ($target instanceof Post) {
                self::deletePostAssets($target);
                $target->delete();
            } elseif ($target instanceof Comment) {
                $target->content = '';
                $target->deleted_at = now();
                if (SafeSchema::hasColumn('comments', 'is_hidden')) {
                    $target->is_hidden = false;
                }
                $target->save();
            }
            $targetState = 'deleted';
            $targetStateLabel = 'Terhapus';
            $reportOutcome = 'resolved';
        } else {
            $current = self::resolveTargetState($target);
            $targetState = $current['state'];
            $targetStateLabel = $current['label'];
            $reportOutcome = 'dismissed';
        }

        $updatedCount = 0;
        $affectedReporterIds = [];

        if (SafeSchema::hasTable('reports')) {
            $reportPayload = [
                'status'      => $reportOutcome,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ];

            $groupQuery = Report::where('reportable_type', $targetType)
                ->where('reportable_id', $targetId);
            $activeQuery = (clone $groupQuery)->whereIn('status', ['new', 'reviewed']);
            $activeCount = $activeQuery->count();

            if ($activeCount > 0) {
                $affectedReporterIds = (clone $activeQuery)->pluck('reporter_id')->all();
                $updatedCount = $activeQuery->update($reportPayload);
            } elseif ($triggerReport !== null) {
                if (in_array($triggerReport->status, ['new', 'reviewed'], true)) {
                    $affectedReporterIds = [$triggerReport->reporter_id];
                }
                $updatedCount = (int) Report::where('id', $triggerReport->id)->update($reportPayload);
            }

            $triggerReport?->refresh();
        }

        self::recordLog(
            community: $community,
            actor: $actor,
            action: $action,
            targetType: $targetType,
            targetId: $targetId,
            snapshot: $snapshot,
            authorId: $targetAuthorId,
            reportId: $triggerReport?->id,
            note: $note,
            reportsAffected: $triggerReport !== null ? max(1, $updatedCount) : $updatedCount
        );

        $authorNotifAction = match (true) {
            $action === 'hide' => 'content_hidden',
            $action === 'delete' => 'content_deleted',
            $action === 'approve' && $wasHidden => 'content_approved',
            default => null,
        };

        if ($authorNotifAction !== null) {
            self::notifyAuthor(
                actor: $actor,
                actionType: $authorNotifAction,
                target: $target,
                snapshot: $snapshot,
                community: $community,
                note: $note,
                isDeleted: $isDeleted
            );
        }

        if (! empty($affectedReporterIds)) {
            $reporterTargetUrl = match (true) {
                $target instanceof Post && ! $isDeleted && $action !== 'hide' => route('posts.show', $targetId),
                $target instanceof Comment && ! $isDeleted && $action !== 'hide' && $target->post_id => route('posts.show', $target->post_id) . '#comment-' . $targetId,
                $community !== null => route('communities.show', $community->name),
                default => route('dashboard'),
            };

            self::notifyReporters(
                reporterIds: $affectedReporterIds,
                outcome: $reportOutcome,
                actor: $actor,
                community: $community,
                targetLabel: $snapshot,
                contentUrl: $reporterTargetUrl,
                authorId: $targetAuthorId
            );
        }

        return [
            'error_status'       => null,
            'action'             => $action,
            'report_status'      => $triggerReport?->status ?? $reportOutcome,
            'report_status_label'=> $triggerReport?->status_label ?? match ($reportOutcome) {
                'resolved'  => 'Selesai',
                'dismissed' => 'Diabaikan',
                default     => ucfirst($reportOutcome),
            },
            'target_state'       => $targetState,
            'target_state_label' => $targetStateLabel,
            'updated_count'      => $updatedCount,
        ];
    }

    /**
     * Cleanly synchronize moderation logs, active reports, and author notification
     * when a moderator or admin deletes someone else's post/comment directly.
     */
    public static function recordExternalDeletion(Post|Comment $target, User $actor): void
    {
        if ($target->user_id === $actor->id) {
            return;
        }

        $targetType = $target instanceof Comment ? 'comment' : 'post';
        $community = $target instanceof Post ? $target->community : $target->post?->community;
        $snapshot = self::snapshotFor($target);
        $updatedCount = 0;
        $affectedReporterIds = [];

        if (SafeSchema::hasTable('reports')) {
            $activeQuery = Report::where('reportable_type', $targetType)
                ->where('reportable_id', $target->id)
                ->whereIn('status', ['new', 'reviewed']);

            if ($activeQuery->count() > 0) {
                $affectedReporterIds = (clone $activeQuery)->pluck('reporter_id')->all();
                $updatedCount = $activeQuery->update([
                    'status'      => 'resolved',
                    'reviewed_by' => $actor->id,
                    'reviewed_at' => now(),
                ]);
            }
        }

        self::recordLog(
            community: $community,
            actor: $actor,
            action: 'delete',
            targetType: $targetType,
            targetId: $target->id,
            snapshot: $snapshot,
            authorId: $target->user_id,
            reportsAffected: $updatedCount
        );

        self::notifyAuthor(
            actor: $actor,
            actionType: 'content_deleted',
            target: $target,
            snapshot: $snapshot,
            community: $community,
            isDeleted: true
        );

        if (! empty($affectedReporterIds)) {
            $fallbackUrl = $community ? route('communities.show', $community->name) : route('dashboard');
            self::notifyReporters(
                reporterIds: $affectedReporterIds,
                outcome: 'resolved',
                actor: $actor,
                community: $community,
                targetLabel: $snapshot,
                contentUrl: $fallbackUrl,
                authorId: $target->user_id
            );
        }
    }
}
