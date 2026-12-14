<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePostRequest;
use App\Http\Requests\UpdatePostRequest;
use App\Models\Post;
use App\Services\ImageService;
use App\Services\ModerationService;
use App\Services\VideoService;
use App\Support\PostFeed;
use App\Support\SafeSchema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PostController extends Controller
{
    public function feed(Request $request)
    {
        $tab = PostFeed::normalizeTab($request->query('tab'));
        $posts = PostFeed::get($tab);

        return view('posts.partials.feed-list', compact('posts', 'tab'));
    }

    public function order(Request $request)
    {
        return response()->json([
            'ids' => PostFeed::ids($request->query('tab')),
        ]);
    }

    public function show(Post $post)
    {
        if ($post->community && $post->community->is_private) {
            Gate::authorize('view', $post->community);
        }

        $post->loadMissing('user');
        $viewer = auth()->user();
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

        $hasHiddenCol = SafeSchema::hasColumn('comments', 'is_hidden');
        $hasPostImages = SafeSchema::hasTable('post_images');
        $hasPolls = SafeSchema::hasTable('polls')
            && SafeSchema::hasTable('poll_options')
            && SafeSchema::hasTable('poll_votes');

        $relations = [
            'user.moderatedCommunities',
            'community',
            'votes',
            'comments.user.moderatedCommunities',
            'comments.votes',
        ];
        if ($hasPostImages) {
            $relations[] = 'images';
        }
        if ($hasPolls) {
            $relations[] = 'poll.options.votes.user';
            $relations[] = 'poll.votes';
        }

        $post->load($relations)->loadCount([
            'comments' => fn ($q) => $q->whereNull('deleted_at')->when($hasHiddenCol, fn ($c) => $c->where('is_hidden', false)),
            'votes as upvotes_count' => fn ($q) => $q->where('vote_type', 'upvote'),
            'votes as downvotes_count' => fn ($q) => $q->where('vote_type', 'downvote'),
        ]);

        $post->buildCommentTree();

        return view('posts.show', compact('post'));
    }

    public function saveDraft(Request $request)
    {
        if ($request->boolean('poll_enabled')) {
            $request->merge([
                'poll_question' => trim((string) $request->input('poll_question', '')),
                'poll_options' => PollController::cleanOptions($request->input('poll_options', [])),
            ]);
        }

        $data = $request->validate(array_merge([
            'title' => ['nullable', 'string', 'max:255'],
            'content' => ['nullable', 'string', 'max:500'],
            'community_id' => ['nullable', 'integer', 'exists:communities,id'],
            'images' => ['nullable', 'array', 'max:5'],
            'images.*' => ['image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
<<<<<<< HEAD
        ] + VideoService::validationRules(), VideoService::validationMessages());
=======
        ], PollController::validationRules($request->boolean('poll_enabled'))));
>>>>>>> ada00eb8ac16ada20106b670e838ede0d8b5172a

        if (!empty($data['community_id'])) {
            $isMember = $request->user()
                ->joinedCommunities()
                ->where('communities.id', $data['community_id'])
                ->exists();

            if (!$isMember) {
                return back()->withErrors([
                    'community_id' => 'Kamu harus bergabung ke komunitas tersebut.',
                ])->withInput();
            }
        }

        unset(
            $data['images'],
<<<<<<< HEAD
            $data['video_path'],
            $data['video_mime_type'],
            $data['video_size'],
            $data['video_upload_token']
        );

        $videoData = VideoService::resolveValidatedVideo($request);
        if ($videoData !== null) {
            $data = array_merge($data, $videoData);
        }
=======
            $data['poll_enabled'],
            $data['remove_poll'],
            $data['poll_question'],
            $data['poll_options'],
            $data['poll_allow_multiple'],
            $data['poll_duration']
        );
>>>>>>> ada00eb8ac16ada20106b670e838ede0d8b5172a

        $data['status'] = 'draft';

        $post = $request->user()->posts()->create($data);

        $this->storeImages($post, $request->file('images', []));
        PollController::syncPollForPost($post, $request);

        return redirect()
            ->route('posts.drafts')
            ->with('status', 'Draft berhasil disimpan.');
    }

    public function drafts()
    {
        $relations = ['community'];
        if (SafeSchema::hasTable('post_images')) {
            $relations[] = 'images';
        }
        if (SafeSchema::hasTable('polls') && SafeSchema::hasTable('poll_options')) {
            $relations[] = 'poll.options';
        }

        $posts = Post::where('user_id', auth()->id())
            ->where('status', 'draft')
            ->with($relations)
            ->latest('updated_at')
            ->get();

        return view('posts.drafts', compact('posts'));
    }

    public function store(StorePostRequest $request)
    {
        $data = $request->validated();

        unset(
            $data['images'],
<<<<<<< HEAD
            $data['video_path'],
            $data['video_mime_type'],
            $data['video_size'],
            $data['video_upload_token']
        );

        $videoData = VideoService::resolveValidatedVideo($request);
        if ($videoData !== null) {
            $data = array_merge($data, $videoData);
        }
=======
            $data['poll_enabled'],
            $data['remove_poll'],
            $data['poll_question'],
            $data['poll_options'],
            $data['poll_allow_multiple'],
            $data['poll_duration']
        );
