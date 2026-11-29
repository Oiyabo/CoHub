<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Community;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use App\Support\SafeSchema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class VotingAndAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function createCommunity(User $creator, string $name = 'teknologi', bool $isClosed = false): Community
    {
        $community = Community::create([
            'name' => $name,
            'description' => 'Komunitas uji coba',
            'created_by' => $creator->id,
            'is_closed' => $isClosed,
        ]);

        $community->members()->attach($creator->id, ['role' => 'admin']);

        return $community;
    }

    public function test_user_can_upvote_toggle_switch_and_cancel_post_vote(): void
    {
        $author = User::factory()->create();
        $voter = User::factory()->create();
        $community = $this->createCommunity($author);

        $post = Post::create([
            'user_id' => $author->id,
            'community_id' => $community->id,
            'title' => 'Postingan Uji Voting',
            'content' => 'Konten uji voting.',
        ]);

        $this->actingAs($voter)
            ->postJson(route('api.posts.vote', $post), ['vote_type' => 'upvote'])
            ->assertOk()
            ->assertJson(['success' => true, 'score' => 1, 'user_vote' => 'upvote']);

        $this->actingAs($voter)
            ->postJson(route('api.posts.vote', $post), ['vote_type' => 'downvote'])
            ->assertOk()
            ->assertJson(['success' => true, 'score' => -1, 'user_vote' => 'downvote']);

        $this->actingAs($voter)
            ->postJson(route('api.posts.vote', $post), ['vote_type' => 'downvote'])
            ->assertOk()
            ->assertJson(['success' => true, 'score' => 0, 'user_vote' => null]);
    }

    public function test_user_cannot_self_vote_post_or_comment(): void
    {
        $author = User::factory()->create();
        $community = $this->createCommunity($author);

        $post = Post::create([
            'user_id' => $author->id,
            'community_id' => $community->id,
            'title' => 'Post Sendiri',
            'content' => 'Konten sendiri.',
        ]);

        $comment = Comment::create([
            'user_id' => $author->id,
            'post_id' => $post->id,
            'content' => 'Komentar sendiri.',
        ]);

        $this->actingAs($author)
            ->postJson(route('api.posts.vote', $post), ['vote_type' => 'upvote'])
            ->assertStatus(403)
            ->assertJson(['success' => false]);

        $this->actingAs($author)
            ->postJson(route('api.comments.vote', $comment), ['vote_type' => 'upvote'])
            ->assertStatus(403)
            ->assertJson(['success' => false]);
    }

    public function test_user_can_vote_comment_and_toggle(): void
    {
        $author = User::factory()->create();
        $voter = User::factory()->create();
        $community = $this->createCommunity($author);

        $post = Post::create([
            'user_id' => $author->id,
            'community_id' => $community->id,
            'title' => 'Postingan Diskusi',
            'content' => 'Konten diskusi.',
        ]);

        $comment = Comment::create([
            'user_id' => $author->id,
            'post_id' => $post->id,
            'content' => 'Komentar bagus.',
        ]);

        $this->actingAs($voter)
            ->postJson(route('api.comments.vote', $comment), ['vote_type' => 'upvote'])
            ->assertOk()
            ->assertJson(['success' => true, 'score' => 1, 'user_vote' => 'upvote']);

        $this->actingAs($voter)
            ->postJson(route('api.comments.vote', $comment), ['vote_type' => 'downvote'])
            ->assertOk()
            ->assertJson(['success' => true, 'score' => -1, 'user_vote' => 'downvote']);
    }

    public function test_non_admin_cannot_access_admin_routes(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)->get(route('admin.index'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.reports.index'))->assertForbidden();
        $this->actingAs($user)->get('/admin/roles')->assertNotFound();
        $this->actingAs($user)->postJson("/admin/users/{$other->id}/role", ['role' => 'admin'])->assertNotFound();
        $this->actingAs($user)->postJson(route('admin.users.toggle-block', $other))->assertForbidden();
    }

    public function test_admin_login_redirects_to_admin_dashboard_and_renders_all_tabs(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->post(route('login'), [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertRedirect(route('admin.dashboard', absolute: false));

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Dashboard Admin')
            ->assertSee('Kewenangan Admin')
            ->assertSee('Aktivitas 7 hari terakhir')
            ->assertDontSee('Hak Akses');

        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()->assertSee('Cari pengguna')->assertDontSee('Hak Akses');
        $this->actingAs($admin)->get(route('admin.communities.index'))->assertOk()->assertSee('Komunitas');
        $this->actingAs($admin)->get(route('admin.reports.index'))->assertOk()->assertSee('Laporan');
        $this->actingAs($admin)->get(route('admin.reports.index', ['tab' => 'logs']))->assertOk()->assertSee('Riwayat Moderasi');
        $this->actingAs($admin)->get('/admin/roles')->assertNotFound();
    }

    public function test_admin_can_block_with_reason_hide_posts_restore_and_blocked_user_cannot_login(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'user']);

        $post = Post::create([
            'user_id' => $user->id,
            'title' => 'Postingan Pelanggaran',
            'content' => 'Spam konten.',
            'status' => 'published',
        ]);

        $this->actingAs($admin)
            ->postJson(route('admin.users.toggle-block', $user), [
                'reason' => 'Menyebarkan spam',
                'hide_posts' => true,
            ])
            ->assertOk()
            ->assertJson(['success' => true, 'is_blocked' => true, 'posts_hidden' => true]);

        $this->assertSame('Menyebarkan spam', $user->fresh()->blocked_reason);

        $this->actingAs($admin)->get(route('dashboard'))->assertDontSee($post->title);

        $this->post('/logout');

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();

        $this->actingAs($admin)
            ->postJson(route('admin.users.toggle-block', $user))
            ->assertOk()
            ->assertJson(['success' => true, 'is_blocked' => false, 'posts_hidden' => false]);

        $this->actingAs($admin)->get(route('dashboard'))->assertSee($post->title);
    }

    public function test_role_promotion_endpoints_are_removed_and_make_admin_cli_works_securely(): void
    {
        $this->post(route('register'), [
            'name' => 'Pendaftar Biasa',
            'email' => 'pendaftar@cohub.test',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'role' => 'admin',
        ])->assertRedirect();

        $registered = User::where('email', 'pendaftar@cohub.test')->firstOrFail();
        $this->assertSame('user', $registered->role);

        $this->actingAs($registered)->patch(route('profile.update'), [
            'name' => 'Pendaftar Biasa',
            'username' => $registered->username,
            'email' => 'pendaftar@cohub.test',
            'role' => 'admin',
        ])->assertRedirect();

        $this->assertSame('user', $registered->fresh()->role);

        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'user']);
        $blockedUser = User::factory()->create(['role' => 'user', 'is_blocked' => true]);

        $this->actingAs($admin)->get('/admin/roles')->assertNotFound();
        $this->actingAs($admin)->postJson("/admin/users/{$user->id}/role", ['role' => 'admin'])->assertNotFound();

        $this->artisan('make:admin', [
            '--name' => 'Admin CLI',
            '--email' => 'cliadmin@cohub.test',
            '--password' => 'SecretPass123!',
        ])->assertExitCode(0);

        $cliAdmin = User::where('email', 'cliadmin@cohub.test')->first();
        $this->assertNotNull($cliAdmin);
        $this->assertSame('admin', $cliAdmin->role);
        $this->assertNotEmpty($cliAdmin->username);

        $this->artisan('make:admin', [
            '--email' => $user->email,
        ])->assertExitCode(1);

        $this->assertSame('user', $user->fresh()->role);

        $this->artisan('make:admin', [
            '--email' => $blockedUser->email,
        ])->assertExitCode(1);

        $this->assertSame('user', $blockedUser->fresh()->role);
    }

    public function test_admin_can_close_reopen_and_delete_community_and_closed_blocks_posts_and_comments(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create(['role' => 'user']);
        $community = $this->createCommunity($member, 'diskusi-uji');

        $post = Post::create([
            'user_id' => $member->id,
            'community_id' => $community->id,
            'title' => 'Post Sebelum Tutup',
            'content' => 'Konten awal.',
        ]);

        $this->actingAs($admin)
            ->postJson(route('admin.communities.toggle-close', $community))
            ->assertOk()
            ->assertJson(['success' => true, 'is_closed' => true]);

        $this->actingAs($member)->post(route('posts.store'), [
            'community_id' => $community->id,
            'title' => 'Post Setelah Tutup',
            'content' => 'Tidak boleh.',
        ])->assertSessionHasErrors('community_id');

        $this->actingAs($member)->postJson(route('comments.store', $post), [
            'content' => 'Komentar saat ditutup.',
        ])->assertStatus(403);

        $this->actingAs($admin)
            ->postJson(route('admin.communities.toggle-close', $community))
            ->assertOk()
            ->assertJson(['success' => true, 'is_closed' => false]);

        $this->actingAs($admin)
            ->deleteJson(route('admin.communities.destroy', $community))
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseMissing('communities', ['id' => $community->id]);
    }

    public function test_reports_can_be_created_reviewed_and_deleted_by_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $reporter = User::factory()->create();
        $author = User::factory()->create();
        $community = $this->createCommunity($author, 'komunitas-lapor');

        $post = Post::create([
            'user_id' => $author->id,
            'community_id' => $community->id,
            'title' => 'Postingan Spam',
            'content' => 'Konten spam.',
            'status' => 'published',
        ]);

        $this->actingAs($reporter)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'post',
                'reportable_id' => $post->id,
                'reason' => 'Spam promosi',
            ])
            ->assertCreated()
            ->assertJson(['success' => true]);

        $report = Report::firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.reports.index'))
            ->assertOk()
            ->assertSee('Postingan Spam');

        $this->actingAs($admin)
            ->postJson(route('admin.reports.review', $report), ['status' => 'reviewed'])
            ->assertOk()
            ->assertJson(['success' => true, 'status' => 'reviewed']);

        $this->actingAs($admin)
            ->deleteJson(route('admin.reports.destroy', $report), ['delete_target' => true])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseMissing('reports', ['id' => $report->id]);
        $this->assertDatabaseMissing('posts', ['id' => $post->id]);
    }

    public function test_users_can_report_all_four_target_types_and_see_report_buttons(): void
    {
        $reporter = User::factory()->create(['username' => 'pelapor_uji']);
        $author = User::factory()->create(['username' => 'terlapor_uji']);
        $community = $this->createCommunity($author, 'komunitas-target');

        $post = Post::create([
            'user_id' => $author->id,
            'community_id' => $community->id,
            'title' => 'Postingan Dilaporkan',
            'content' => 'Konten uji pelaporan.',
            'status' => 'published',
        ]);

        $comment = Comment::create([
            'post_id' => $post->id,
            'user_id' => $author->id,
            'content' => 'Komentar kasar uji coba',
        ]);

        $this->actingAs($reporter)
            ->get(route('posts.show', $post))
            ->assertOk()
            ->assertSee('open-report', false);

        $this->actingAs($reporter)
            ->get(route('profile.show', ['user' => $author->username]))
            ->assertOk()
            ->assertSee('Laporkan pengguna');

        $this->actingAs($reporter)
            ->get(route('communities.show', $community->name))
            ->assertOk()
            ->assertSee('open-report', false);

        foreach ([
            ['reportable_type' => 'post', 'reportable_id' => $post->id, 'reason' => 'Spam promosi postingan'],
            ['reportable_type' => 'comment', 'reportable_id' => $comment->id, 'reason' => 'Komentar mengandung ujaran kebencian'],
            ['reportable_type' => 'user', 'reportable_id' => $author->id, 'reason' => 'Akun menyebarkan spam berulang'],
            ['reportable_type' => 'community', 'reportable_id' => $community->id, 'reason' => 'Komunitas melanggar aturan'],
        ] as $payload) {
            $this->actingAs($reporter)
                ->postJson(route('reports.store'), $payload)
                ->assertCreated()
                ->assertJson(['success' => true]);
        }

        $this->assertSame(4, Report::where('reporter_id', $reporter->id)->where('status', 'new')->count());
    }

    public function test_report_submission_rejects_self_report_missing_target_and_duplicate_active_report(): void
    {
        $reporter = User::factory()->create();
        $author = User::factory()->create();
        $community = $this->createCommunity($author, 'komunitas-validasi');

        $post = Post::create([
            'user_id' => $author->id,
            'community_id' => $community->id,
            'title' => 'Postingan Validasi',
            'content' => 'Konten validasi.',
            'status' => 'published',
        ]);

        $comment = Comment::create([
            'post_id' => $post->id,
            'user_id' => $author->id,
            'content' => 'Komentar aktif validasi',
        ]);

        $deletedComment = Comment::create([
            'post_id' => $post->id,
            'user_id' => $author->id,
            'content' => '',
        ]);
        $deletedComment->deleted_at = now();
        $deletedComment->save();

        $this->actingAs($reporter)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'post',
                'reportable_id' => 999999,
                'reason' => 'Target tidak ada',
            ])
            ->assertStatus(404);

        $this->actingAs($reporter)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'comment',
                'reportable_id' => $deletedComment->id,
                'reason' => 'Komentar sudah terhapus',
            ])
            ->assertStatus(422);

        foreach ([
            ['reportable_type' => 'post', 'reportable_id' => $post->id, 'reason' => 'Laporkan postingan sendiri'],
            ['reportable_type' => 'comment', 'reportable_id' => $comment->id, 'reason' => 'Laporkan komentar sendiri'],
            ['reportable_type' => 'user', 'reportable_id' => $author->id, 'reason' => 'Laporkan profil sendiri'],
            ['reportable_type' => 'community', 'reportable_id' => $community->id, 'reason' => 'Laporkan komunitas sendiri'],
        ] as $selfPayload) {
            $this->actingAs($author)
                ->postJson(route('reports.store'), $selfPayload)
                ->assertStatus(422);
        }

        $this->actingAs($reporter)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'post',
                'reportable_id' => $post->id,
                'reason' => 'Laporan pertama valid',
            ])
            ->assertCreated();

        $this->actingAs($reporter)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'post',
                'reportable_id' => $post->id,
                'reason' => 'Laporan ganda saat masih aktif',
            ])
            ->assertStatus(422);

        Report::firstOrFail()->update(['status' => 'resolved']);

        $this->actingAs($reporter)
            ->postJson(route('reports.store'), [
                'reportable_type' => 'post',
                'reportable_id' => $post->id,
                'reason' => 'Laporan ulang setelah selesai',
            ])
            ->assertCreated();
    }

    public function test_admin_reports_page_displays_full_details_filters_and_dismiss_action(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $reporter = User::factory()->create(['name' => 'Rina Pelapor', 'username' => 'rina_p']);
        $author = User::factory()->create(['name' => 'Doni Terlapor', 'username' => 'doni_t']);
        $community = $this->createCommunity($author, 'komunitas-filter');

        $post = Post::create([
            'user_id' => $author->id,
            'community_id' => $community->id,
            'title' => 'Postingan Terfilter',
            'content' => 'Isi postingan.',
            'status' => 'published',
        ]);

        $comment = Comment::create([
            'post_id' => $post->id,
            'user_id' => $author->id,
            'content' => 'Komentar melanggar aturan',
        ]);

        $postReport = Report::create([
            'reporter_id' => $reporter->id,
            'reportable_type' => 'post',
            'reportable_id' => $post->id,
            'reason' => 'Alasan spam tautan eksternal',
            'status' => 'new',
        ]);

        $commentReport = Report::create([
            'reporter_id' => $reporter->id,
            'reportable_type' => 'comment',
            'reportable_id' => $comment->id,
            'reason' => 'Alasan komentar kasar',
            'status' => 'resolved',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.reports.index'))
            ->assertOk()
            ->assertSee('Postingan Terfilter')
            ->assertSee('Alasan spam tautan eksternal')
            ->assertSee('Rina Pelapor')
            ->assertSee($postReport->created_at->format('d M Y, H:i'));

        $this->actingAs($admin)
            ->get(route('admin.reports.index', ['status' => 'resolved', 'type' => 'comment']))
            ->assertOk()
            ->assertSee('Alasan komentar kasar')
            ->assertDontSee('Alasan spam tautan eksternal');

        $this->actingAs($admin)
            ->postJson(route('admin.reports.review', $postReport), ['status' => 'dismissed'])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'status' => 'dismissed',
                'status_label' => 'Diabaikan',
            ]);

        $this->assertSame('dismissed', $postReport->fresh()->status);
        $this->assertSame($commentReport->id, Report::where('status', 'resolved')->first()?->id);
    }

    public function test_admin_reports_page_groups_reports_by_target_and_supports_search_sort_and_batch_actions(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $author = User::factory()->create(['name' => 'Target Author', 'username' => 'target_u']);
        $reporterOne = User::factory()->create(['name' => 'Pelapor Pertama', 'username' => 'p_satu']);
        $reporterTwo = User::factory()->create(['name' => 'Pelapor Kedua', 'username' => 'p_dua']);
        $community = $this->createCommunity($author, 'komunitas-ramai');

        $post = Post::create([
            'user_id' => $author->id,
            'community_id' => $community->id,
            'title' => 'Postingan Spam Massal',
            'content' => 'Konten bermasalah.',
            'status' => 'published',
        ]);

        $otherPost = Post::create([
            'user_id' => $author->id,
            'community_id' => $community->id,
            'title' => 'Postingan Tunggal',
            'content' => 'Konten lain.',
            'status' => 'published',
        ]);

        $r1 = Report::create([
            'reporter_id' => $reporterOne->id,
            'reportable_type' => 'post',
            'reportable_id' => $post->id,
            'reason' => 'Tautan penipuan',
            'status' => 'new',
        ]);

        $r2 = Report::create([
            'reporter_id' => $reporterTwo->id,
            'reportable_type' => 'post',
            'reportable_id' => $post->id,
            'reason' => 'Spam promosi berulang',
            'status' => 'new',
        ]);

        $r3 = Report::create([
            'reporter_id' => $reporterOne->id,
            'reportable_type' => 'post',
            'reportable_id' => $otherPost->id,
            'reason' => 'Judul menyesatkan',
            'status' => 'resolved',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.reports.index', ['sort' => 'most_reported']));

        $response->assertOk()
            ->assertSee('Postingan Spam Massal')
            ->assertSee('2 laporan')
            ->assertSeeInOrder(['Postingan Spam Massal', 'Postingan Tunggal']);

        $this->actingAs($admin)
            ->get(route('admin.reports.index', ['search' => 'Pelapor Kedua']))
            ->assertOk()
            ->assertSee('Postingan Spam Massal')
            ->assertDontSee('Postingan Tunggal');

        $this->actingAs($admin)
            ->postJson(route('admin.reports.review', $r2), [
                'status' => 'resolved',
                'apply_to_group' => true,
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'status' => 'resolved',
                'updated_count' => 2,
            ]);

        $this->assertSame('resolved', $r1->fresh()->status);
        $this->assertSame('resolved', $r2->fresh()->status);

        $this->actingAs($admin)
            ->deleteJson(route('admin.reports.destroy', $r2), [
                'apply_to_group' => true,
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'deleted_count' => 2,
            ]);

        $this->assertDatabaseMissing('reports', ['id' => $r1->id]);
        $this->assertDatabaseMissing('reports', ['id' => $r2->id]);
        $this->assertDatabaseHas('reports', ['id' => $r3->id]);
    }

    public function test_app_and_admin_pages_do_not_crash_when_new_admin_schema_is_missing(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create(['role' => 'user', 'username' => 'memberaman']);
        $community = $this->createCommunity($member, 'komunitas-aman');

        $safePost = Post::create([
            'user_id' => $member->id,
            'community_id' => $community->id,
            'title' => 'Postingan Aman',
            'content' => 'Tetap aman walau migrasi admin belum dijalankan.',
            'status' => 'published',
        ]);

        Schema::dropIfExists('post_images');
        Schema::dropIfExists('moderation_logs');
        Schema::dropIfExists('reports');
        Schema::table('communities', function (Blueprint $table) {
            $table->dropColumn('is_closed');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['blocked_reason', 'posts_hidden', 'is_blocked']);
        });
        SafeSchema::flush();

        $this->actingAs($member)->get('/')->assertOk();
        $this->actingAs($member)->get(route('dashboard'))->assertOk();
        $this->actingAs($member)->get(route('posts.show', $safePost))->assertOk();
        $this->actingAs($member)->get(route('posts.edit', $safePost))->assertOk();
        $this->actingAs($member)->get(route('posts.drafts'))->assertOk();
        $this->actingAs($member)->get(route('saved.index'))->assertOk();
        $this->actingAs($member)->get(route('notifications.index'))->assertOk();
        $this->actingAs($member)->get(route('profile.show', $member->username))->assertOk();
        $this->actingAs($member)->get(route('search.index', ['q' => 'Aman']))->assertOk();
        $this->actingAs($member)->get(route('communities.index'))->assertOk();
        $this->actingAs($member)->get(route('communities.show', $community->name))->assertOk();

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.communities.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.reports.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.reports.index', ['tab' => 'logs']))->assertOk();
    }

    public function test_admin_dashboard_7_day_activity_chart_shows_accurate_range_and_live_data(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create(['role' => 'user']);
        $community = $this->createCommunity($member, 'komunitas-grafik');

        $tz = config('app.timezone', 'UTC');
        $todayStart = now($tz)->startOfDay();
        $expectedRange = $todayStart->copy()->subDays(6)->format('d M Y') . ' - ' . $todayStart->format('d M Y');

        $emptyResponse = $this->actingAs($admin)->get(route('admin.dashboard'));
        $emptyResponse->assertOk()
            ->assertSee('0 postingan')
            ->assertSee('0 komentar')
            ->assertSee('Hari ini')
            ->assertSee('Belum ada aktivitas postingan atau komentar dalam 7 hari terakhir.');

        $emptySeries = $emptyResponse->viewData('activityData');
        $emptySummary = $emptyResponse->viewData('activitySummary');
        $this->assertCount(7, $emptySeries);
        $this->assertTrue($emptySeries[6]['is_today']);
        $this->assertSame(0, $emptySeries[6]['total']);
        $this->assertSame(0, $emptySummary['total_7d']);
        $this->assertSame($expectedRange, $emptySummary['range_label']);
        $this->assertNull($emptyResponse->viewData('peakIndex'));

        $todayPost1 = Post::create([
            'user_id' => $member->id,
            'community_id' => $community->id,
            'title' => 'Postingan Hari Ini 1',
            'content' => 'Konten pertama hari ini.',
            'status' => 'published',
        ]);
        $todayPost1->forceFill([
            'created_at' => $todayStart->copy()->addHour()->utc(),
            'updated_at' => $todayStart->copy()->addHour()->utc(),
        ])->save();

        $todayPost2 = Post::create([
            'user_id' => $member->id,
            'community_id' => $community->id,
            'title' => 'Postingan Hari Ini 2',
            'content' => 'Konten kedua hari ini.',
            'status' => 'published',
        ]);
        $todayPost2->forceFill([
            'created_at' => $todayStart->copy()->addHours(2)->utc(),
            'updated_at' => $todayStart->copy()->addHours(2)->utc(),
        ])->save();

        $threeDaysAgoPost = Post::create([
            'user_id' => $member->id,
            'community_id' => $community->id,
            'title' => 'Postingan Tiga Hari Lalu',
            'content' => 'Konten tiga hari lalu.',
            'status' => 'published',
        ]);
        $threeDaysAgoPost->forceFill([
            'created_at' => $todayStart->copy()->subDays(3)->addHours(4)->utc(),
            'updated_at' => $todayStart->copy()->subDays(3)->addHours(4)->utc(),
        ])->save();

        $oldPost = Post::create([
            'user_id' => $member->id,
            'community_id' => $community->id,
            'title' => 'Postingan Lama',
            'content' => 'Di luar jendela 7 hari.',
            'status' => 'published',
        ]);
        $oldPost->forceFill([
            'created_at' => $todayStart->copy()->subDays(10)->utc(),
            'updated_at' => $todayStart->copy()->subDays(10)->utc(),
        ])->save();

        $activeComment = \App\Models\Comment::create([
            'post_id' => $todayPost1->id,
            'user_id' => $member->id,
            'content' => 'Komentar aktif hari ini.',
        ]);
        $activeComment->forceFill([
            'created_at' => $todayStart->copy()->addHours(3)->utc(),
            'updated_at' => $todayStart->copy()->addHours(3)->utc(),
        ])->save();

        $deletedComment = \App\Models\Comment::create([
            'post_id' => $todayPost1->id,
            'user_id' => $member->id,
            'content' => 'Komentar yang dihapus.',
        ]);
        $deletedComment->forceFill([
            'created_at' => $todayStart->copy()->addHours(3)->utc(),
            'deleted_at' => now(),
        ])->save();

        $liveResponse = $this->actingAs($admin)->get(route('admin.dashboard'));
        $liveResponse->assertOk()
            ->assertSee('3 postingan')
            ->assertSee('1 komentar')
            ->assertSee('+2 hari ini')
            ->assertDontSee('Belum ada aktivitas postingan atau komentar dalam 7 hari terakhir.');

        $series = $liveResponse->viewData('activityData');
        $summary = $liveResponse->viewData('activitySummary');
        $stats = $liveResponse->viewData('stats');

        $this->assertSame(1, $series[3]['posts']);
        $this->assertSame(0, $series[3]['comments']);
        $this->assertSame(2, $series[6]['posts']);
        $this->assertSame(1, $series[6]['comments']);
        $this->assertSame(3, $series[6]['total']);
        $this->assertSame(3, $summary['posts_7d']);
        $this->assertSame(1, $summary['comments_7d']);
        $this->assertSame(4, $summary['total_7d']);
        $this->assertSame(6, $liveResponse->viewData('peakIndex'));
        $this->assertSame(2, $stats['posts_today']);
        $this->assertSame(1, $stats['total_comments']);
    }
}
