<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\Post;
use App\Models\User;
use App\Services\CommunityService;
use App\Services\VideoService;
use App\Support\SafeSchema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PostVideoTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private refreshDatabaseUnsafe;
    }

    public function refreshDatabase()
    {
        if (config('database.default') !== 'sqlite') {
            $this->markTestSkipped('Tes dilewati: database aktif bukan SQLite.');
        }

        $this->refreshDatabaseUnsafe();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        SafeSchema::flush();
    }

    private function makeCommunity(?User $creator = null, string $name = 'video-community'): Community
    {
        $creator ??= User::factory()->create();

        $community = Community::create([
            'name' => $name,
            'description' => 'Komunitas uji video',
            'created_by' => $creator->id,
        ]);

        $community->members()->attach($creator->id, ['role' => 'admin']);

        return $community;
    }

    private function presignAndFakeUpload(User $user, string $filename = 'demo.mp4', string $contentType = 'video/mp4', int $size = 1024): array
    {
        $response = $this->actingAs($user)->postJson(route('posts.video.presign'), [
            'filename' => $filename,
            'content_type' => $contentType,
            'size' => $size,
        ]);

        $response->assertOk();

        $payload = $response->json();
        Storage::disk(VideoService::DISK)->put($payload['path'], str_repeat('x', $size));

        return $payload;
    }

    public function test_guest_cannot_request_video_presign_or_discard(): void
    {
        $this->postJson(route('posts.video.presign'), [
            'filename' => 'clip.mp4',
            'content_type' => 'video/mp4',
            'size' => 1024,
        ])->assertUnauthorized();

        $this->postJson(route('posts.video.discard'), [
            'video_path' => 'post-videos/1/abc.mp4',
            'video_upload_token' => 'invalid',
        ])->assertUnauthorized();
    }

    public function test_presign_returns_503_when_backblaze_b2_is_not_configured(): void
    {
        config([
            'filesystems.disks.b2.driver' => 's3',
            'filesystems.disks.b2.key' => null,
            'filesystems.disks.b2.secret' => null,
            'filesystems.disks.b2.bucket' => null,
            'filesystems.disks.b2.endpoint' => null,
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('posts.video.presign'), [
            'filename' => 'clip.mp4',
            'content_type' => 'video/mp4',
            'size' => 1024,
        ])->assertStatus(503);
    }

    public function test_presign_validates_format_and_max_size_and_excludes_host_header(): void
    {
        Storage::fake(VideoService::DISK);
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('posts.video.presign'), [
            'filename' => 'malware.exe',
            'content_type' => 'application/x-msdownload',
            'size' => 1024,
        ])->assertStatus(422)->assertJsonValidationErrors('filename');

        $this->actingAs($user)->postJson(route('posts.video.presign'), [
            'filename' => 'huge.mp4',
            'content_type' => 'video/mp4',
            'size' => VideoService::MAX_BYTES + 1,
        ])->assertStatus(422)->assertJsonValidationErrors('size');

        $valid = $this->actingAs($user)->postJson(route('posts.video.presign'), [
            'filename' => 'clip.MOV',
            'content_type' => '',
            'size' => 2048,
        ])->assertOk()->json();

        $this->assertStringStartsWith('post-videos/'.$user->id.'/', $valid['path']);
        $this->assertStringEndsWith('.mov', $valid['path']);
        $this->assertSame('video/quicktime', $valid['mime_type']);
        $this->assertArrayHasKey('Content-Type', $valid['headers']);
        $this->assertArrayNotHasKey('Host', $valid['headers']);
        $this->assertArrayNotHasKey('host', $valid['headers']);
        $this->assertNotEmpty($valid['upload_token']);
    }

    public function test_user_can_create_post_with_video_and_images_and_render_signed_player(): void
    {
        Storage::fake(VideoService::DISK);
        Storage::fake('public');
        config(['filesystems.disks.s3.bucket' => null]);

        $user = User::factory()->create();
        $community = $this->makeCommunity($user);
        $uploaded = $this->presignAndFakeUpload($user, 'tutorial.mp4', 'video/mp4', 4096);

        $image = UploadedFile::fake()->image('thumb.png', 400, 300);

        $response = $this->actingAs($user)->post(route('posts.store'), [
            'community_id' => $community->id,
            'title' => 'Tutorial Laravel & B2',
            'content' => 'Postingan dengan gambar dan video.',
            'images' => [$image],
            'video_path' => $uploaded['path'],
            'video_mime_type' => $uploaded['mime_type'],
            'video_size' => $uploaded['size'],
            'video_upload_token' => $uploaded['upload_token'],
        ]);

        $post = Post::firstOrFail();
        $response->assertRedirect(route('posts.show', $post));

        $this->assertSame($uploaded['path'], $post->video_path);
        $this->assertSame('video/mp4', $post->video_mime_type);
        $this->assertSame(4096, $post->video_size);
        $this->assertCount(1, $post->images);

        $this->get(route('posts.show', $post))
            ->assertOk()
            ->assertSee('<video', false)
            ->assertSee($uploaded['path'], false);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('<video', false);

        $this->actingAs($user)->get(route('communities.show', $community->name))
            ->assertOk()
            ->assertSee('<video', false);
    }

    public function test_post_rejects_stolen_token_missing_file_and_oversized_b2_object(): void
    {
        Storage::fake(VideoService::DISK);

        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $uploaded = $this->presignAndFakeUpload($owner, 'secret.mp4', 'video/mp4', 2048);

        $this->actingAs($attacker)->post(route('posts.store'), [
            'title' => 'Curi video',
            'content' => 'Coba pakai token orang lain',
            'video_path' => $uploaded['path'],
            'video_mime_type' => $uploaded['mime_type'],
            'video_size' => $uploaded['size'],
            'video_upload_token' => $uploaded['upload_token'],
        ])->assertSessionHasErrors('video_path');

        $this->assertDatabaseCount('posts', 0);

        $missingPresign = $this->actingAs($owner)->postJson(route('posts.video.presign'), [
            'filename' => 'missing.mp4',
            'content_type' => 'video/mp4',
            'size' => 1024,
        ])->assertOk()->json();

        $this->actingAs($owner)->post(route('posts.store'), [
            'title' => 'Belum upload',
            'content' => 'File belum ada di B2',
            'video_path' => $missingPresign['path'],
            'video_mime_type' => $missingPresign['mime_type'],
            'video_size' => $missingPresign['size'],
            'video_upload_token' => $missingPresign['upload_token'],
        ])->assertSessionHasErrors('video_path');

        $spoofed = $this->actingAs($owner)->postJson(route('posts.video.presign'), [
            'filename' => 'spoofed.mp4',
            'content_type' => 'video/mp4',
            'size' => 1024,
        ])->assertOk()->json();

        Storage::disk(VideoService::DISK)->put($spoofed['path'], str_repeat('a', VideoService::MAX_BYTES + 10));

        $this->actingAs($owner)->post(route('posts.store'), [
            'title' => 'Spoof size',
            'content' => 'Isi melebihi 50 MB',
            'video_path' => $spoofed['path'],
            'video_mime_type' => $spoofed['mime_type'],
            'video_size' => 1024,
            'video_upload_token' => $spoofed['upload_token'],
        ])->assertSessionHasErrors('video_path');

        Storage::disk(VideoService::DISK)->assertMissing($spoofed['path']);
    }

    public function test_draft_with_video_and_update_replace_or_remove_video(): void
    {
        Storage::fake(VideoService::DISK);

        $user = User::factory()->create();
        $firstVideo = $this->presignAndFakeUpload($user, 'draft.webm', 'video/webm', 3000);

        $this->actingAs($user)->post(route('posts.drafts.store'), [
            'title' => 'Draft video',
            'content' => 'Isi draft',
            'video_path' => $firstVideo['path'],
            'video_mime_type' => $firstVideo['mime_type'],
            'video_size' => $firstVideo['size'],
            'video_upload_token' => $firstVideo['upload_token'],
        ])->assertRedirect(route('posts.drafts'));

        $post = Post::firstOrFail();
        $this->assertSame('draft', $post->status);
        $this->assertSame($firstVideo['path'], $post->video_path);

        $this->actingAs($user)->get(route('posts.drafts'))
            ->assertOk()
            ->assertSee('Video');

        // Edit teks saja tidak menghapus video
        $this->actingAs($user)->patch(route('posts.update', $post), [
            'title' => 'Draft video diperbarui',
            'content' => 'Isi draft diperbarui',
        ])->assertRedirect(route('posts.drafts'));

        $this->assertSame($firstVideo['path'], $post->fresh()->video_path);
        Storage::disk(VideoService::DISK)->assertExists($firstVideo['path']);

        // Ganti video dan publish
        $secondVideo = $this->presignAndFakeUpload($user, 'final.mp4', 'video/mp4', 5000);

        $this->actingAs($user)->patch(route('posts.update', $post), [
            'title' => 'Post video terbit',
            'content' => 'Sudah terbit',
            'action' => 'publish',
            'video_path' => $secondVideo['path'],
            'video_mime_type' => $secondVideo['mime_type'],
            'video_size' => $secondVideo['size'],
            'video_upload_token' => $secondVideo['upload_token'],
        ])->assertRedirect(route('posts.show', $post));

        $post->refresh();
        $this->assertSame('published', $post->status);
        $this->assertSame($secondVideo['path'], $post->video_path);
        Storage::disk(VideoService::DISK)->assertMissing($firstVideo['path']);
        Storage::disk(VideoService::DISK)->assertExists($secondVideo['path']);

        // Hapus video dari post
        $this->actingAs($user)->patch(route('posts.update', $post), [
            'title' => 'Post tanpa video',
            'content' => 'Video dihapus',
            'remove_video' => '1',
        ])->assertRedirect(route('posts.show', $post));

        $post->refresh();
        $this->assertNull($post->video_path);
        $this->assertNull($post->video_mime_type);
        $this->assertNull($post->video_size);
        Storage::disk(VideoService::DISK)->assertMissing($secondVideo['path']);
    }

    public function test_discard_deletes_unattached_video_but_protects_attached_video(): void
    {
        Storage::fake(VideoService::DISK);

        $user = User::factory()->create();
        $unattached = $this->presignAndFakeUpload($user, 'temp.mp4', 'video/mp4', 1500);

        $this->actingAs($user)->postJson(route('posts.video.discard'), [
            'video_path' => $unattached['path'],
            'video_upload_token' => $unattached['upload_token'],
        ])->assertOk()->assertJson(['deleted' => true]);

        Storage::disk(VideoService::DISK)->assertMissing($unattached['path']);

        $attached = $this->presignAndFakeUpload($user, 'saved.mp4', 'video/mp4', 1500);
        $this->actingAs($user)->post(route('posts.store'), [
            'title' => 'Post terlampir',
            'content' => 'Sudah terpasang',
            'video_path' => $attached['path'],
            'video_mime_type' => $attached['mime_type'],
            'video_size' => $attached['size'],
            'video_upload_token' => $attached['upload_token'],
        ])->assertSessionHasNoErrors();

        $this->actingAs($user)->postJson(route('posts.video.discard'), [
            'video_path' => $attached['path'],
            'video_upload_token' => $attached['upload_token'],
        ])->assertOk()->assertJson(['deleted' => false]);

        Storage::disk(VideoService::DISK)->assertExists($attached['path']);
    }

    public function test_deleting_post_community_or_user_cleans_up_b2_video(): void
    {
        Storage::fake(VideoService::DISK);

        $user = User::factory()->create();
        $community = $this->makeCommunity($user, 'hapus-komunitas');

        // 1. Delete single post
        $v1 = $this->presignAndFakeUpload($user, 'v1.mp4', 'video/mp4', 1024);
        $this->actingAs($user)->post(route('posts.store'), [
            'title' => 'Hapus post',
            'content' => 'Isi',
            'video_path' => $v1['path'],
            'video_mime_type' => $v1['mime_type'],
            'video_size' => $v1['size'],
            'video_upload_token' => $v1['upload_token'],
        ]);
        $p1 = Post::latest('id')->firstOrFail();
        $this->actingAs($user)->delete(route('posts.destroy', $p1));
        Storage::disk(VideoService::DISK)->assertMissing($v1['path']);

        // 2. Delete community
        $v2 = $this->presignAndFakeUpload($user, 'v2.mp4', 'video/mp4', 1024);
        $this->actingAs($user)->post(route('posts.store'), [
            'community_id' => $community->id,
            'title' => 'Hapus komunitas',
            'content' => 'Isi',
            'video_path' => $v2['path'],
            'video_mime_type' => $v2['mime_type'],
            'video_size' => $v2['size'],
            'video_upload_token' => $v2['upload_token'],
        ]);
        CommunityService::deleteCommunity($community);
        Storage::disk(VideoService::DISK)->assertMissing($v2['path']);

        // 3. Delete user account
        $v3 = $this->presignAndFakeUpload($user, 'v3.mp4', 'video/mp4', 1024);
        $this->actingAs($user)->post(route('posts.store'), [
            'title' => 'Hapus akun',
            'content' => 'Isi',
            'video_path' => $v3['path'],
            'video_mime_type' => $v3['mime_type'],
            'video_size' => $v3['size'],
            'video_upload_token' => $v3['upload_token'],
        ]);
        $this->actingAs($user)->delete(route('profile.destroy'), [
            'password' => 'password',
        ])->assertRedirect('/');
        Storage::disk(VideoService::DISK)->assertMissing($v3['path']);
    }

    public function test_pages_do_not_crash_when_video_columns_are_not_migrated(): void
    {
        $user = User::factory()->create(['username' => 'videomigrate']);
        $post = Post::create([
            'user_id' => $user->id,
            'title' => 'Post tanpa migrasi video',
            'content' => 'Tetap aman',
            'status' => 'published',
        ]);

        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn(['video_path', 'video_mime_type', 'video_size']);
        });
        SafeSchema::flush();

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->actingAs($user)->get(route('posts.show', $post))->assertOk();
        $this->actingAs($user)->get(route('posts.edit', $post))->assertOk();
        $this->actingAs($user)->get(route('posts.drafts'))->assertOk();
        $this->actingAs($user)->get(route('search.index', ['q' => 'migrasi']))->assertOk();
    }
}
