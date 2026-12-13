<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Poll extends Model
{
    use HasFactory;

    protected $fillable = [
        'post_id',
        'question',
        'allow_multiple',
        'is_closed',
        'ends_at',
    ];

    protected function casts(): array
    {
        return [
            'allow_multiple' => 'boolean',
            'is_closed' => 'boolean',
            'ends_at' => 'datetime',
        ];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(PollOption::class)->orderBy('sort_order')->orderBy('id');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(PollVote::class);
    }

    public function isExpired(): bool
    {
        return $this->ends_at !== null && $this->ends_at->isPast();
    }

    public function isClosed(): bool
    {
        return (bool) ($this->is_closed ?? false) || $this->isExpired();
    }

    public function toSummaryArray(?User $viewer = null, bool $includeVoterList = false): array
    {
        $this->loadMissing([
            'post.community',
            'options.votes.user',
            'votes',
        ]);

        $totalVotes = $this->votes->count();
        $uniqueVoters = $this->votes->pluck('user_id')->unique()->count();
        $userVotedOptionIds = $viewer
            ? $this->votes->where('user_id', $viewer->id)->pluck('poll_option_id')->map(fn ($id) => (int) $id)->values()->all()
            : [];

        $canManage = $viewer !== null && $this->post !== null && (
            (int) $viewer->id === (int) $this->post->user_id
            || $viewer->isAdmin()
            || ($this->post->community_id !== null && $viewer->isAuthorizedOf($this->post->community_id))
        );

        $denominator = $this->allow_multiple ? max(0, $uniqueVoters) : max(0, $totalVotes);

        $options = $this->options->values()->map(function (PollOption $option, int $index) use ($denominator, $userVotedOptionIds, $includeVoterList) {
            $votesCount = $option->votes->count();
            $percentage = $denominator > 0 ? (int) round(($votesCount / $denominator) * 100) : 0;

            $payload = [
                'id' => (int) $option->id,
                'option_number' => $index + 1,
                'option_text' => $option->option_text,
                'votes_count' => $votesCount,
                'percentage' => min(100, $percentage),
                'selected' => in_array((int) $option->id, $userVotedOptionIds, true),
            ];

            if ($includeVoterList) {
                $payload['voters'] = $option->votes->map(fn (PollVote $vote) => [
                    'id' => (int) ($vote->user?->id ?? 0),
                    'name' => $vote->user?->name ?? 'Pengguna',
                    'username' => $vote->user?->username,
                    'avatar_url' => $vote->user?->avatar_url,
                ])->values()->all();
            }

            return $payload;
        })->values()->all();

        return [
            'id' => (int) $this->id,
            'post_id' => (int) $this->post_id,
            'question' => $this->question,
            'allow_multiple' => (bool) $this->allow_multiple,
            'is_closed' => $this->isClosed(),
            'manually_closed' => (bool) $this->is_closed,
            'is_expired' => $this->isExpired(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'ends_at_human' => $this->ends_at ? $this->ends_at->locale('id')->diffForHumans() : null,
            'total_votes' => $totalVotes,
            'unique_voters' => $uniqueVoters,
            'user_voted_option_ids' => $userVotedOptionIds,
            'can_manage' => $canManage,
            'options' => $options,
        ];
    }
}