>>>>>>> ada00eb8ac16ada20106b670e838ede0d8b5172a

        $post = $request->user()->posts()->create($data);

        $this->storeImages($post, $request->file('images', []));
        PollController::syncPollForPost($post, $request);

        return redirect()
            ->route('posts.show', $post)
            ->with('status', 'Postingan berhasil dibuat.');
    }

    public function edit(Post $post)
    {
        Gate::authorize('update', $post);

        $relations = ['community'];
        if (SafeSchema::hasTable('post_images')) {
            $relations[] = 'images';
        }
        if (SafeSchema::hasTable('polls') && SafeSchema::hasTable('poll_options') && SafeSchema::hasTable('poll_votes')) {
            $relations[] = 'poll.options';
            $relations[] = 'poll.votes';
        }

        $post->load($relations);

        return view('posts.edit', compact('post'));
    }

    public function update(UpdatePostRequest $request, Post $post)
    {
        $data = $request->validated();

        if ($request->input('action') === 'publish') {
            abort_unless(
                $post->status === 'draft'
                && $post->user_id === $request->user()->id,
                403
            );

            $data['status'] = 'published';
        }

        $newImages = $request->file('images', []);
        $removeImageIds = $request->input('remove_images', []);
        $removeLegacyImage = $request->boolean('remove_image')
            && filled($post->image_path);
        $hasVideoCol = SafeSchema::hasColumn('posts', 'video_path');
        $oldVideoPath = $hasVideoCol ? $post->video_path : null;
        $removeVideo = $request->boolean('remove_video')
            && $hasVideoCol
            && filled($oldVideoPath);

        unset(
            $data['images'],
            $data['remove_images'],
            $data['remove_image'],
<<<<<<< HEAD
            $data['remove_video'],
            $data['video_path'],
            $data['video_mime_type'],
            $data['video_size'],
            $data['video_upload_token'],
            $data['action']
=======
            $data['action'],
            $data['poll_enabled'],
            $data['remove_poll'],
            $data['poll_question'],
            $data['poll_options'],
            $data['poll_allow_multiple'],
            $data['poll_duration']
>>>>>>> ada00eb8ac16ada20106b670e838ede0d8b5172a
        );

        $hasPostImages = SafeSchema::hasTable('post_images');
        $imagesToRemove = collect();

        if ($hasPostImages && !empty($removeImageIds)) {
            $imagesToRemove = $post->images()
                ->whereIn('id', $removeImageIds)
                ->get();
        }

        $remainingImages = ($hasPostImages ? $post->images()->count() : 0)
            - $imagesToRemove->count();

        if ($post->image_path && !$removeLegacyImage) {
            $remainingImages++;
        }

        if ($remainingImages + count($newImages) > 5) {
            throw ValidationException::withMessages([
                'images' => 'Maksimal 5 gambar dalam satu postingan. Hapus gambar lama terlebih dahulu.',
            ]);
        }

        $newVideoData = VideoService::resolveValidatedVideo($request);

        foreach ($imagesToRemove as $image) {
            ImageService::delete($image->image_path);
            $image->delete();
        }

        if ($removeLegacyImage) {
            $legacyDisk = filled(config('filesystems.disks.s3.bucket'))
                ? 's3'
                : 'public';

            ImageService::delete($post->image_path, $legacyDisk);

            $data['image_path'] = null;
        }

        if ($newVideoData !== null) {
            $data = array_merge($data, $newVideoData);
        } elseif ($removeVideo) {
            $data['video_path'] = null;
            $data['video_mime_type'] = null;
            $data['video_size'] = null;
        }

        $post->update($data);

        if ($newVideoData !== null && filled($oldVideoPath) && $oldVideoPath !== $newVideoData['video_path']) {
            VideoService::delete($oldVideoPath);
        } elseif ($newVideoData === null && $removeVideo && filled($oldVideoPath)) {
            VideoService::delete($oldVideoPath);
        }

        $this->storeImages($post, $newImages);
        PollController::syncPollForPost($post, $request);

        if ($post->status === 'draft') {
            return redirect()
                ->route('posts.drafts')
                ->with('status', 'Draft berhasil diperbarui.');
        }

        return redirect()
            ->route('posts.show', $post)
            ->with('status', 'Postingan berhasil diperbarui.');
    }

    public function destroy(Post $post)
    {
        Gate::authorize('delete', $post);

        $post->loadMissing('community');
        $actor = request()->user();
        if ($actor && $actor->id !== $post->user_id) {
            ModerationService::recordExternalDeletion($post, $actor);
        }

        ModerationService::deletePostAssets($post);

        $post->delete();

        return redirect()
            ->route('dashboard')
            ->with('status', 'Postingan berhasil dihapus.');
    }

    private function storeImages(Post $post, array $images): void
    {
        if (empty($images) || ! SafeSchema::hasTable('post_images')) {
            return;
        }

        foreach ($images as $image) {
            $path = ImageService::compressAndStore(
                $image,
                'post-images',
                maxWidth: 1200
            );

            $post->images()->create([
                'image_path' => $path,
            ]);
        }
    }
}
