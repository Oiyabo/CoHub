<?php

namespace App\Http\Controllers;

use App\Models\Poll;
use App\Models\PollOption;
use App\Models\PollVote;
use App\Models\Post;
use App\Models\User;
use App\Support\SafeSchema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PollController extends Controller
{
    public static function cleanOptions(mixed $options): array
    {
        if (! is_array($options)) {
            return [];
        }

        return collect($options)
            ->map(fn ($value) => trim((string) $value))
            ->filter(fn (string $value) => $value !== '')
            ->values()
            ->all();
    }

    public static function validationRules(bool $pollEnabled, ?Post $existingPost = null): array
    {
        if (! $pollEnabled) {
            return [
                'poll_enabled' => ['nullable', 'boolean'],
                'remove_poll' => ['nullable', 'boolean'],
            ];
        }

        $hasExistingVotes = $existingPost?->poll?->votes()->exists() ?? false;

        if ($hasExistingVotes) {
            return [
                'poll_enabled' => ['nullable', 'boolean'],
                'remove_poll' => ['nullable', 'boolean'],
                'poll_question' => ['nullable', 'string', 'max:255'],
                'poll_options' => ['nullable', 'array'],
                'poll_allow_multiple' => ['nullable', 'boolean'],
                'poll_duration' => ['nullable', 'in:none,keep,24h,3d,7d'],
            ];
        }

        return [
            'poll_enabled' => ['nullable', 'boolean'],
            'remove_poll' => ['nullable', 'boolean'],
            'poll_question' => ['required', 'string', 'max:255'],
            'poll_options' => ['required', 'array', 'min:2', 'max:8'],
            'poll_options.*' => ['required', 'string', 'max:150', 'distinct:ignore_case'],
            'poll_allow_multiple' => ['nullable', 'boolean'],
            'poll_duration' => ['nullable', 'in:none,keep,24h,3d,7d'],
        ];
    }

    public static function syncPollForPost(Post $post, Request $request): void
    {
        if (! SafeSchema::hasTable('polls') || ! SafeSchema::hasTable('poll_options')) {
            return;
        }

        if ($request->boolean('remove_poll')) {
            $post->poll()?->delete();
            return;
        }

        if (! $request->boolean('poll_enabled')) {
            return;
        }

        $duration = $request->input('poll_duration', 'none');
        $endsAt = match ($duration) {
            '24h' => now()->addHours(24),
            '3d' => now()->addDays(3),
            '7d' => now()->addDays(7),
            default => null,
        };

        $existingPoll = $post->poll()->first();

        if ($existingPoll && SafeSchema::hasTable('poll_votes') && $existingPoll->votes()->exists()) {
            if ($duration !== 'keep') {
                $existingPoll->update(['ends_at' => $endsAt]);
            }
            return;
        }

        $options = self::cleanOptions($request->input('poll_options', []));
        $question = trim((string) $request->input('poll_question', ''));
        $allowMultiple = $request->boolean('poll_allow_multiple');

        if ($question === '' || count($options) < 2) {
            return;
        }

        DB::transaction(function () use ($post, $existingPoll, $question, $allowMultiple, $duration, $endsAt, $options) {
            if ($existingPoll) {
                $payload = [
                    'question' => $question,
                    'allow_multiple' => $allowMultiple,
                ];
                if ($duration !== 'keep') {
                    $payload['ends_at'] = $endsAt;
                }
                $existingPoll->update($payload);
                $existingPoll->options()->delete();
                $poll = $existingPoll;
            } else {
                $poll = $post->poll()->create([
                    'question' => $question,
                    'allow_multiple' => $allowMultiple,
                    'is_closed' => false,
                    'ends_at' => $duration === 'keep' ? null : $endsAt,
                ]);
            }

            foreach ($options as $index => $optionText) {
                PollOption::create([
                    'poll_id' => $poll->id,
                    'option_text' => $optionText,
                    'sort_order' => $index,
                ]);
            }
        });
    }

    public function show(Post $post): JsonResponse
    {
        if (! SafeSchema::hasTable('polls')) {
            return response()->json(['success' => false, 'message' => 'Fitur polling belum tersedia.'], 503);
        }

        $this->authorizePostView($post, Auth::user());

        $poll = $post->poll()->first();
        if (! $poll) {
            return response()->json(['success' => false, 'message' => 'Polling tidak ditemukan.'], 404);
        }

        return response()->json([
            'success' => true,
            'poll' => $poll->toSummaryArray(Auth::user(), includeVoterList: true),
        ]);
    }

    public function store(Request $request, Post $post): JsonResponse|RedirectResponse
    {
        if (! SafeSchema::hasTable('polls') || ! SafeSchema::hasTable('poll_options')) {
            $msg = 'Fitur polling belum aktif di database. Jalankan php artisan migrate terlebih dahulu.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $msg], 503)
                : back()->with('error', $msg);
        }

        Gate::authorize('update', $post);

        $existingPoll = $post->poll()->first();
        if ($existingPoll && SafeSchema::hasTable('poll_votes') && $existingPoll->votes()->exists()) {
            $msg = 'Polling yang sudah memiliki suara tidak dapat diubah opsinya.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $request->merge([
            'poll_enabled' => true,
            'poll_question' => trim((string) $request->input('poll_question', '')),
            'poll_options' => self::cleanOptions($request->input('poll_options', [])),
        ]);

        $request->validate(self::validationRules(true, $post));

        self::syncPollForPost($post, $request);

        $poll = $post->poll()->first();

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Polling berhasil disimpan.',
                'poll' => $poll?->toSummaryArray(Auth::user()),
            ], 201);
        }

        return back()->with('status', 'Polling berhasil disimpan.');
    }

    public function vote(Request $request, Poll $poll): JsonResponse
    {
        if (! SafeSchema::hasTable('polls') || ! SafeSchema::hasTable('poll_votes')) {
            return response()->json([
                'success' => false,
                'message' => 'Fitur polling belum aktif di database.',
            ], 503);
        }

        $poll->loadMissing('post.community', 'post.user');
        $post = $poll->post;

        if (! $post) {
            return response()->json(['success' => false, 'message' => 'Postingan tidak ditemukan.'], 404);
        }

        $user = Auth::user();
        $this->authorizePostView($post, $user);

        if (($post->status ?? 'published') !== 'published') {
            return response()->json([
                'success' => false,
                'message' => 'Polling hanya dapat diikuti pada postingan yang dipublikasikan.',
            ], 422);
        }

        if ($post->community && $post->community->isClosed()) {
            return response()->json([
                'success' => false,
                'message' => 'Komunitas ini sedang ditutup oleh Administrator.',
            ], 403);
        }

        if ($poll->isClosed()) {
            return response()->json([
                'success' => false,
                'message' => 'Polling ini sudah ditutup dan tidak menerima suara baru.',
            ], 422);
        }

        $validated = $request->validate([
            'option_id' => [
                'required',
                'integer',
                Rule::exists('poll_options', 'id')->where('poll_id', $poll->id),
            ],
        ]);

        $optionId = (int) $validated['option_id'];

        DB::transaction(function () use ($poll, $optionId, $user) {
            if ($poll->allow_multiple) {
                $existing = PollVote::where('poll_id', $poll->id)
                    ->where('poll_option_id', $optionId)
                    ->where('user_id', $user->id)
                    ->first();

                if ($existing) {
                    $existing->delete();
                } else {
                    PollVote::create([
                        'poll_id' => $poll->id,
                        'poll_option_id' => $optionId,
                        'user_id' => $user->id,
                    ]);
                }

                return;
            }

            $sameOptionVote = PollVote::where('poll_id', $poll->id)
                ->where('poll_option_id', $optionId)
                ->where('user_id', $user->id)
                ->exists();

            PollVote::where('poll_id', $poll->id)
                ->where('user_id', $user->id)
                ->delete();

            if (! $sameOptionVote) {
                PollVote::create([
                    'poll_id' => $poll->id,
                    'poll_option_id' => $optionId,
                    'user_id' => $user->id,
                ]);
            }
        });

        return response()->json([
            'success' => true,
            'poll' => $poll->fresh()->toSummaryArray($user),
        ]);
    }

    public function voters(Poll $poll): JsonResponse
    {
        if (! SafeSchema::hasTable('polls') || ! SafeSchema::hasTable('poll_votes')) {
            return response()->json([
                'success' => false,
                'message' => 'Fitur polling belum aktif di database.',
            ], 503);
        }

        $poll->loadMissing('post.community', 'post.user');
        if (! $poll->post) {
            return response()->json(['success' => false, 'message' => 'Polling tidak ditemukan.'], 404);
        }

        $this->authorizePostView($poll->post, Auth::user());

        return response()->json([
            'success' => true,
            'poll' => $poll->toSummaryArray(Auth::user(), includeVoterList: true),
        ]);
    }

    public function toggleClose(Poll $poll): JsonResponse
    {
        if (! SafeSchema::hasTable('polls')) {
            return response()->json(['success' => false, 'message' => 'Fitur polling belum aktif.'], 503);
        }

        $poll->loadMissing('post.community');
        $post = $poll->post;
        $user = Auth::user();

        if (! $post) {
            return response()->json(['success' => false, 'message' => 'Polling tidak ditemukan.'], 404);
        }

        $canManage = (int) $user->id === (int) $post->user_id
            || $user->isAdmin()
            || ($post->community_id !== null && $user->isAuthorizedOf($post->community_id));

        if (! $canManage) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki izin untuk mengelola polling ini.',
            ], 403);
        }

        $poll->update(['is_closed' => ! $poll->is_closed]);

        return response()->json([
            'success' => true,
            'message' => $poll->is_closed ? 'Polling berhasil ditutup.' : 'Polling dibuka kembali.',
            'poll' => $poll->fresh()->toSummaryArray($user),
        ]);
    }

    private function authorizePostView(Post $post, ?User $viewer): void
    {
        $post->loadMissing(['community', 'user']);

        if ($post->community && $post->community->is_private) {
            if (! $viewer || ! $post->community->canBeViewedBy($viewer)) {
                abort(403, 'Anda tidak memiliki akses ke komunitas privat ini.');
            }
        }

        $postStatus = $post->status ?? 'published';

        if ($postStatus === 'draft' && (! $viewer || ($viewer->id !== $post->user_id && ! $viewer->isAdmin()))) {
            abort(404);
        }

        if ($postStatus === 'hidden' && (! $viewer || (! $viewer->isAdmin() && ! ($post->community_id && $viewer->isAuthorizedOf($post->community_id))))) {
            abort(404);
        }

        if (SafeSchema::hasColumn('users', 'posts_hidden') && ($post->user?->posts_hidden ?? false) && ! ($viewer && $viewer->isAdmin())) {
            abort(404);
        }
    }
}
