<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Report extends Model
{
    use HasFactory;

    protected $fillable = [
        'reporter_id',
        'reportable_type',
        'reportable_id',
        'reason',
        'status',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
        ];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopeForCommunity(Builder $query, Community $community): Builder
    {
        return $query->where(function (Builder $q) use ($community) {
            $q->where(function (Builder $sub) use ($community) {
                $sub->where('reports.reportable_type', 'post')
                    ->whereExists(function ($exists) use ($community) {
                        $exists->selectRaw('1')
                            ->from('posts')
                            ->whereColumn('posts.id', 'reports.reportable_id')
                            ->where('posts.community_id', $community->id);
                    });
            })->orWhere(function (Builder $sub) use ($community) {
                $sub->where('reports.reportable_type', 'comment')
                    ->whereExists(function ($exists) use ($community) {
                        $exists->selectRaw('1')
                            ->from('comments')
                            ->join('posts', 'posts.id', '=', 'comments.post_id')
                            ->whereColumn('comments.id', 'reports.reportable_id')
                            ->where('posts.community_id', $community->id);
                    });
            });
        });
    }

    public function resolveTarget(): ?Model
    {
        return match ($this->reportable_type) {
            'community' => Community::with('creator')->find($this->reportable_id),
            'post' => Post::with(['user', 'community'])->find($this->reportable_id),
            'comment' => Comment::with(['user', 'post.community'])->find($this->reportable_id),
            'user' => User::find($this->reportable_id),
            default => null,
        };
    }

    public function getTypeLabelAttribute(): string
    {
        return match ($this->reportable_type) {
            'community' => 'Komunitas',
            'post' => 'Postingan',
            'comment' => 'Komentar',
            'user' => 'Pengguna',
            default => 'Konten',
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'new' => 'Baru',
            'reviewed' => 'Ditinjau',
            'resolved' => 'Selesai',
            'dismissed' => 'Diabaikan',
            default => ucfirst($this->status),
        };
    }
}
