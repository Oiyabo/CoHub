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
            ->assertSee('Ruang Moderasi')
            ->assertSee(route('communities.moderation.index', $communityA->name));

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
}
