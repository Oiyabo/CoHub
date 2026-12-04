<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Community;
use App\Models\ModerationLog;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use App\Support\SafeSchema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ModerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function createCommunityWithModerator(User $creator, ?User $moderator = null, string $name = 'komunitas-uji'): Community
    {
        $community = Community::create([
            'name' => $name,
            'description' => 'Deskripsi komunitas uji',
            'created_by' => $creator->id,
        ]);

        $community->members()->attach($creator->id, ['role' => 'admin']);

        if ($moderator) {
            $community->members()->attach($moderator->id, ['role' => 'moderator']);
        }

        return $community;
    }

    public function test_moderation_queue_access_is_isolated_to_community_moderators_creators_and_admins(): void
    {
        $creatorA = User::factory()->create();
        $moderatorA = User::factory()->create();
        $moderatorB = User::factory()->create();
        $memberA = User::factory()->create();
        $outsider = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);

        $communityA = $this->createCommunityWithModerator($creatorA, $moderatorA, 'komunitas-alpha');
        $communityA->members()->attach($memberA->id, ['role' => 'member']);

        $this->createCommunityWithModerator(User::factory()->create(), $moderatorB, 'komunitas-beta');

        $this->get(route('communities.moderation.index', $communityA->name))
            ->assertRedirect();

        $this->actingAs($outsider)
            ->get(route('communities.moderation.index', $communityA->name))
            ->assertForbidden();

        $this->actingAs($memberA)
            ->get(route('communities.moderation.index', $communityA->name))
            ->assertForbidden();

        $this->actingAs($moderatorB)
            ->get(route('communities.moderation.index', $communityA->name))
            ->assertForbidden();

        $this->actingAs($moderatorA)
            ->get(route('communities.moderation.index', $communityA->name))
            ->assertOk()
            ->assertSee('Ruang Moderasi');

        $this->actingAs($creatorA)
            ->get(route('communities.moderation.index', $communityA->name))
            ->assertOk();

        $this->actingAs($admin)
            ->get(route('communities.moderation.index', $communityA->name))
            ->assertOk();
    }

    public function test_community_moderation_queue_shows_only_reported_posts_and_comments_of_that_community(): void
    {
        $creatorA = User::factory()->create();
        $moderatorA = User::factory()->create();
        $author = User::factory()->create(['name' => 'Penulis Konten', 'username' => 'penulis_a']);
        $reporterOne = User::factory()->create(['name' => 'Pelapor Satu', 'username' => 'pelapor_1']);
        $reporterTwo = User::factory()->create(['name' => 'Pelapor Dua', 'username' => 'pelapor_2']);

        $communityA = $this->createCommunityWithModerator($creatorA, $moderatorA, 'komunitas-mod-a');
        $communityB = $this->createCommunityWithModerator(User::factory()->create(), null, 'komunitas-mod-b');

        $postA = Post::create([
            'user_id' => $author->id,
            'community_id' => $communityA->id,
            'title' => 'Postingan Terlapor Komunitas A',
            'content' => 'Konten melanggar aturan A.',
            'status' => 'published',
        ]);

        $commentA = Comment::create([
            'user_id' => $author->id,
            'post_id' => $postA->id,
            'content' => 'Komentar kasar di komunitas A',
        ]);

        $postB = Post::create([
            'user_id' => $author->id,
            'community_id' => $communityB->id,
            'title' => 'Postingan Terlapor Komunitas B',
            'content' => 'Konten melanggar aturan B.',
            'status' => 'published',
        ]);

        Report::create([
            'reporter_id' => $reporterOne->id,
            'reportable_type' => 'post',
            'reportable_id' => $postA->id,
            'reason' => 'Spam berulang',
            'status' => 'new',
        ]);

        Report::create([
            'reporter_id' => $reporterTwo->id,
            'reportable_type' => 'post',
            'reportable_id' => $postA->id,
            'reason' => 'Promosi terlarang',
            'status' => 'new',
        ]);

        Report::create([
            'reporter_id' => $reporterOne->id,
            'reportable_type' => 'comment',
            'reportable_id' => $commentA->id,
            'reason' => 'Komentar tidak sopan',
            'status' => 'resolved',
        ]);

        Report::create([
            'reporter_id' => $reporterOne->id,
            'reportable_type' => 'post',
            'reportable_id' => $postB->id,
            'reason' => 'Spam komunitas B',
            'status' => 'new',
        ]);

        Report::create([
            'reporter_id' => $reporterOne->id,
            'reportable_type' => 'user',
            'reportable_id' => $author->id,
            'reason' => 'Akun bermasalah global',
            'status' => 'new',
        ]);

        $this->actingAs($moderatorA)
            ->get(route('communities.show', $communityA->name))
            ->assertOk()
            ->assertSee('Moderasi')
            ->assertSee('Atur')
            ->assertSee(route('communities.moderation.index', $communityA->name))
            ->assertSee(route('communities.edit', $communityA->name));

        $this->actingAs($moderatorA)
            ->get(route('communities.moderation.index', $communityA->name))
            ->assertOk()
            ->assertSee('Postingan Terlapor Komunitas A')
            ->assertSee('2 laporan')
            ->assertDontSee('Postingan Terlapor Komunitas B')
            ->assertDontSee('Akun bermasalah global')
            ->assertDontSee('Komentar kasar di komunitas A');

        $this->actingAs($moderatorA)
            ->get(route('communities.moderation.index', [
                'community' => $communityA->name,
                'status' => 'resolved',
                'type' => 'comment',
            ]))
            ->assertOk()
            ->assertSee('Komentar kasar di komunitas A')
            ->assertDontSee('Spam berulang')
            ->assertDontSee('Promosi terlarang');

        $this->actingAs($moderatorA)
            ->get(route('communities.moderation.index', [
                'community' => $communityA->name,
                'status' => 'all',
                'search' => 'Pelapor Dua',
            ]))
            ->assertOk()
            ->assertSee('Postingan Terlapor Komunitas A')
            ->assertDontSee('Komentar kasar di komunitas A');
    }

    public function test_moderator_can_hide_approve_delete_and_dismiss_reported_post_in_own_community(): void
    {
        $creator = User::factory()->create();
        $moderator = User::factory()->create();
        $author = User::factory()->create(['username' => 'author_post_mod']);
        $reporter = User::factory()->create();
        $otherMember = User::factory()->create();

        $community = $this->createCommunityWithModerator($creator, $moderator, 'komunitas-aksi-post');
        $community->members()->attach($otherMember->id, ['role' => 'member']);

        $post = Post::create([
            'user_id' => $author->id,
            'community_id' => $community->id,
            'title' => 'Postingan Diuji Moderasi',
            'content' => 'Konten postingan uji.',
            'status' => 'published',
        ]);

        $secondPost = Post::create([
            'user_id' => $author->id,
            'community_id' => $community->id,
            'title' => 'Postingan Tetap Aman',
            'content' => 'Konten aman.',
            'status' => 'published',
        ]);

        $report = Report::create([
            'reporter_id' => $reporter->id,
            'reportable_type' => 'post',
            'reportable_id' => $post->id,
            'reason' => 'Spam konten',
            'status' => 'new',
        ]);

        $secondReport = Report::create([
            'reporter_id' => $reporter->id,
            'reportable_type' => 'post',
            'reportable_id' => $secondPost->id,
            'reason' => 'Laporan keliru',
            'status' => 'new',
        ]);

        $this->actingAs($moderator)
            ->postJson(route('communities.moderation.action', ['community' => $community->name, 'report' => $report->id]), [
                'action' => 'hide',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'target_state' => 'hidden',
                'report_status' => 'resolved',
            ]);

        $this->assertSame('hidden', $post->fresh()->status);
        $this->assertSame('resolved', $report->fresh()->status);

        $this->get('/')->assertOk()->assertDontSee('Postingan Diuji Moderasi');
        $this->actingAs($otherMember)->get(route('communities.show', $community->name))->assertOk()->assertDontSee('Postingan Diuji Moderasi');
        $this->actingAs($otherMember)->get(route('search.index', ['q' => 'Diuji']))->assertOk()->assertDontSee('Postingan Diuji Moderasi');
        $this->actingAs($otherMember)->get(route('profile.show', ['user' => $author->username]))->assertOk()->assertDontSee('Postingan Diuji Moderasi');
        $this->actingAs($otherMember)->get(route('posts.show', $post))->assertNotFound();

        $this->actingAs($moderator)
            ->get(route('posts.show', $post))
            ->assertOk()
            ->assertSee('Postingan ini sedang disembunyikan oleh moderator');

        $this->actingAs($moderator)
            ->postJson(route('communities.moderation.action', ['community' => $community->name, 'report' => $report->id]), [
                'action' => 'approve',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'target_state' => 'published',
                'report_status' => 'resolved',
            ]);

        $this->assertSame('published', $post->fresh()->status);
        $this->actingAs($otherMember)->get(route('posts.show', $post))->assertOk()->assertSee('Postingan Diuji Moderasi');

        $this->actingAs($moderator)
            ->postJson(route('communities.moderation.action', ['community' => $community->name, 'report' => $secondReport->id]), [
                'action' => 'dismiss',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'target_state' => 'published',
                'report_status' => 'dismissed',
            ]);

        $this->assertSame('published', $secondPost->fresh()->status);
        $this->assertSame('dismissed', $secondReport->fresh()->status);

        $this->actingAs($moderator)
            ->postJson(route('communities.moderation.action', ['community' => $community->name, 'report' => $report->id]), [
                'action' => 'delete',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'target_state' => 'deleted',
                'report_status' => 'resolved',
            ]);

        $this->assertDatabaseMissing('posts', ['id' => $post->id]);
    }

    public function test_moderator_can_hide_restore_delete_and_dismiss_reported_comment_in_own_community(): void
    {
        $creator = User::factory()->create();
        $moderator = User::factory()->create();
        $author = User::factory()->create();
        $reporter = User::factory()->create();

        $community = $this->createCommunityWithModerator($creator, $moderator, 'komunitas-aksi-komentar');

        $post = Post::create([
            'user_id' => $creator->id,
            'community_id' => $community->id,
            'title' => 'Postingan Dengan Komentar',
            'content' => 'Isi postingan.',
            'status' => 'published',
        ]);

        $comment = Comment::create([
            'user_id' => $author->id,
            'post_id' => $post->id,
            'content' => 'Komentar bermasalah asli',
        ]);

        $report = Report::create([
            'reporter_id' => $reporter->id,
            'reportable_type' => 'comment',
            'reportable_id' => $comment->id,
            'reason' => 'Bahasa kasar',
            'status' => 'new',
        ]);

        $this->actingAs($moderator)
            ->postJson(route('communities.moderation.action', ['community' => $community->name, 'report' => $report->id]), [
                'action' => 'hide',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'target_state' => 'hidden',
                'report_status' => 'resolved',
            ]);

        $this->assertTrue($comment->fresh()->isHidden());

        $this->get(route('posts.show', $post))
            ->assertOk()
            ->assertSee('[komentar disembunyikan oleh moderator]')
            ->assertDontSee('Komentar bermasalah asli');

        $this->actingAs($reporter)
            ->postJson(route('comments.reply', $comment), ['content' => 'Balasan'])
            ->assertStatus(422);

        $this->actingAs($reporter)
            ->postJson(route('api.comments.vote', $comment), ['vote_type' => 'upvote'])
            ->assertStatus(403);

        $this->actingAs($moderator)
            ->postJson(route('communities.moderation.action', ['community' => $community->name, 'report' => $report->id]), [
                'action' => 'approve',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'target_state' => 'published',
            ]);

        $this->assertFalse($comment->fresh()->isHidden());
        $this->get(route('posts.show', $post))->assertOk()->assertSee('Komentar bermasalah asli');

        $this->actingAs($moderator)
            ->postJson(route('communities.moderation.action', ['community' => $community->name, 'report' => $report->id]), [
                'action' => 'delete',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'target_state' => 'deleted',
            ]);

        $this->assertNotNull($comment->fresh()->deleted_at);
        $this->assertSame('', $comment->fresh()->content);
    }

    public function test_moderation_actions_are_blocked_across_different_communities_and_for_regular_members(): void
    {
        $modA = User::factory()->create();
        $memberA = User::factory()->create();
        $authorB = User::factory()->create();

        $communityA = $this->createCommunityWithModerator(User::factory()->create(), $modA, 'mod-iso-alpha');
        $communityA->members()->attach($memberA->id, ['role' => 'member']);

        $communityB = $this->createCommunityWithModerator(User::factory()->create(), null, 'mod-iso-beta');

        $postA = Post::create([
            'user_id' => $memberA->id,
            'community_id' => $communityA->id,
            'title' => 'Post A',
            'content' => 'Isi A',
            'status' => 'published',
        ]);

        $postB = Post::create([
            'user_id' => $authorB->id,
            'community_id' => $communityB->id,
            'title' => 'Post B',
            'content' => 'Isi B',
            'status' => 'published',
        ]);

        $reportA = Report::create([
            'reporter_id' => $authorB->id,
            'reportable_type' => 'post',
            'reportable_id' => $postA->id,
            'reason' => 'Spam A',
            'status' => 'new',
        ]);

        $reportB = Report::create([
            'reporter_id' => $modA->id,
            'reportable_type' => 'post',
            'reportable_id' => $postB->id,
            'reason' => 'Spam B',
            'status' => 'new',
        ]);

        $userReport = Report::create([
            'reporter_id' => $modA->id,
            'reportable_type' => 'user',
            'reportable_id' => $authorB->id,
            'reason' => 'Akun B',
            'status' => 'new',
        ]);

        $this->actingAs($memberA)
            ->postJson(route('communities.moderation.action', ['community' => $communityA->name, 'report' => $reportA->id]), [
                'action' => 'hide',
            ])
            ->assertForbidden();

        $this->actingAs($modA)
            ->postJson(route('communities.moderation.action', ['community' => $communityA->name, 'report' => $reportB->id]), [
                'action' => 'delete',
            ])
            ->assertForbidden();

        $this->actingAs($modA)
            ->postJson(route('communities.moderation.action', ['community' => $communityA->name, 'report' => $userReport->id]), [
                'action' => 'dismiss',
            ])
            ->assertForbidden();

        $this->assertSame('published', $postA->fresh()->status);
        $this->assertSame('published', $postB->fresh()->status);
        $this->assertSame('new', $reportB->fresh()->status);
        $this->assertSame('new', $userReport->fresh()->status);
    }

    public function test_community_moderation_queue_does_not_crash_when_reports_table_is_missing(): void
    {
        $creator = User::factory()->create();
        $moderator = User::factory()->create();
        $community = $this->createCommunityWithModerator($creator, $moderator, 'komunitas-tanpa-tabel');

        Schema::dropIfExists('reports');
        SafeSchema::flush();

        $this->actingAs($moderator)
            ->get(route('communities.moderation.index', $community->name))
            ->assertOk();
    }

    public function test_comment_hide_degrades_gracefully_when_is_hidden_column_is_missing(): void
    {
        $creator = User::factory()->create();
        $moderator = User::factory()->create();
        $reporter = User::factory()->create();
        $community = $this->createCommunityWithModerator($creator, $moderator, 'komunitas-tanpa-kolom');

        $post = Post::create([
            'user_id' => $creator->id,
            'community_id' => $community->id,
            'title' => 'Postingan Uji Schema',
            'content' => 'Konten',
            'status' => 'published',
        ]);

        $comment = Comment::create([
            'user_id' => $reporter->id,
            'post_id' => $post->id,
            'content' => 'Komentar uji',
        ]);

        $report = Report::create([
            'reporter_id' => $creator->id,
            'reportable_type' => 'comment',
            'reportable_id' => $comment->id,
            'reason' => 'Spam',
            'status' => 'new',
        ]);

        Schema::table('comments', function (Blueprint $table) {
            $table->dropColumn('is_hidden');
        });
        SafeSchema::flush();

        $this->actingAs($moderator)
            ->get(route('posts.show', $post))
            ->assertOk();

        $this->actingAs($moderator)
            ->get(route('communities.moderation.index', $community->name))
            ->assertOk();

        $this->actingAs($moderator)
            ->postJson(route('communities.moderation.action', ['community' => $community->name, 'report' => $report->id]), [
                'action' => 'hide',
            ])
            ->assertStatus(503);
    }

    public function test_moderation_actions_create_community_scoped_logs_with_snapshot_filters_and_missing_table_safety(): void
    {
        $creator = User::factory()->create();
        $moderator = User::factory()->create(['name' => 'Mod Log Uji', 'username' => 'mod_log']);
        $author = User::factory()->create(['name' => 'Penulis Log']);
        $reporterOne = User::factory()->create();
        $reporterTwo = User::factory()->create();

        $communityA = $this->createCommunityWithModerator($creator, $moderator, 'komunitas-log-a');
        $communityB = $this->createCommunityWithModerator(User::factory()->create(), null, 'komunitas-log-b');

        $postA = Post::create([
            'user_id' => $author->id,
            'community_id' => $communityA->id,
            'title' => 'Judul Postingan Untuk Log',
            'content' => 'Konten.',
            'status' => 'published',
        ]);

        $postB = Post::create([
            'user_id' => $author->id,
            'community_id' => $communityB->id,
            'title' => 'Judul Postingan Komunitas Lain',
            'content' => 'Konten lain.',
            'status' => 'published',
        ]);

        Report::create([
            'reporter_id' => $reporterOne->id,
            'reportable_type' => 'post',
            'reportable_id' => $postA->id,
            'reason' => 'Spam satu',
            'status' => 'new',
        ]);

        $reportA = Report::create([
            'reporter_id' => $reporterTwo->id,
            'reportable_type' => 'post',
            'reportable_id' => $postA->id,
            'reason' => 'Spam dua',
            'status' => 'new',
        ]);

        ModerationLog::create([
            'community_id' => $communityB->id,
            'moderator_id' => $creator->id,
            'target_type' => 'post',
            'target_id' => $postB->id,
            'target_snapshot' => 'Log Milik Komunitas B',
            'target_author_id' => $author->id,
            'action' => 'hide',
            'note' => 'Catatan komunitas B',
            'reports_affected' => 1,
        ]);

        $this->actingAs($moderator)
            ->postJson(route('communities.moderation.action', ['community' => $communityA->name, 'report' => $reportA->id]), [
                'action' => 'hide',
                'note' => 'Mengandung tautan promosi',
            ])
            ->assertOk();

        $this->actingAs($moderator)
            ->postJson(route('communities.moderation.action', ['community' => $communityA->name, 'report' => $reportA->id]), [
                'action' => 'delete',
                'note' => 'Dihapus permanen setelah tinjauan',
            ])
            ->assertOk();

        $this->assertDatabaseHas('moderation_logs', [
            'community_id' => $communityA->id,
            'moderator_id' => $moderator->id,
            'target_type' => 'post',
            'target_id' => $postA->id,
            'target_snapshot' => 'Judul Postingan Untuk Log',
            'action' => 'hide',
            'note' => 'Mengandung tautan promosi',
            'reports_affected' => 2,
        ]);

        $this->assertDatabaseHas('moderation_logs', [
            'community_id' => $communityA->id,
            'action' => 'delete',
            'target_snapshot' => 'Judul Postingan Untuk Log',
            'note' => 'Dihapus permanen setelah tinjauan',
        ]);

        $this->actingAs($moderator)
            ->get(route('communities.moderation.index', ['community' => $communityA->name, 'tab' => 'logs']))
            ->assertOk()
            ->assertSee('Judul Postingan Untuk Log')
            ->assertSee('Mengandung tautan promosi')
            ->assertSee('Dihapus permanen setelah tinjauan')
            ->assertSee('Mod Log Uji')
            ->assertDontSee('Log Milik Komunitas B');

        $this->actingAs($moderator)
            ->get(route('communities.moderation.index', [
                'community' => $communityA->name,
                'tab' => 'logs',
                'action' => 'hide',
                'search' => 'tautan promosi',
            ]))
            ->assertOk()
            ->assertSee('Mengandung tautan promosi')
            ->assertDontSee('Dihapus permanen setelah tinjauan');

        Schema::dropIfExists('moderation_logs');
        SafeSchema::flush();

        $this->actingAs($moderator)
            ->get(route('communities.moderation.index', ['community' => $communityA->name, 'tab' => 'logs']))
            ->assertOk();
    }

    public function test_moderation_actions_notify_content_author_and_reporters_with_privacy_isolation(): void
    {
        $creator = User::factory()->create();
        $moderator = User::factory()->create(['name' => 'Mod Notif']);
        $author = User::factory()->create(['name' => 'Penulis Konten']);
        $reporter = User::factory()->create(['name' => 'Pelapor Konten']);
        $bystander = User::factory()->create(['name' => 'Pengguna Lain']);

        $community = $this->createCommunityWithModerator($creator, $moderator, 'komunitas-notif-mod');
        $community->members()->attach($author->id, ['role' => 'member']);

        $post = Post::create([
            'user_id' => $author->id,
            'community_id' => $community->id,
            'title' => 'Postingan Terkena Sanksi',
            'content' => 'Konten melanggar aturan.',
            'status' => 'published',
        ]);

        $report = Report::create([
            'reporter_id' => $reporter->id,
            'reportable_type' => 'post',
            'reportable_id' => $post->id,
            'reason' => 'Promosi terselubung',
            'status' => 'new',
        ]);

        $author->notifications()->create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'type' => \App\Notifications\ModerationNotification::class,
            'data' => [
                'category' => 'moderation',
                'action_type' => 'block_user',
                'actor_name' => 'Admin',
                'message' => 'Log internal rahasia',
                'url' => route('admin.users.index'),
            ],
            'read_at' => null,
        ]);

        $this->actingAs($moderator)
            ->postJson(route('communities.moderation.action', ['community' => $community->name, 'report' => $report->id]), [
                'action' => 'hide',
                'note' => 'Tautan promosi dilarang',
            ])
            ->assertOk();

        $this->actingAs($author)
            ->get(route('notifications.index', ['filter' => 'moderation']))
            ->assertOk()
            ->assertSee('Tautan promosi dilarang')
            ->assertSee('Postingan Terkena Sanksi')
            ->assertDontSee('Log internal rahasia');

        $this->actingAs($reporter)
            ->get(route('notifications.index', ['filter' => 'moderation']))
            ->assertOk()
            ->assertSee('telah menindaklanjuti');

        $this->assertCount(0, $bystander->fresh()->notifications);
        $this->actingAs($bystander)
            ->get(route('notifications.index', ['filter' => 'moderation']))
            ->assertOk()
            ->assertDontSee('Tautan promosi dilarang');

        $this->actingAs($moderator)
            ->postJson(route('communities.moderation.action', ['community' => $community->name, 'report' => $report->id]), [
                'action' => 'approve',
            ])
            ->assertOk();

        $this->assertContains(
            'content_approved',
            $author->fresh()->notifications->pluck('data.action_type')->all()
        );
    }

    public function test_authorized_moderators_can_toggle_hide_content_directly_and_close_active_reports(): void
    {
        $creator = User::factory()->create();
        $moderatorA = User::factory()->create(['name' => 'Mod Alpha']);
        $moderatorB = User::factory()->create(['name' => 'Mod Beta']);
        $member = User::factory()->create();
        $author = User::factory()->create();
        $reporter = User::factory()->create();

        $communityA = $this->createCommunityWithModerator($creator, $moderatorA, 'komunitas-direct-a');
        $communityA->members()->attach($member->id, ['role' => 'member']);
        $this->createCommunityWithModerator(User::factory()->create(), $moderatorB, 'komunitas-direct-b');

        $post = Post::create([
            'user_id' => $author->id,
            'community_id' => $communityA->id,
            'title' => 'Postingan Moderasi Langsung',
            'content' => 'Isi postingan.',
            'status' => 'published',
        ]);

        $comment = Comment::create([
            'user_id' => $author->id,
            'post_id' => $post->id,
            'content' => 'Komentar moderasi langsung',
        ]);

        $postReport = Report::create([
            'reporter_id' => $reporter->id,
            'reportable_type' => 'post',
            'reportable_id' => $post->id,
            'reason' => 'Off topic',
            'status' => 'new',
        ]);

        $this->actingAs($member)->postJson(route('posts.toggle-hide', $post))->assertForbidden();
        $this->actingAs($moderatorB)->postJson(route('posts.toggle-hide', $post))->assertForbidden();
        $this->actingAs($moderatorB)->postJson(route('comments.toggle-hide', $comment))->assertForbidden();

        $this->actingAs($moderatorA)
            ->postJson(route('posts.toggle-hide', $post))
            ->assertOk()
            ->assertJson(['success' => true, 'target_state' => 'hidden', 'updated_count' => 1]);

        $this->assertSame('hidden', $post->fresh()->status);
        $this->assertSame('resolved', $postReport->fresh()->status);
        $this->assertDatabaseHas('moderation_logs', [
            'community_id' => $communityA->id,
            'target_type' => 'post',
            'target_id' => $post->id,
            'action' => 'hide',
        ]);

        auth()->logout();
        $this->getJson(route('comments.index', $post))->assertNotFound();
        $this->actingAs($member)->getJson(route('comments.index', $post))->assertNotFound();
        $this->actingAs($moderatorA)->getJson(route('comments.index', $post))->assertOk();

        $this->actingAs($moderatorA)
            ->postJson(route('posts.toggle-hide', $post))
            ->assertOk()
            ->assertJson(['success' => true, 'target_state' => 'published']);

        $this->assertSame('published', $post->fresh()->status);

        $this->actingAs($moderatorA)
            ->postJson(route('comments.toggle-hide', $comment))
            ->assertOk()
            ->assertJson(['success' => true, 'target_state' => 'hidden']);

        $this->actingAs($member)
            ->get(route('posts.show', $post))
            ->assertOk()
            ->assertSee('[komentar disembunyikan oleh moderator]')
            ->assertDontSee('Komentar moderasi langsung')
            ->assertDontSee(route('comments.toggle-hide', $comment));

        $this->actingAs($moderatorA)
            ->get(route('posts.show', $post))
            ->assertOk()
            ->assertSee('Tampilkan');

        $commentReport = Report::create([
            'reporter_id' => $reporter->id,
            'reportable_type' => 'comment',
            'reportable_id' => $comment->id,
            'reason' => 'Spam komentar',
            'status' => 'new',
        ]);

        $this->actingAs($moderatorA)
            ->deleteJson(route('comments.destroy', $comment))
            ->assertOk();

        $this->assertSame('resolved', $commentReport->fresh()->status);
        $this->assertDatabaseHas('moderation_logs', [
            'community_id' => $communityA->id,
            'target_type' => 'comment',
            'target_id' => $comment->id,
            'action' => 'delete',
        ]);

        $orphanReport = Report::create([
            'reporter_id' => $reporter->id,
            'reportable_type' => 'comment',
            'reportable_id' => $comment->id,
            'reason' => 'Laporan susulan',
            'status' => 'new',
        ]);

        $this->actingAs($moderatorA)
            ->get(route('communities.moderation.index', $communityA->name))
            ->assertOk()
            ->assertSee('Tutup Laporan');

        $this->actingAs($moderatorA)
            ->postJson(route('communities.moderation.action', ['community' => $communityA->name, 'report' => $orphanReport->id]), [
                'action' => 'dismiss',
            ])
            ->assertOk()
            ->assertJson(['success' => true, 'report_status' => 'dismissed']);
    }

    public function test_admin_can_hide_and_restore_reported_content_directly_from_admin_reports(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $creator = User::factory()->create();
        $author = User::factory()->create();
        $reporter = User::factory()->create();
        $community = $this->createCommunityWithModerator($creator, null, 'komunitas-admin-mod');

        $communityPost = Post::create([
            'user_id' => $author->id,
            'community_id' => $community->id,
            'title' => 'Postingan Komunitas Via Admin',
            'content' => 'Konten komunitas.',
            'status' => 'published',
        ]);

        $generalPost = Post::create([
            'user_id' => $author->id,
            'community_id' => null,
            'title' => 'Postingan Umum Via Admin',
            'content' => 'Konten umum.',
            'status' => 'published',
        ]);

        $commReport = Report::create([
            'reporter_id' => $reporter->id,
            'reportable_type' => 'post',
            'reportable_id' => $communityPost->id,
            'reason' => 'Konten bermasalah',
            'status' => 'new',
        ]);

        $generalReport = Report::create([
            'reporter_id' => $reporter->id,
            'reportable_type' => 'post',
            'reportable_id' => $generalPost->id,
            'reason' => 'Spam umum',
            'status' => 'new',
        ]);

        $this->actingAs($creator)
            ->postJson(route('admin.reports.review', $commReport), ['content_action' => 'hide'])
            ->assertForbidden();

        $adminReportsResponse = $this->actingAs($admin)
            ->get(route('admin.reports.index'))
            ->assertOk()
            ->assertSee('Tindakan Konten Langsung');

        $this->assertStringContainsString(
            route('communities.moderation.index', $community->name),
            str_replace('\\/', '/', $adminReportsResponse->getContent())
        );

        $this->actingAs($admin)
            ->postJson(route('admin.reports.review', $commReport), [
                'content_action' => 'hide',
                'note' => 'Ditindak Admin Panel',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'status' => 'resolved',
                'target_state' => 'hidden',
            ]);

        $this->assertSame('hidden', $communityPost->fresh()->status);
        $this->assertDatabaseHas('moderation_logs', [
            'community_id' => $community->id,
            'moderator_id' => $admin->id,
            'action' => 'hide',
            'note' => 'Ditindak Admin Panel',
        ]);

        $this->actingAs($admin)
            ->postJson(route('admin.reports.review', $commReport), ['content_action' => 'approve'])
            ->assertOk()
            ->assertJson(['success' => true, 'target_state' => 'published']);

        $this->assertSame('published', $communityPost->fresh()->status);

        $this->actingAs($admin)
            ->postJson(route('admin.reports.review', $generalReport), ['content_action' => 'hide'])
            ->assertOk()
            ->assertJson(['success' => true, 'target_state' => 'hidden']);

        $this->assertSame('hidden', $generalPost->fresh()->status);
    }

    public function test_non_member_sees_report_triggers_and_can_report_public_targets_but_not_private_community_content(): void
    {
        $creator = User::factory()->create(['username' => 'creatorpublik']);
        $nonMember = User::factory()->create(['username' => 'nonmemberpelapor']);

        $publicCommunity = $this->createCommunityWithModerator($creator, null, 'komunitas-publik-lapor');
        $privateCommunity = $this->createCommunityWithModerator($creator, null, 'komunitas-privat-lapor');
        $privateCommunity->update(['is_private' => true]);

        $publicPost = Post::create([
            'user_id' => $creator->id,
            'community_id' => $publicCommunity->id,
            'title' => 'Diskusi Publik Terbuka',
            'content' => 'Konten komunitas publik yang dapat dilihat dan dilaporkan.',
            'status' => 'published',
        ]);

        $publicComment = Comment::create([
            'post_id' => $publicPost->id,
            'user_id' => $creator->id,
            'content' => 'Komentar pada postingan komunitas publik.',
        ]);

        $privatePost = Post::create([
            'user_id' => $creator->id,
            'community_id' => $privateCommunity->id,
            'title' => 'Rahasia Komunitas Privat',
            'content' => 'Konten internal hanya untuk anggota.',
            'status' => 'published',
        ]);

        $privateComment = Comment::create([
            'post_id' => $privatePost->id,
            'user_id' => $creator->id,
            'content' => 'Komentar internal privat.',
        ]);

        $this->actingAs($nonMember)
            ->get(route('communities.show', $publicCommunity->name))
            ->assertOk()
            ->assertSee('Laporkan')
            ->assertSee('open-report', false);

        $this->actingAs($nonMember)
            ->get(route('posts.show', $publicPost))
            ->assertOk()
            ->assertSee('Laporkan postingan')
            ->assertSee('open-report', false);

        $this->actingAs($nonMember)
            ->get(route('profile.show', $creator->username))
            ->assertOk()
            ->assertSee('Laporkan pengguna')
            ->assertSee('open-report', false);

        $this->actingAs($nonMember)
            ->get(route('search.index', ['q' => 'Diskusi Publik']))
            ->assertOk()
            ->assertSee('Laporkan');

        $this->actingAs($nonMember)
            ->get(route('communities.show', $privateCommunity->name))
            ->assertOk()
            ->assertDontSee($privatePost->title);

        $this->actingAs($nonMember)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'post',
                'reportable_id' => $publicPost->id,
                'reason' => 'Konten melanggar aturan komunitas.',
            ])
            ->assertCreated();

        $this->actingAs($nonMember)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'comment',
                'reportable_id' => $publicComment->id,
                'reason' => 'Komentar kasar terhadap pengguna.',
            ])
            ->assertCreated();

        $this->actingAs($nonMember)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'community',
                'reportable_id' => $publicCommunity->id,
                'reason' => 'Komunitas menyebarkan spam.',
            ])
            ->assertCreated();

        $this->actingAs($nonMember)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'user',
                'reportable_id' => $creator->id,
                'reason' => 'Akun melakukan pelanggaran berulang.',
            ])
            ->assertCreated();

        $this->actingAs($nonMember)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'post',
                'reportable_id' => $privatePost->id,
                'reason' => 'Mencoba melaporkan konten privat.',
            ])
            ->assertForbidden();

        $this->actingAs($nonMember)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'comment',
                'reportable_id' => $privateComment->id,
                'reason' => 'Mencoba melaporkan komentar privat.',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('reports', 4);
    }

    public function test_report_validation_checks_target_existence_prevents_self_report_and_enforces_duplicate_rules(): void
    {
        $owner = User::factory()->create();
        $reporter = User::factory()->create();
        $community = $this->createCommunityWithModerator($owner, null, 'komunitas-validasi-lapor');

        $publishedPost = Post::create([
            'user_id' => $owner->id,
            'community_id' => $community->id,
            'title' => 'Postingan Terbit',
            'content' => 'Konten aktif untuk uji validasi.',
            'status' => 'published',
        ]);

        $draftPost = Post::create([
            'user_id' => $owner->id,
            'community_id' => $community->id,
            'title' => 'Draft Pribadi',
            'content' => 'Belum dipublikasikan.',
            'status' => 'draft',
        ]);

        $hiddenPost = Post::create([
            'user_id' => $owner->id,
            'community_id' => $community->id,
            'title' => 'Postingan Disembunyikan',
            'content' => 'Sudah disembunyikan moderator.',
            'status' => 'hidden',
        ]);

        $hiddenComment = Comment::create([
            'post_id' => $publishedPost->id,
            'user_id' => $owner->id,
            'content' => 'Komentar disembunyikan.',
        ]);
        $hiddenComment->forceFill(['is_hidden' => true])->save();

        $deletedComment = Comment::create([
            'post_id' => $publishedPost->id,
            'user_id' => $owner->id,
            'content' => 'Komentar terhapus.',
        ]);
        $deletedComment->forceFill(['deleted_at' => now()])->save();

        $this->actingAs($reporter)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'post',
                'reportable_id' => 999999,
                'reason' => 'Target tidak ada.',
            ])
            ->assertNotFound();

        $this->actingAs($reporter)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'comment',
                'reportable_id' => $deletedComment->id,
                'reason' => 'Komentar sudah dihapus.',
            ])
            ->assertStatus(422);

        $this->actingAs($reporter)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'post',
                'reportable_id' => $draftPost->id,
                'reason' => 'Draft tidak boleh bisa dilaporkan.',
            ])
            ->assertNotFound();

        $this->actingAs($reporter)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'post',
                'reportable_id' => $hiddenPost->id,
                'reason' => 'Konten sudah tersembunyi.',
            ])
            ->assertStatus(422);

        $this->actingAs($reporter)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'comment',
                'reportable_id' => $hiddenComment->id,
                'reason' => 'Komentar sudah tersembunyi.',
            ])
            ->assertStatus(422);

        $this->actingAs($reporter)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'post',
                'reportable_id' => $publishedPost->id,
                'reason' => '  ab  ',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['reason']);

        $this->actingAs($owner)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'post',
                'reportable_id' => $publishedPost->id,
                'reason' => 'Melaporkan postingan sendiri.',
            ])
            ->assertStatus(422);

        $this->actingAs($owner)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'community',
                'reportable_id' => $community->id,
                'reason' => 'Melaporkan komunitas sendiri.',
            ])
            ->assertStatus(422);

        $this->actingAs($owner)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'user',
                'reportable_id' => $owner->id,
                'reason' => 'Melaporkan akun sendiri.',
            ])
            ->assertStatus(422);

        $firstResponse = $this->actingAs($reporter)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'post',
                'reportable_id' => $publishedPost->id,
                'reason' => '  Pelanggaran pertama.  ',
            ])
            ->assertCreated();

        $reportId = $firstResponse->json('report.id');
        $this->assertDatabaseHas('reports', [
            'id' => $reportId,
            'reason' => 'Pelanggaran pertama.',
            'status' => 'new',
        ]);

        $this->actingAs($reporter)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'post',
                'reportable_id' => $publishedPost->id,
                'reason' => 'Duplikat saat status new.',
            ])
            ->assertStatus(422);

        Report::where('id', $reportId)->update(['status' => 'reviewed']);

        $this->actingAs($reporter)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'post',
                'reportable_id' => $publishedPost->id,
                'reason' => 'Duplikat saat status reviewed.',
            ])
            ->assertStatus(422);

        Report::where('id', $reportId)->update(['status' => 'resolved']);

        $this->actingAs($reporter)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'post',
                'reportable_id' => $publishedPost->id,
                'reason' => 'Laporan ulang setelah selesai.',
            ])
            ->assertCreated();
    }

    public function test_admin_moderation_logs_tab_aggregates_all_communities_and_enforces_moderator_boundaries(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $modA = User::factory()->create();
        $modB = User::factory()->create();
        $author = User::factory()->create();
        $reporter = User::factory()->create();

        $communityA = $this->createCommunityWithModerator(User::factory()->create(), $modA, 'komunitas-log-global-a');
        $communityB = $this->createCommunityWithModerator(User::factory()->create(), $modB, 'komunitas-log-global-b');

        $postA = Post::create([
            'user_id' => $author->id,
            'community_id' => $communityA->id,
            'title' => 'Postingan Komunitas Alpha Global',
            'content' => 'Konten Alpha.',
            'status' => 'published',
        ]);

        $postB = Post::create([
            'user_id' => $author->id,
            'community_id' => $communityB->id,
            'title' => 'Postingan Komunitas Beta Global',
            'content' => 'Konten Beta.',
            'status' => 'published',
        ]);

        $reportA = Report::create([
            'reporter_id' => $reporter->id,
            'reportable_type' => 'post',
            'reportable_id' => $postA->id,
            'reason' => 'Spam Alpha.',
            'status' => 'new',
        ]);

        $reportB = Report::create([
            'reporter_id' => $reporter->id,
            'reportable_type' => 'post',
            'reportable_id' => $postB->id,
            'reason' => 'Spam Beta.',
            'status' => 'new',
        ]);

        $this->actingAs($modA)
            ->postJson(route('communities.moderation.action', ['community' => $communityA->name, 'report' => $reportA->id]), [
                'action' => 'hide',
                'note' => 'Disembunyikan moderator Alpha',
            ])
            ->assertOk();

        $this->actingAs($modB)
            ->postJson(route('communities.moderation.action', ['community' => $communityB->name, 'report' => $reportB->id]), [
                'action' => 'dismiss',
                'note' => 'Diabaikan moderator Beta',
            ])
            ->assertOk();

        $this->actingAs($modA)->get(route('admin.reports.index'))->assertForbidden();
        $this->actingAs($modA)->get(route('admin.reports.index', ['tab' => 'logs']))->assertForbidden();

        $this->actingAs($admin)
            ->get(route('admin.reports.index', ['tab' => 'logs']))
            ->assertOk()
            ->assertSee('Postingan Komunitas Alpha Global')
            ->assertSee('Postingan Komunitas Beta Global');

        $this->actingAs($admin)
            ->get(route('admin.reports.index', ['tab' => 'logs', 'action' => 'hide', 'type' => 'post', 'search' => $communityA->name]))
            ->assertOk()
            ->assertSee('Postingan Komunitas Alpha Global')
            ->assertDontSee('Postingan Komunitas Beta Global');
    }

    public function test_moderation_notification_deletion_and_loading_markup_regression(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $moderator = User::factory()->create();
        $author = User::factory()->create();
        $otherUser = User::factory()->create();
        $reporter = User::factory()->create();

        $community = $this->createCommunityWithModerator(User::factory()->create(), $moderator, 'komunitas-notif-hapus');

        $post = Post::create([
            'user_id' => $author->id,
            'community_id' => $community->id,
            'title' => 'Postingan Untuk Notifikasi Hapus',
            'content' => 'Konten uji hapus notifikasi.',
            'status' => 'published',
        ]);

        $report = Report::create([
            'reporter_id' => $reporter->id,
            'reportable_type' => 'post',
            'reportable_id' => $post->id,
            'reason' => 'Konten bermasalah.',
            'status' => 'new',
        ]);

        $this->actingAs($moderator)
            ->postJson(route('communities.moderation.action', ['community' => $community->name, 'report' => $report->id]), [
                'action' => 'hide',
                'note' => 'Pelanggaran aturan.',
            ])
            ->assertOk();

        $authorNotif = $author->fresh()->notifications()->first();
        $this->assertNotNull($authorNotif);

        $forbiddenDelete = $this->actingAs($otherUser)
            ->deleteJson(route('notifications.destroy', $authorNotif->id));
        $this->assertContains($forbiddenDelete->status(), [403, 404]);
        $this->assertDatabaseHas('notifications', ['id' => $authorNotif->id]);

        $this->actingAs($author)
            ->delete(route('notifications.destroy', $authorNotif->id))
            ->assertRedirect();
        $this->assertDatabaseHas('notifications', ['id' => $authorNotif->id]);

        $authorNotif->markAsRead();

        $this->actingAs($author)
            ->delete(route('notifications.destroy', $authorNotif->id))
            ->assertRedirect();
        $this->assertDatabaseMissing('notifications', ['id' => $authorNotif->id]);

        \App\Notifications\ModerationNotification::sendToUser(
            actor: $moderator,
            actionType: 'content_hidden',
            recipient: $author,
            community: $community,
            extra: ['content_title' => 'Notifikasi Dibaca']
        );
        \App\Notifications\ModerationNotification::sendToUser(
            actor: $moderator,
            actionType: 'content_approved',
            recipient: $author,
            community: $community,
            extra: ['content_title' => 'Notifikasi Belum Dibaca']
        );
        \App\Notifications\ModerationNotification::sendToUser(
            actor: $moderator,
            actionType: 'content_hidden',
            recipient: $otherUser,
            community: $community,
            extra: ['content_title' => 'Notifikasi Pengguna Lain']
        );

        $authorNotifs = $author->fresh()->notifications;
        $this->assertCount(2, $authorNotifs);
        $readNotif = $authorNotifs->firstWhere(fn ($n) => ($n->data['action_type'] ?? null) === 'content_hidden');
        $unreadNotif = $authorNotifs->firstWhere(fn ($n) => ($n->data['action_type'] ?? null) === 'content_approved');
        $this->assertNotNull($readNotif);
        $this->assertNotNull($unreadNotif);
        $readNotif->markAsRead();

        $otherNotif = $otherUser->fresh()->notifications()->firstOrFail();
        $otherNotif->markAsRead();

        $this->actingAs($author)
            ->delete(route('notifications.destroy-all-read'))
            ->assertRedirect();

        $this->assertDatabaseMissing('notifications', ['id' => $readNotif->id]);
        $this->assertDatabaseHas('notifications', ['id' => $unreadNotif->id]);
        $this->assertDatabaseHas('notifications', ['id' => $otherNotif->id]);

        $this->actingAs($admin)
            ->get(route('admin.reports.index'))
            ->assertOk()
            ->assertSee(':disabled="submitting"', false)
            ->assertSee('Memproses...');

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee(':disabled="submitting"', false)
            ->assertSee('Memproses...');

        $this->actingAs($admin)
            ->get(route('admin.communities.index'))
            ->assertOk()
            ->assertSee(':disabled="submitting"', false)
            ->assertSee('Memproses...');

        $this->actingAs($moderator)
            ->get(route('communities.moderation.index', $community->name))
            ->assertOk()
            ->assertSee(':disabled="submitting"', false);

        $this->actingAs($reporter)
            ->get(route('communities.show', $community->name))
            ->assertOk()
            ->assertSee(':disabled="submitting || reason.trim().length < 3"', false)
            ->assertSee('Mengirim...');
    }

    public function test_admin_and_general_moderation_save_logs_and_return_live_counts(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $moderator = User::factory()->create();
        $author = User::factory()->create(['name' => 'Penulis Umum', 'username' => 'penulis_umum']);
        $reporter = User::factory()->create();

        $community = $this->createCommunityWithModerator(User::factory()->create(), $moderator, 'komunitas-hitung');

        $generalPost = Post::create([
            'user_id' => $author->id,
            'community_id' => null,
            'title' => 'Postingan Umum Tanpa Komunitas',
            'content' => 'Konten umum.',
            'status' => 'published',
        ]);

        $commPost = Post::create([
            'user_id' => $author->id,
            'community_id' => $community->id,
            'title' => 'Postingan Komunitas Uji Hitungan',
            'content' => 'Konten komunitas.',
            'status' => 'published',
        ]);

        $generalReport = Report::create([
            'reporter_id' => $reporter->id,
            'reportable_type' => 'post',
            'reportable_id' => $generalPost->id,
            'reason' => 'Spam umum',
            'status' => 'new',
        ]);

        $commReport = Report::create([
            'reporter_id' => $reporter->id,
            'reportable_type' => 'post',
            'reportable_id' => $commPost->id,
            'reason' => 'Pelanggaran komunitas',
            'status' => 'new',
        ]);

        // 1. Admin ubah status laporan menjadi Ditinjau -> status_counts langsung terbarui (new: 1, reviewed: 1)
        $this->actingAs($admin)
            ->postJson(route('admin.reports.review', $generalReport), [
                'status' => 'reviewed',
                'status_filter' => 'all',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'status' => 'reviewed',
                'pending_reports' => 2,
                'status_counts' => [
                    'all' => 2,
                    'new' => 1,
                    'reviewed' => 1,
                    'resolved' => 0,
                    'dismissed' => 0,
                ],
            ]);

        // 2. Admin sembunyikan postingan umum -> tersimpan ke moderation_logs (community_id = null) & action_counts bertambah
        $this->actingAs($admin)
            ->postJson(route('admin.reports.review', $generalReport), [
                'content_action' => 'hide',
                'note' => 'Moderasi postingan umum',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'status' => 'resolved',
                'target_state' => 'hidden',
                'pending_reports' => 1,
                'status_counts' => [
                    'all' => 2,
                    'new' => 1,
                    'reviewed' => 0,
                    'resolved' => 1,
                    'dismissed' => 0,
                ],
                'action_counts' => [
                    'all' => 1,
                    'hide' => 1,
                ],
            ]);

        $this->assertDatabaseHas('moderation_logs', [
            'community_id' => null,
            'moderator_id' => $admin->id,
            'target_type' => 'post',
            'target_id' => $generalPost->id,
            'action' => 'hide',
            'note' => 'Moderasi postingan umum',
        ]);

        // 3. Moderator komunitas mengabaikan laporan komunitas -> mengembalikan counter terbaru & menyimpan log dismiss
        $this->actingAs($moderator)
            ->postJson(route('communities.moderation.action', ['community' => $community->name, 'report' => $commReport->id]), [
                'action' => 'dismiss',
                'note' => 'Tidak melanggar aturan',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'report_status' => 'dismissed',
                'status_counts' => [
                    'queue' => 0,
                    'all' => 1,
                    'new' => 0,
                    'reviewed' => 0,
                    'resolved' => 0,
                    'dismissed' => 1,
                ],
                'action_counts' => [
                    'all' => 1,
                    'dismiss' => 1,
                ],
            ]);

        // 4. Halaman Admin & Moderasi Komunitas memiliki binding reaktif untuk badge count dan label log umum
        $this->actingAs($admin)
            ->get(route('admin.reports.index', ['tab' => 'logs']))
            ->assertOk()
            ->assertSee('Postingan Umum Tanpa Komunitas')
            ->assertSee('Platform / Umum')
            ->assertSee('x-text="statusCounts.all ?? 0"', false)
            ->assertSee('x-text="actionCounts.all ?? 0"', false);

        $this->actingAs($moderator)
            ->get(route('communities.moderation.index', $community->name))
            ->assertOk()
            ->assertSee('x-text="statusCounts.queue ?? 0"', false)
            ->assertSee('x-text="actionCounts.all ?? 0"', false);
    }
}
