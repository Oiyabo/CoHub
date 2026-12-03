<?php

namespace App\Models;

use App\Support\SafeSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class Community extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'category',
        'is_private',
        'banner_path',
        'avatar_path',
        'created_by',
        'rules',
        'about',
        'is_closed',
    ];

    protected function casts(): array
    {
        return [
            'rules' => 'array',
            'about' => 'array',
            'is_private' => 'boolean',
            'is_closed' => 'boolean',
        ];
    }

    public function isClosed(): bool
    {
        return (bool) ($this->is_closed ?? false);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function moderators(): BelongsToMany
    {
        return $this->members()->wherePivotIn('role', ['admin', 'moderator']);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'community_members')
            ->using(CommunityMember::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    public function invites(): HasMany
    {
        return $this->hasMany(CommunityInvite::class);
    }

    public function activeInvite(): HasOne
    {
        return $this->hasOne(CommunityInvite::class)
            ->active()
            ->latestOfMany();
    }

    public function isModerator(?User $user): bool
    {
        if (!$user)
            return false;

        if ($this->created_by && $user->id === $this->created_by) {
            return true;
        }

        return $this->members()
            ->where('users.id', $user->id)
            ->wherePivotIn('role', ['admin', 'moderator'])
            ->exists();
    }

    public function isMember(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        return $this->members()->where('users.id', $user->id)->exists();
    }

    public function canBeViewedBy(?User $user): bool
    {
        if (!$this->is_private) {
            return true;
        }

        if (!$user) {
            return false;
        }

        return $user->isAdmin()
            || $user->id === $this->created_by
            || $this->isMember($user);
    }

    public function scopeVisibleTo(Builder $query, ?User $user = null): Builder
    {
        if ($user && $user->isAdmin()) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user) {
            $q->where('is_private', false);

            if ($user) {
                $q->orWhere('created_by', $user->id)
                    ->orWhereHas('members', fn (Builder $members) => $members->where('users.id', $user->id));
            }
        });
    }

    public function scopePublicActive(Builder $query): Builder
    {
        $query->where('communities.is_private', false);

        if (SafeSchema::hasColumn('communities', 'is_closed')) {
            $query->where('communities.is_closed', false);
        }

        return $query;
    }

    public function scopeTrending(Builder $query, int $limit = 3): Builder
    {
        return $query
            ->publicActive()
            ->withCount([
                'posts as posts_count' => fn (Builder $q) => $q->where('posts.status', 'published'),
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
            ->limit($limit);
    }

    public function getBannerUrlAttribute(): ?string
    {
        return \App\Services\ImageService::url($this->banner_path, nullIfMissingOnPublic: true);
    }

    public function getAvatarUrlAttribute(): ?string
    {
        return \App\Services\ImageService::url($this->avatar_path, nullIfMissingOnPublic: true);
    }

    public function addRule(array $data): array
    {
        $rules = $this->rules ?? [];
        $title = trim($data['title']);
        $newRule = [
            'id' => (string) (time() . rand(100, 999)),
            'title' => $title,
            'text' => $title,
            'description' => ! empty($data['description']) ? trim($data['description']) : null,
        ];
        $rules[] = $newRule;
        $this->update(['rules' => $rules]);

        return $newRule;
    }

    public function updateRule(string $ruleId, array $data): bool
    {
        $rules = $this->rules ?? [];
        $updated = false;
        $title = trim($data['title']);
        $description = ! empty($data['description']) ? trim($data['description']) : null;

        foreach ($rules as &$rule) {
            if (isset($rule['id']) && (string) $rule['id'] === (string) $ruleId) {
                $rule['title'] = $title;
                $rule['text'] = $title;
                $rule['description'] = $description;
                $updated = true;
                break;
            }
        }
        unset($rule);

        if (! $updated && isset($rules[$ruleId])) {
            $rules[$ruleId]['title'] = $title;
            $rules[$ruleId]['text'] = $title;
            $rules[$ruleId]['description'] = $description;
            $updated = true;
        }

        if ($updated) {
            $this->rules = array_values($rules);
            return $this->save();
        }

        return false;
    }

    public function deleteRule(string $ruleId): bool
    {
        $rules = $this->rules ?? [];
        $newRules = [];

        foreach ($rules as $idx => $rule) {
            $matched = false;
            if (isset($rule['id']) && (string) $rule['id'] === (string) $ruleId) {
                $matched = true;
            } elseif ((string) $idx === (string) $ruleId) {
                $matched = true;
            }
            if (! $matched) {
                $newRules[] = $rule;
            }
        }

        $this->rules = array_values($newRules);
        return $this->save();
    }

    public static function defaultRulePresets(): array
    {
        return [
            [
                'title' => 'Tetap sesuai topik',
                'description' => 'Diskusi harus berkaitan dengan topik dan ekosistem terkait.',
            ],
            [
                'title' => 'Hormati sesama anggota',
                'description' => 'Gunakan bahasa yang santun, dilarang menyerang pribadi atau melecehkan.',
            ],
            [
                'title' => 'Dilarang spam & iklan',
                'description' => 'Dilarang mempromosikan produk/jasa komersial tanpa izin moderator.',
            ],
        ];
    }

    public function resetDefaultRules(): array
    {
        $now = time();
        $defaultRules = collect(self::defaultRulePresets())
            ->values()
            ->map(fn (array $preset, int $idx) => [
                'id' => (string) ($now . ($idx + 1)),
                'title' => $preset['title'],
                'text' => $preset['title'],
                'description' => $preset['description'],
            ])
            ->all();

        $this->rules = $defaultRules;
        $this->save();

        return $defaultRules;
    }
}
