<?php

namespace App\Services;

use App\Models\Comment;
use App\Models\Community;
use App\Models\Report;
use App\Models\User;
use App\Notifications\ModerationNotification;
use App\Support\SafeSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CommunityService
{
    public static function sanitizeRules(mixed $rawRules): array
    {
        if (is_string($rawRules)) {
            $rawRules = json_decode($rawRules, true) ?? [];
        }

        if (! is_array($rawRules)) {
            return [];
        }

        $now = time();
        $cleanedRules = [];

        foreach ($rawRules as $idx => $rule) {
            $text = is_array($rule)
                ? trim((string) ($rule['text'] ?? $rule['title'] ?? ''))
                : trim((string) $rule);

            if ($text === '') {
                continue;
            }

            $description = is_array($rule) && ! empty($rule['description'])
                ? trim((string) $rule['description'])
                : null;

            $cleanedRules[] = [
                'id' => is_array($rule) && ! empty($rule['id'])
                    ? (string) $rule['id']
                    : (string) ($now . $idx),
                'title' => $text,
                'text' => $text,
                'description' => $description,
            ];
        }

        return $cleanedRules;
    }

    /**
     * Synchronize community moderators while ensuring owner protection and membership requirement.
     *
     * @throws ValidationException
     */
    public static function syncModerators(Community $community, array $submittedModIds, User $actor): void
    {
        $ownerId = (int) $community->created_by;

        $candidateIds = collect($submittedModIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0 && $id !== $ownerId)
            ->unique()
            ->values();

        if ($ownerId > 0) {
            $ownerIsMember = $community->members()->where('users.id', $ownerId)->exists();
            if ($ownerIsMember) {
                $community->members()->updateExistingPivot($ownerId, ['role' => 'admin']);
            } elseif (User::whereKey($ownerId)->exists()) {
                $community->members()->attach($ownerId, ['role' => 'admin']);
            }
        }

        $currentMods = $community->members()
            ->wherePivotIn('role', ['admin', 'moderator'])
            ->get();

        $eligibleMembers = collect();
        if ($candidateIds->isNotEmpty()) {
            $eligibleMembers = $community->members()
                ->whereIn('users.id', $candidateIds)
                ->when(
                    SafeSchema::hasColumn('users', 'is_blocked'),
                    fn ($q) => $q->where('users.is_blocked', false)
                )
                ->get()
                ->keyBy('id');

            if ($eligibleMembers->count() !== $candidateIds->count()) {
                throw ValidationException::withMessages([
                    'moderators' => 'Semua calon moderator harus sudah bergabung sebagai anggota komunitas dan tidak sedang diblokir.',
                ]);
            }
        }

        foreach ($currentMods as $mod) {
            if ((int) $mod->id !== $ownerId && ! $candidateIds->contains((int) $mod->id)) {
                $community->members()->updateExistingPivot($mod->id, ['role' => 'member']);

                ModerationNotification::send(
                    actor: $actor,
                    actionType: 'remove_moderator',
                    targetUser: $mod,
                    community: $community
                );
            }
        }

        foreach ($eligibleMembers as $user) {
            $wasMod = $currentMods->contains('id', $user->id);
            $community->members()->updateExistingPivot($user->id, ['role' => 'moderator']);

            if (! $wasMod) {
                ModerationNotification::send(
                    actor: $actor,
                    actionType: 'add_moderator',
                    targetUser: $user,
                    community: $community
                );
            }
        }
    }

    /**
     * Delete a community along with its image assets, child post assets, and related reports.
     */
    public static function deleteCommunity(Community $community): void
    {
        DB::transaction(function () use ($community) {
            $communityId = $community->id;

            ImageService::delete($community->banner_path);
            ImageService::delete($community->avatar_path);

            $postQuery = $community->posts();
            if (SafeSchema::hasTable('post_images')) {
                $postQuery->with('images');
            }

            $postIds = [];
            foreach ($postQuery->cursor() as $post) {
                $postIds[] = $post->id;
                ModerationService::deletePostAssets($post);
            }

            if (SafeSchema::hasTable('reports')) {
                Report::where('reportable_type', 'community')
                    ->where('reportable_id', $communityId)
                    ->delete();

                if (! empty($postIds)) {
                    Report::where('reportable_type', 'post')
                        ->whereIn('reportable_id', $postIds)
                        ->delete();

                    $commentIds = Comment::whereIn('post_id', $postIds)->pluck('id')->all();
                    if (! empty($commentIds)) {
                        Report::where('reportable_type', 'comment')
                            ->whereIn('reportable_id', $commentIds)
                            ->delete();
                    }
                }
            }

            $community->delete();
        });
    }
}
