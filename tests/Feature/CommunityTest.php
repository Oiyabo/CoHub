<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Community;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommunityTest extends TestCase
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
    }

    public function test_user_can_create_public_and_private_community(): void
    {
        $user = User::factory()->create();

        // 1. Publik
        $this->actingAs($user)->post(route('communities.store'), [
            'name' => 'komunitas-publik',
            'description' => 'Komunitas publik',
            'category' => 'Kampus',
            'is_private' => 0,
        ])->assertRedirect(route('communities.show', 'komunitas-publik'));

        $publicComm = Community::where('name', 'komunitas-publik')->first();
        $this->assertNotNull($publicComm);
        $this->assertFalse($publicComm->is_private);

        // 2. Privat
        $this->actingAs($user)->post(route('communities.store'), [
            'name' => 'komunitas-privat',
            'description' => 'Komunitas privat',
            'category' => 'Kampus',
            'is_private' => 1,
        ])->assertRedirect(route('communities.show', 'komunitas-privat'));

        $privateComm = Community::where('name', 'komunitas-privat')->first();
        $this->assertNotNull($privateComm);
        $this->assertTrue($privateComm->is_private);
    }

    public function test_guest_can_view_public_community_content(): void
    {
        $creator = User::factory()->create();
        $comm = Community::create([
            'name' => 'publik-open',
            'created_by' => $creator->id,
            'is_private' => false,
        ]);

        $response = $this->get(route('communities.show', $comm->name));
        $response->assertOk();
        $response->assertViewHas('canViewContent', true);
    }

    public function test_guest_and_non_member_see_locked_content_for_private_community(): void
    {
        $creator = User::factory()->create();
        $comm = Community::create([
            'name' => 'privat-rahasia',
            'created_by' => $creator->id,
            'is_private' => true,
        ]);

        // Guest
        $resGuest = $this->get(route('communities.show', $comm->name));
        $resGuest->assertOk();
        $resGuest->assertViewHas('canViewContent', false);
        $resGuest->assertSee('Komunitas Ini Bersifat Privat');

        // Non-member
        $nonMember = User::factory()->create();
        $resUser = $this->actingAs($nonMember)->get(route('communities.show', $comm->name));
        $resUser->assertOk();
        $resUser->assertViewHas('canViewContent', false);
        $resUser->assertSee('Komunitas Ini Bersifat Privat');
    }

    public function test_member_and_admin_can_view_private_community_content(): void
    {
        $creator = User::factory()->create();
        $comm = Community::create([
            'name' => 'privat-member',
            'created_by' => $creator->id,
            'is_private' => true,
        ]);

        $member = User::factory()->create();
        $comm->members()->attach($member->id, ['role' => 'member']);

        // Member
        $resMember = $this->actingAs($member)->get(route('communities.show', $comm->name));
        $resMember->assertOk();
        $resMember->assertViewHas('canViewContent', true);

        // Global Admin
        $admin = User::factory()->create(['role' => 'admin']);
        $resAdmin = $this->actingAs($admin)->get(route('communities.show', $comm->name));
        $resAdmin->assertOk();
        $resAdmin->assertViewHas('canViewContent', true);
    }

    public function test_post_in_private_community_cannot_be_viewed_by_non_member(): void
    {
        $creator = User::factory()->create();
        $comm = Community::create([
            'name' => 'privat-post-comm',
            'created_by' => $creator->id,
            'is_private' => true,
        ]);

        $post = Post::create([
            'user_id' => $creator->id,
            'community_id' => $comm->id,
            'title' => 'Post Rahasia',
            'content' => 'Isi rahasia',
            'status' => 'published',
        ]);

        // Non-member gets 403
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get(route('posts.show', $post))->assertForbidden();

        // Member can view
        $member = User::factory()->create();
        $comm->members()->attach($member->id, ['role' => 'member']);
        $this->actingAs($member)->get(route('posts.show', $post))->assertOk();
    }

    public function test_creator_can_update_community_privacy(): void
    {
        $creator = User::factory()->create();
        $comm = Community::create([
            'name' => 'comm-update-privacy',
            'created_by' => $creator->id,
            'is_private' => false,
        ]);

        $this->actingAs($creator)->put(route('communities.update', $comm->name), [
            'name' => 'comm-update-privacy',
            'description' => 'Updated desc',
            'category' => 'Kampus',
            'is_private' => 1,
        ])->assertRedirect(route('communities.show', $comm->name));

        $this->assertTrue($comm->fresh()->is_private);
    }

    public function test_creator_can_update_community_with_rules_and_moderators_together(): void
    {
        $creator = User::factory()->create();
        $comm = Community::create([
            'name' => 'comm-multi-update',
            'created_by' => $creator->id,
            'is_private' => false,
        ]);
        $comm->members()->attach($creator->id, ['role' => 'admin']);

        $modUser = User::factory()->create();
        $comm->members()->attach($modUser->id, ['role' => 'member']);
        $outsider = User::factory()->create();

        $rules = [
            ['id' => '1', 'title' => 'Aturan Pertama', 'description' => 'Jangan berisik'],
            ['id' => '2', 'title' => 'Aturan Kedua', 'description' => 'Tetap sopan'],
        ];

        // Non-member tidak boleh langsung dijadikan moderator lewat update()
        $this->actingAs($creator)->from(route('communities.edit', $comm->name))
            ->put(route('communities.update', $comm->name), [
                'name' => 'comm-multi-update',
                'description' => 'Deskripsi baru',
                'category' => 'Teknologi',
                'is_private' => 0,
                'rules' => json_encode($rules),
                'moderators' => [$outsider->id],
            ])
            ->assertRedirect(route('communities.edit', $comm->name))
            ->assertSessionHasErrors('moderators');

        $this->assertFalse($comm->fresh()->isModerator($outsider));

        $response = $this->actingAs($creator)->put(route('communities.update', $comm->name), [
            'name' => 'comm-multi-update',
            'description' => 'Deskripsi baru',
            'category' => 'Teknologi',
            'is_private' => 0,
            'content' => 'Tentang komunitas kami',
            'rules' => json_encode($rules),
            'moderators' => [$modUser->id],
        ]);

        $response->assertRedirect(route('communities.show', 'comm-multi-update'));

        $commFresh = $comm->fresh();
        $this->assertCount(2, $commFresh->rules);
        $this->assertEquals('Aturan Pertama', $commFresh->rules[0]['title']);
        $this->assertEquals('Tentang komunitas kami', $commFresh->about['content']);
        $this->assertTrue($commFresh->isModerator($modUser));
    }

    public function test_lookup_moderator_endpoint(): void
    {
        $creator = User::factory()->create();
        $comm = Community::create([
            'name' => 'comm-lookup-test',
            'created_by' => $creator->id,
            'is_private' => false,
        ]);
        $targetUser = User::factory()->create([
            'email' => 'target@example.com',
            'username' => 'target_member',
        ]);
        $outsider = User::factory()->create([
            'email' => 'outsider@example.com',
            'username' => 'outsider_user',
        ]);
        $blockedMember = User::factory()->create([
            'email' => 'blocked@example.com',
            'is_blocked' => true,
        ]);

        // Belum jadi member -> ditolak 422
        $this->actingAs($creator)->postJson(route('communities.moderators.lookup', $comm->name), [
            'email' => 'target@example.com',
        ])->assertStatus(422);

        $comm->members()->attach($targetUser->id, ['role' => 'member']);
        $comm->members()->attach($blockedMember->id, ['role' => 'member']);

        // Member terblokir -> ditolak 422
        $this->actingAs($creator)->postJson(route('communities.moderators.lookup', $comm->name), [
            'email' => 'blocked@example.com',
        ])->assertStatus(422);

        // Lookup member via email
        $resEmail = $this->actingAs($creator)->postJson(route('communities.moderators.lookup', $comm->name), [
            'email' => 'target@example.com',
        ]);
        $resEmail->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('user.email', 'target@example.com');

        // Lookup member via username
        $resUsername = $this->actingAs($creator)->postJson(route('communities.moderators.lookup', $comm->name), [
            'query' => '@target_member',
        ]);
        $resUsername->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('user.username', 'target_member');

        // Non-member lookup via username -> ditolak 422
        $this->actingAs($creator)->postJson(route('communities.moderators.lookup', $comm->name), [
            'query' => $outsider->username,
        ])->assertStatus(422);
    }

    public function test_private_community_is_hidden_from_public_list_and_sidebar_for_guests_and_non_members(): void
    {
        $creator = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);

        $publicComm = Community::create([
            'name' => 'komunitas-terbuka',
            'description' => 'Terbuka untuk semua',
            'created_by' => $creator->id,
            'is_private' => false,
        ]);

        $privateComm = Community::create([
            'name' => 'komunitas-rahasia-m08',
            'description' => 'Khusus anggota',
            'created_by' => $creator->id,
            'is_private' => true,
        ]);
        $privateComm->members()->attach($creator->id, ['role' => 'admin']);
        $privateComm->members()->attach($member->id, ['role' => 'member']);

        // Guest: tidak melihat komunitas privat di /communities maupun sidebar beranda
        $this->get(route('communities.index'))
            ->assertOk()
            ->assertSee('c/' . $publicComm->name)
            ->assertDontSee('c/' . $privateComm->name);

        $this->get('/')
            ->assertOk()
            ->assertSee('c/' . $publicComm->name)
            ->assertDontSee('c/' . $privateComm->name);

        // Non-member: juga tidak melihat komunitas privat di /communities, /explore, dan sidebar /dashboard
        $this->actingAs($outsider)->get(route('communities.index'))
            ->assertOk()
            ->assertSee('c/' . $publicComm->name)
            ->assertDontSee('c/' . $privateComm->name);

        $this->actingAs($outsider)->get(route('communities.explore'))
            ->assertOk()
            ->assertDontSee('c/' . $privateComm->name);

        $this->actingAs($outsider)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('c/' . $privateComm->name);

        // Member, Creator, dan Admin: tetap melihat komunitas privat
        $this->actingAs($member)->get(route('communities.index'))
            ->assertOk()
            ->assertSee('c/' . $privateComm->name);

        $this->actingAs($creator)->get(route('communities.index'))
            ->assertOk()
            ->assertSee('c/' . $privateComm->name);

        $this->actingAs($admin)->get(route('communities.index'))
            ->assertOk()
            ->assertSee('c/' . $privateComm->name);
    }

    public function test_private_community_detail_hides_members_moderators_and_rules_from_non_members(): void
    {
        $creator = User::factory()->create(['name' => 'Pembuat Rahasia']);
        $member = User::factory()->create(['name' => 'Anggota Rahasia']);
        $outsider = User::factory()->create();

        $comm = Community::create([
            'name' => 'privat-terkunci',
            'description' => 'Deskripsi privat',
            'created_by' => $creator->id,
            'is_private' => true,
            'rules' => [['id' => '1', 'title' => 'Aturan Rahasia Komunitas']],
            'about' => ['content' => 'Cerita internal privat'],
        ]);
        $comm->members()->attach($creator->id, ['role' => 'admin']);
        $comm->members()->attach($member->id, ['role' => 'member']);

        $resOutsider = $this->actingAs($outsider)->get(route('communities.show', $comm->name));
        $resOutsider->assertOk()
            ->assertViewHas('canViewContent', false)
            ->assertSee('Komunitas Ini Bersifat Privat')
            ->assertDontSee('Pembuat Rahasia')
            ->assertDontSee('Anggota Rahasia')
            ->assertDontSee('Aturan Rahasia Komunitas')
            ->assertDontSee('Cerita internal privat');

        $resMember = $this->actingAs($member)->get(route('communities.show', $comm->name));
        $resMember->assertOk()
            ->assertViewHas('canViewContent', true)
            ->assertSee('Pembuat Rahasia')
            ->assertSee('Anggota Rahasia')
            ->assertSee('Aturan Rahasia Komunitas')
            ->assertSee('Cerita internal privat');
    }

    public function test_non_member_cannot_interact_with_private_community_posts_or_join_directly(): void
    {
        $creator = User::factory()->create();
        $outsider = User::factory()->create();

        $comm = Community::create([
            'name' => 'privat-interaksi',
            'created_by' => $creator->id,
            'is_private' => true,
        ]);
        $comm->members()->attach($creator->id, ['role' => 'admin']);

        $post = Post::create([
            'user_id' => $creator->id,
            'community_id' => $comm->id,
            'title' => 'Post Privat',
            'content' => 'Konten privat',
            'status' => 'published',
        ]);

        $comment = Comment::create([
            'user_id' => $creator->id,
            'post_id' => $post->id,
            'content' => 'Komentar privat',
        ]);

        // Tidak boleh join langsung
        $this->actingAs($outsider)->post(route('communities.join', $comm->name))
            ->assertSessionHas('error');
        $this->assertFalse($comm->isMember($outsider));

        // Tidak boleh baca komentar, tambah komentar, balas, vote, atau simpan post privat
        $this->actingAs($outsider)->getJson(route('comments.index', $post))->assertForbidden();
        $this->actingAs($outsider)->postJson(route('comments.store', $post), ['content' => 'Nyusup'])->assertForbidden();
        $this->actingAs($outsider)->postJson(route('comments.reply', $comment), ['content' => 'Nyusup'])->assertForbidden();
        $this->actingAs($outsider)->postJson(route('api.posts.vote', $post), ['vote_type' => 'upvote'])->assertForbidden();
        $this->actingAs($outsider)->postJson(route('api.comments.vote', $comment), ['vote_type' => 'upvote'])->assertForbidden();
        $this->actingAs($outsider)->post(route('saved.store', $post))->assertForbidden();
    }

    public function test_private_community_posts_and_membership_are_hidden_on_public_profile(): void
    {
        $creator = User::factory()->create(['username' => 'creator_privat']);
        $member = User::factory()->create(['username' => 'member_privat']);
        $outsider = User::factory()->create(['username' => 'outsider_user']);

        $privateComm = Community::create([
            'name' => 'privat-profil',
            'created_by' => $creator->id,
            'is_private' => true,
        ]);
        $privateComm->members()->attach($creator->id, ['role' => 'admin']);
        $privateComm->members()->attach($member->id, ['role' => 'member']);

        $privatePost = Post::create([
            'user_id' => $creator->id,
            'community_id' => $privateComm->id,
            'title' => 'Judul Postingan Privat di Profil',
            'content' => 'Isi rahasia',
            'status' => 'published',
        ]);

        // Guest & non-member tidak melihat postingan maupun komunitas privat di profil creator
        $this->get(route('profile.show', ['user' => $creator->username, 'tab' => 'posts']))
            ->assertOk()
            ->assertDontSee($privatePost->title);

        $this->actingAs($outsider)->get(route('profile.show', ['user' => $creator->username, 'tab' => 'communities']))
            ->assertOk()
            ->assertDontSee('c/' . $privateComm->name);

        // Sesama anggota tetap bisa melihat
        $this->actingAs($member)->get(route('profile.show', ['user' => $creator->username, 'tab' => 'posts']))
            ->assertOk()
            ->assertSee($privatePost->title);

        $this->actingAs($member)->get(route('profile.show', ['user' => $creator->username, 'tab' => 'communities']))
            ->assertOk()
            ->assertSee('c/' . $privateComm->name);
    }

    public function test_member_and_non_member_cannot_access_community_management_routes(): void
    {
        $creator = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();

        $comm = Community::create([
            'name' => 'role-boundary-comm',
            'description' => 'Uji batas peran',
            'category' => 'Teknologi',
            'created_by' => $creator->id,
        ]);
        $comm->members()->attach($creator->id, ['role' => 'admin']);
        $comm->members()->attach($member->id, ['role' => 'member']);

        foreach ([$member, $outsider] as $actor) {
            $this->actingAs($actor)->get(route('communities.edit', $comm->name))->assertForbidden();
            $this->actingAs($actor)->put(route('communities.update', $comm->name), [
                'name' => $comm->name,
                'category' => 'Teknologi',
            ])->assertForbidden();
            $this->actingAs($actor)->put(route('communities.about.update', $comm->name), [
                'content' => 'Dibajak',
            ])->assertForbidden();
            $this->actingAs($actor)->put(route('communities.rules.sync', $comm->name), [
                'rules' => json_encode([['id' => '1', 'text' => 'Aturan palsu']]),
            ])->assertForbidden();
            $this->actingAs($actor)->postJson(route('communities.rules.add', $comm->name), [
                'title' => 'Aturan palsu',
            ])->assertForbidden();
            $this->actingAs($actor)->postJson(route('communities.rules.reset-default', $comm->name))->assertForbidden();
            $this->actingAs($actor)->get(route('communities.moderators.index', $comm->name))->assertForbidden();
            $this->actingAs($actor)->postJson(route('communities.moderators.lookup', $comm->name), [
                'email' => $member->email,
            ])->assertForbidden();
            $this->actingAs($actor)->postJson(route('communities.moderators.add', $comm->name), [
                'email' => $member->email,
            ])->assertForbidden();
            $this->actingAs($actor)->deleteJson(route('communities.moderators.remove', [$comm->name, $member->id]))->assertForbidden();
            $this->actingAs($actor)->delete(route('communities.destroy', $comm->name))->assertForbidden();
        }
    }

    public function test_moderator_can_manage_rules_and_about_only_in_own_community_and_cannot_update_delete_or_manage_moderators(): void
    {
        $creator = User::factory()->create();
        $moderator = User::factory()->create();
        $member = User::factory()->create();

        $ownComm = Community::create([
            'name' => 'comm-mod-own',
            'description' => 'Komunitas A',
            'category' => 'Teknologi',
            'created_by' => $creator->id,
        ]);
        $ownComm->members()->attach($creator->id, ['role' => 'admin']);
        $ownComm->members()->attach($moderator->id, ['role' => 'moderator']);
        $ownComm->members()->attach($member->id, ['role' => 'member']);

        $otherComm = Community::create([
            'name' => 'comm-mod-other',
            'description' => 'Komunitas B',
            'category' => 'Kampus',
            'created_by' => $creator->id,
        ]);
        $otherComm->members()->attach($creator->id, ['role' => 'admin']);

        // 1. Moderator boleh membuka edit dalam Mode Moderator (tanpa kontrol update/moderator/delete)
        $this->actingAs($moderator)->get(route('communities.edit', $ownComm->name))
            ->assertOk()
            ->assertSee('Mode Moderator')
            ->assertSee('Simpan Tentang Komunitas')
            ->assertSee('Simpan Aturan Komunitas')
            ->assertDontSee('Simpan Seluruh Perubahan')
            ->assertDontSee('Tambah Moderator')
            ->assertDontSee('Hapus komunitas');

        // 2. Moderator boleh memperbarui Tentang & Aturan di komunitas yang dimoderasinya
        $this->actingAs($moderator)->put(route('communities.about.update', $ownComm->name), [
            'content' => 'Tentang oleh moderator',
        ])->assertRedirect(route('communities.edit', ['community' => $ownComm->name, 'tab' => 'tentang']));
        $this->assertSame('Tentang oleh moderator', $ownComm->fresh()->about['content']);

        $this->actingAs($moderator)->put(route('communities.rules.sync', $ownComm->name), [
            'rules' => json_encode([['id' => '10', 'text' => 'Aturan oleh moderator']]),
        ])->assertRedirect(route('communities.edit', ['community' => $ownComm->name, 'tab' => 'aturan']));
        $this->assertSame('Aturan oleh moderator', $ownComm->fresh()->rules[0]['title']);

        $this->actingAs($moderator)->postJson(route('communities.rules.add', $ownComm->name), [
            'title' => 'Aturan tambahan',
        ])->assertOk()->assertJson(['success' => true]);

        // 3. Moderator TIDAK boleh mengubah identitas/privasi utama, kelola moderator, atau hapus komunitas
        $this->actingAs($moderator)->put(route('communities.update', $ownComm->name), [
            'name' => 'comm-mod-own-hijacked',
            'category' => 'Teknologi',
        ])->assertForbidden();
        $this->assertSame('comm-mod-own', $ownComm->fresh()->name);

        $this->actingAs($moderator)->get(route('communities.moderators.index', $ownComm->name))->assertForbidden();
        $this->actingAs($moderator)->postJson(route('communities.moderators.lookup', $ownComm->name), [
            'email' => $member->email,
        ])->assertForbidden();
        $this->actingAs($moderator)->postJson(route('communities.moderators.add', $ownComm->name), [
            'email' => $member->email,
        ])->assertForbidden();
        $this->actingAs($moderator)->deleteJson(route('communities.moderators.remove', [$ownComm->name, $creator->id]))->assertForbidden();
        $this->actingAs($moderator)->delete(route('communities.destroy', $ownComm->name))->assertForbidden();

        // 4. Isolasi komunitas: moderator commA tidak punya akses kelola aturan di commB
        $this->actingAs($moderator)->get(route('communities.edit', $otherComm->name))->assertForbidden();
        $this->actingAs($moderator)->put(route('communities.about.update', $otherComm->name), [
            'content' => 'Lintas komunitas',
        ])->assertForbidden();
        $this->actingAs($moderator)->put(route('communities.rules.sync', $otherComm->name), [
            'rules' => json_encode([['id' => '1', 'text' => 'Lintas komunitas']]),
        ])->assertForbidden();
    }

    public function test_creator_and_global_admin_have_full_management_rights_and_owner_cannot_be_demoted(): void
    {
        $creator = User::factory()->create();
        $otherCreator = User::factory()->create();
        $member = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);

        $comm = Community::create([
            'name' => 'comm-owner-admin',
            'description' => 'Komunitas milik creator',
            'category' => 'Teknologi',
            'created_by' => $creator->id,
        ]);
        $comm->members()->attach($creator->id, ['role' => 'admin']);
        $comm->members()->attach($member->id, ['role' => 'member']);

        // Creator bisa lihat kontrol penuh & angkat/copot member sebagai moderator
        $this->actingAs($creator)->get(route('communities.edit', $comm->name))
            ->assertOk()
            ->assertSee('Simpan Seluruh Perubahan')
            ->assertSee('Tambah Moderator')
            ->assertSee('Hapus komunitas');

        $this->actingAs($creator)->postJson(route('communities.moderators.add', $comm->name), [
            'email' => $member->email,
        ])->assertOk();
        $this->assertTrue($comm->fresh()->isModerator($member));

        // Owner tidak bisa dicopot dari moderator dan tidak bisa leave komunitas sendiri
        $this->actingAs($creator)->deleteJson(route('communities.moderators.remove', [$comm->name, $creator->id]))
            ->assertStatus(422);
        $this->actingAs($creator)->delete(route('communities.leave', $comm->name))
            ->assertSessionHas('error');

        // Creator lain tidak berhak mengelola komunitas ini
        $this->actingAs($otherCreator)->get(route('communities.edit', $comm->name))->assertForbidden();
        $this->actingAs($otherCreator)->delete(route('communities.destroy', $comm->name))->assertForbidden();

        // Global Admin bisa mengelola dan menghapus komunitas siapa pun
        $this->actingAs($admin)->get(route('communities.edit', $comm->name))->assertOk();
        $this->actingAs($admin)->delete(route('communities.destroy', $comm->name))
            ->assertRedirect(route('communities.index'));
        $this->assertDatabaseMissing('communities', ['id' => $comm->id]);
    }

    public function test_communities_index_search_is_case_insensitive_and_ignores_hyphens(): void
    {
        $creator = User::factory()->create();

        Community::create([
            'name' => 'web-design-club',
            'description' => 'Belajar UI dan UX bersama',
            'category' => 'Desain',
            'created_by' => $creator->id,
            'is_private' => false,
        ]);

        Community::create([
            'name' => 'web-design-secret',
            'description' => 'Rahasia privat',
            'category' => 'Desain',
            'created_by' => $creator->id,
            'is_private' => true,
        ]);

        $res = $this->get(route('communities.index', ['search' => 'Web Design']));
        $res->assertOk();
        $res->assertSee('c/web-design-club');
        $res->assertDontSee('c/web-design-secret');
    }

    public function test_left_sidebar_shows_only_joined_communities_and_right_sidebar_shows_up_to_5_public_communities(): void
    {
        $creator = User::factory()->create();
        $member = User::factory()->create();

        $joined = Community::create([
            'name' => 'comm-joined-only',
            'description' => 'Joined',
            'category' => 'Teknologi',
            'created_by' => $creator->id,
            'is_private' => false,
        ]);
        $joined->members()->attach($member->id, ['role' => 'member']);

        for ($i = 1; $i <= 5; $i++) {
            $pub = Community::create([
                'name' => "comm-public-{$i}",
                'description' => "Public {$i}",
                'category' => 'Teknologi',
                'created_by' => $creator->id,
                'is_private' => false,
            ]);
            Post::create([
                'user_id' => $creator->id,
                'community_id' => $pub->id,
                'title' => "Post {$i}",
                'content' => "Body {$i}",
                'status' => 'published',
            ]);
        }

        Community::create([
            'name' => 'comm-public-6',
            'description' => 'Public 6',
            'category' => 'Teknologi',
            'created_by' => $creator->id,
            'is_private' => false,
        ]);

        Community::create([
            'name' => 'comm-closed-side',
            'description' => 'Closed',
            'category' => 'Teknologi',
            'created_by' => $creator->id,
            'is_private' => false,
            'is_closed' => true,
        ]);

        Community::create([
            'name' => 'comm-private-side',
            'description' => 'Private',
            'category' => 'Teknologi',
            'created_by' => $creator->id,
            'is_private' => true,
        ]);

        $res = $this->actingAs($member)->get(route('dashboard'));
        $res->assertOk();

        // Left sidebar only has joined community link with title="c/comm-joined-only"
        $res->assertSee('title="c/comm-joined-only"', false);
        $res->assertDontSee('title="c/comm-public-1"', false);
        $res->assertDontSee('title="c/comm-private-side"', false);
        $res->assertDontSee('title="c/comm-closed-side"', false);

        // Right sidebar shows top 5 public active communities (with 1 post each > joined with 0) and excludes joined #6 / closed / private
        $res->assertDontSee('c/comm-closed-side');
        $res->assertDontSee('c/comm-private-side');
        $res->assertSee('c/comm-public-1');
        $res->assertSee('c/comm-public-5');
        $res->assertDontSee('c/comm-public-6');
    }

    public function test_community_avatar_and_banner_url_support_external_public_and_s3_consistently(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $creator = User::factory()->create();

        $externalComm = Community::create([
            'name' => 'comm-external-img',
            'description' => 'External',
            'category' => 'Teknologi',
            'created_by' => $creator->id,
            'avatar_path' => 'https://example.com/avatar.png',
            'banner_path' => 'https://example.com/banner.png',
        ]);
        $this->assertSame('https://example.com/avatar.png', $externalComm->avatar_url);
        $this->assertSame('https://example.com/banner.png', $externalComm->banner_url);

        \Illuminate\Support\Facades\Storage::disk('public')->put('community-avatars/local.webp', 'img');
        $localComm = Community::create([
            'name' => 'comm-local-img',
            'description' => 'Local',
            'category' => 'Teknologi',
            'created_by' => $creator->id,
            'avatar_path' => 'community-avatars/local.webp',
            'banner_path' => 'community-banners/missing.webp',
        ]);
        $this->assertSame(\Illuminate\Support\Facades\Storage::disk('public')->url('community-avatars/local.webp'), $localComm->avatar_url);
        $this->assertNull($localComm->banner_url);
    }

    public function test_moderators_index_redirects_to_unified_community_settings(): void
    {
        $creator = User::factory()->create();
        $comm = Community::create([
            'name' => 'comm-mod-redirect',
            'category' => 'Teknologi',
            'created_by' => $creator->id,
        ]);
        $comm->members()->attach($creator->id, ['role' => 'admin']);

        $this->actingAs($creator)
            ->get(route('communities.moderators.index', $comm->name))
            ->assertRedirect(route('communities.edit', ['community' => $comm->name, 'tab' => 'moderator']));
    }

    public function test_modal_community_create_validation_failure_reopens_modal_with_old_input(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('dashboard'))
            ->post(route('communities.store'), [
                '_community_form' => 'modal',
                'name' => 'ab',
                'category' => 'Teknologi',
                'description' => 'Deskripsi tersimpan',
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('name');

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('createCommunityOpen = true', false)
            ->assertSee('Deskripsi tersimpan');
    }

    public function test_destroying_community_cleans_up_assets_and_related_reports(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        $creator = User::factory()->create();
        $reporter = User::factory()->create();

        \Illuminate\Support\Facades\Storage::disk('public')->put('community-avatars/av.webp', 'av');
        \Illuminate\Support\Facades\Storage::disk('public')->put('community-banners/bn.webp', 'bn');
        \Illuminate\Support\Facades\Storage::disk('public')->put('post-images/p1.webp', 'p1');

        $comm = Community::create([
            'name' => 'comm-cleanup-test',
            'category' => 'Teknologi',
            'created_by' => $creator->id,
            'avatar_path' => 'community-avatars/av.webp',
            'banner_path' => 'community-banners/bn.webp',
        ]);
        $comm->members()->attach($creator->id, ['role' => 'admin']);

        $post = Post::create([
            'user_id' => $creator->id,
            'community_id' => $comm->id,
            'title' => 'Post untuk dibersihkan',
            'content' => 'Isi post',
            'status' => 'published',
        ]);
        $post->images()->create(['image_path' => 'post-images/p1.webp']);

        $comment = Comment::create([
            'user_id' => $creator->id,
            'post_id' => $post->id,
            'content' => 'Komentar untuk dibersihkan',
        ]);

        \App\Models\Report::create([
            'reporter_id' => $reporter->id,
            'reportable_type' => 'community',
            'reportable_id' => $comm->id,
            'reason' => 'Spam komunitas',
            'status' => 'new',
        ]);
        \App\Models\Report::create([
            'reporter_id' => $reporter->id,
            'reportable_type' => 'post',
            'reportable_id' => $post->id,
            'reason' => 'Spam post',
            'status' => 'new',
        ]);
        \App\Models\Report::create([
            'reporter_id' => $reporter->id,
            'reportable_type' => 'comment',
            'reportable_id' => $comment->id,
            'reason' => 'Spam komentar',
            'status' => 'new',
        ]);

        $this->actingAs($creator)
            ->delete(route('communities.destroy', $comm->name))
            ->assertRedirect(route('communities.index'));

        $this->assertDatabaseMissing('communities', ['id' => $comm->id]);
        $this->assertDatabaseCount('reports', 0);
        \Illuminate\Support\Facades\Storage::disk('public')->assertMissing('community-avatars/av.webp');
        \Illuminate\Support\Facades\Storage::disk('public')->assertMissing('community-banners/bn.webp');
        \Illuminate\Support\Facades\Storage::disk('public')->assertMissing('post-images/p1.webp');
    }

    public function test_check_name_validates_length_format_case_insensitivity_and_returns_suggestion(): void
    {
        $user = User::factory()->create();

        Community::create([
            'name' => 'laravel-indo',
            'category' => 'Teknologi',
            'created_by' => $user->id,
        ]);

        // Terlalu pendek
        $this->actingAs($user)
            ->getJson(route('communities.check-name', ['name' => 'ab']))
            ->assertOk()
            ->assertJson(['valid' => false, 'available' => false, 'code' => 'too_short']);

        // Terlalu panjang (> 50)
        $this->actingAs($user)
            ->getJson(route('communities.check-name', ['name' => str_repeat('a', 51)]))
            ->assertOk()
            ->assertJson(['valid' => false, 'available' => false, 'code' => 'too_long']);

        // Format tidak valid
        $this->actingAs($user)
            ->getJson(route('communities.check-name', ['name' => 'laravel@indo']))
            ->assertOk()
            ->assertJson(['valid' => false, 'available' => false, 'code' => 'invalid_format']);

        // Case-insensitive duplicate + saran nama
        $this->actingAs($user)
            ->getJson(route('communities.check-name', ['name' => 'Laravel-Indo']))
            ->assertOk()
            ->assertJson([
                'valid' => true,
                'available' => false,
                'code' => 'taken',
                'suggestion' => 'laravel-indo-2',
            ]);

        // Ignore current_id pada mode edit
        $comm = Community::where('name', 'laravel-indo')->firstOrFail();
        $this->actingAs($user)
            ->getJson(route('communities.check-name', ['name' => 'laravel-indo', 'current_id' => $comm->id]))
            ->assertOk()
            ->assertJson(['valid' => true, 'available' => true, 'code' => 'available']);

        // Store mencegah nama duplikat beda kapitalisasi
        $this->actingAs($user)
            ->post(route('communities.store'), [
                'name' => 'Laravel-Indo',
                'category' => 'Teknologi',
            ])
            ->assertSessionHasErrors('name');
    }

    public function test_public_community_page_hides_public_badge_and_adjusts_post_and_mod_ui_per_role(): void
    {
        $creator = User::factory()->create();
        $moderator = User::factory()->create();
        $member = User::factory()->create();
        $nonMember = User::factory()->create();

        $comm = Community::create([
            'name' => 'publik-bersih',
            'category' => 'Teknologi',
            'created_by' => $creator->id,
            'is_private' => false,
        ]);
        $comm->members()->attach($creator->id, ['role' => 'admin']);
        $comm->members()->attach($moderator->id, ['role' => 'moderator']);
        $comm->members()->attach($member->id, ['role' => 'member']);

        // Guest: tidak melihat badge Publik maupun ketiga UI Buat Post
        $guestRes = $this->get(route('communities.show', $comm->name))->assertOk();
        $guestRes->assertDontSee('px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-600', false)
            ->assertDontSee('px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50', false)
            ->assertDontSee('Mulai obrolan di')
            ->assertDontSee('Buat Post Sekarang')
            ->assertDontSee('Masuk untuk Membuat Post')
            ->assertDontSee("open-create-post', { communityId", false);

        // Non-member: tidak melihat badge Publik maupun ketiga UI Buat Post
        $nonMemberRes = $this->actingAs($nonMember)->get(route('communities.show', $comm->name))->assertOk();
        $nonMemberRes->assertDontSee('px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-600', false)
            ->assertDontSee('px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50', false)
            ->assertDontSee('Mulai obrolan di')
            ->assertDontSee('Buat Post Sekarang')
            ->assertDontSee("open-create-post', { communityId", false);

        // Member: UI Buat Post atas dihapus, tersisa 2 trigger di composer bar & 1 di empty CTA (total 3)
        $memberRes = $this->actingAs($member)->get(route('communities.show', $comm->name))->assertOk();
        $memberRes->assertDontSee('px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-600', false)
            ->assertDontSee('px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50', false)
            ->assertSee('Mulai obrolan di')
            ->assertSee('Buat Post Sekarang');
        $this->assertSame(3, substr_count($memberRes->getContent(), "open-create-post', { communityId"));

        // Moderator: melihat pill gabungan Moderasi & Atur serta tidak ada Buat Post di header atas
        $modRes = $this->actingAs($moderator)->get(route('communities.show', $comm->name))->assertOk();
        $modRes->assertDontSee('px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-600', false)
            ->assertDontSee('px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50', false)
            ->assertDontSee('Ruang Moderasi')
            ->assertSee('Moderasi')
            ->assertSee('Atur')
            ->assertSee('Mulai obrolan di');
        $this->assertSame(3, substr_count($modRes->getContent(), "open-create-post', { communityId"));
    }

    public function test_community_invite_management_supports_public_and_private_and_restricts_to_owner_and_moderators(): void
    {
        $owner = User::factory()->create();
        $moderator = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();
        $globalAdmin = User::factory()->create(['role' => 'admin']);

        $privateComm = Community::create([
            'name' => 'privat-invite-mgmt',
            'category' => 'Teknologi',
            'created_by' => $owner->id,
            'is_private' => true,
        ]);
        $privateComm->members()->attach($owner->id, ['role' => 'admin']);
        $privateComm->members()->attach($moderator->id, ['role' => 'moderator']);
        $privateComm->members()->attach($member->id, ['role' => 'member']);

        $publicComm = Community::create([
            'name' => 'publik-invite-mgmt',
            'category' => 'Teknologi',
            'created_by' => $owner->id,
            'is_private' => false,
        ]);
        $publicComm->members()->attach($owner->id, ['role' => 'admin']);

        // Global admin (bukan owner/moderator komunitas ini), member, dan outsider ditolak 403
        foreach ([$globalAdmin, $member, $outsider] as $actor) {
            $this->actingAs($actor)
                ->postJson(route('communities.invites.store', $privateComm->name))
                ->assertForbidden();

            $this->actingAs($actor)
                ->postJson(route('communities.invites.store', $publicComm->name))
                ->assertForbidden();
        }

        // Global admin tetap boleh buka halaman edit komunitas, tetapi tidak melihat bagian pengelolaan link undangan
        $this->actingAs($globalAdmin)
            ->get(route('communities.edit', $privateComm->name))
            ->assertOk()
            ->assertDontSee('Link Undangan Komunitas');

        // Komunitas publik sekarang juga dapat membuat link undangan dan dipakai outsider untuk bergabung
        $publicInviteRes = $this->actingAs($owner)
            ->postJson(route('communities.invites.store', $publicComm->name))
            ->assertOk()
            ->assertJsonPath('success', true);
        $publicToken = $publicInviteRes->json('invite.token');

        $this->actingAs($owner)
            ->get(route('communities.show', $publicComm->name))
            ->assertOk()
            ->assertSee('Tautan Undangan')
            ->assertSee($publicToken);

        $this->actingAs($outsider)
            ->get(route('communities.invites.show', $publicToken))
            ->assertOk()
            ->assertSee('Undangan Komunitas');

        $this->actingAs($outsider)
            ->post(route('communities.invites.accept', $publicToken))
            ->assertRedirect(route('communities.show', $publicComm->name));
        $this->assertTrue($publicComm->fresh()->isMember($outsider));

        // Moderator komunitas privat boleh membuat link undangan dengan default kedaluwarsa 7 hari
        $modRes = $this->actingAs($moderator)
            ->postJson(route('communities.invites.store', $privateComm->name))
            ->assertOk()
            ->assertJsonPath('success', true);

        $firstInvite = \App\Models\CommunityInvite::findOrFail($modRes->json('invite.id'));
        $this->assertNotNull($firstInvite->expires_at);
        $this->assertTrue($firstInvite->expires_at->between(now()->addDays(6), now()->addDays(8)));

        // Owner membuat ulang link -> link lama otomatis dicabut
        $ownerRes = $this->actingAs($owner)
            ->postJson(route('communities.invites.store', $privateComm->name), [
                'expiry' => '1d',
                'max_uses' => 5,
            ])
            ->assertOk();

        $this->assertNotNull($firstInvite->fresh()->revoked_at);
        $secondInviteId = $ownerRes->json('invite.id');

        // Global admin tidak bisa mencabut link undangan
        $this->actingAs($globalAdmin)
            ->deleteJson(route('communities.invites.destroy', [$privateComm->name, $secondInviteId]))
            ->assertForbidden();

        // Owner dapat mencabut link undangan
        $this->actingAs($owner)
            ->deleteJson(route('communities.invites.destroy', [$privateComm->name, $secondInviteId]))
            ->assertOk();
        $this->assertNotNull(\App\Models\CommunityInvite::find($secondInviteId)->revoked_at);
    }

    public function test_private_community_invite_accept_and_guest_registration_flow(): void
    {
        $owner = User::factory()->create();
        $comm = Community::create([
            'name' => 'privat-invite-flow',
            'description' => 'Grup internal khusus riset.',
            'category' => 'Teknologi',
            'created_by' => $owner->id,
            'is_private' => true,
        ]);
        $comm->members()->attach($owner->id, ['role' => 'admin']);

        $invite = $comm->invites()->create([
            'created_by' => $owner->id,
            'token' => \App\Models\CommunityInvite::generateToken(),
            'expires_at' => now()->addDays(7),
            'max_uses' => 1,
        ]);

        // Guest membuka halaman undangan: melihat preview aman (tanpa bocor konten privat) & url.intended terset
        $previewRes = $this->get(route('communities.invites.show', $invite->token));
        $previewRes->assertOk()
            ->assertSee('c/' . $comm->name)
            ->assertSee('Undangan Komunitas Privat');
        $this->assertSame(route('communities.invites.show', $invite->token), session('url.intended'));

        // Guest yang mendaftar diarahkan kembali ke halaman undangan
        $registerRes = $this->post('/register', [
            'name' => 'Calon Anggota',
            'username' => 'calon_anggota',
            'email' => 'calon@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);
        $registerRes->assertRedirect(route('communities.invites.show', $invite->token));

        $newUser = User::where('email', 'calon@example.com')->firstOrFail();

        // Terima undangan -> berhasil bergabung ke komunitas privat & kuota terpakai 1
        $this->actingAs($newUser)
            ->post(route('communities.invites.accept', $invite->token))
            ->assertRedirect(route('communities.show', $comm->name));

        $this->assertTrue($comm->fresh()->isMember($newUser));
        $this->assertSame(1, $invite->fresh()->uses_count);

        // User lain membuka link yang kuotanya sudah penuh (max_uses = 1) -> status 410
        $secondUser = User::factory()->create();
        $this->actingAs($secondUser)
            ->get(route('communities.invites.show', $invite->token))
            ->assertStatus(410)
            ->assertSee('Undangan Tidak Berlaku');

        // Link kedaluwarsa -> status 410
        $expiredInvite = $comm->invites()->create([
            'created_by' => $owner->id,
            'token' => \App\Models\CommunityInvite::generateToken(),
            'expires_at' => now()->subMinute(),
        ]);
        $this->actingAs($secondUser)
            ->get(route('communities.invites.show', $expiredInvite->token))
            ->assertStatus(410);

        // Token tidak ada -> 404
        $this->get(route('communities.invites.show', 'token-tidak-ada'))
            ->assertNotFound();
    }

    public function test_non_member_and_guest_see_default_avatar_and_banner_for_private_community(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Storage::disk('public')->put('community-avatars/privat-pp.webp', 'pp');
        \Illuminate\Support\Facades\Storage::disk('public')->put('community-banners/privat-bn.webp', 'bn');
        \Illuminate\Support\Facades\Storage::disk('public')->put('community-avatars/publik-pp.webp', 'pp2');
        \Illuminate\Support\Facades\Storage::disk('public')->put('community-banners/publik-bn.webp', 'bn2');

        $owner = User::factory()->create();
        $member = User::factory()->create();
        $nonMember = User::factory()->create();

        $privateComm = Community::create([
            'name' => 'privat-visual',
            'created_by' => $owner->id,
            'is_private' => true,
            'avatar_path' => 'community-avatars/privat-pp.webp',
            'banner_path' => 'community-banners/privat-bn.webp',
        ]);
        $privateComm->members()->attach($owner->id, ['role' => 'admin']);
        $privateComm->members()->attach($member->id, ['role' => 'member']);

        $publicComm = Community::create([
            'name' => 'publik-visual',
            'created_by' => $owner->id,
            'is_private' => false,
            'avatar_path' => 'community-avatars/publik-pp.webp',
            'banner_path' => 'community-banners/publik-bn.webp',
        ]);
        $publicComm->members()->attach($owner->id, ['role' => 'admin']);

        // Guest melihat komunitas privat -> memakai banner & PP default (tidak ada URL gambar custom)
        $guestRes = $this->get(route('communities.show', $privateComm->name))->assertOk();
        $guestRes->assertDontSee($privateComm->avatar_url, false)
            ->assertDontSee($privateComm->banner_url, false)
            ->assertSee('bg-purple-200/40', false)
            ->assertSee('PR');

        // Non-member melihat komunitas privat -> memakai banner & PP default
        $nonMemberRes = $this->actingAs($nonMember)->get(route('communities.show', $privateComm->name))->assertOk();
        $nonMemberRes->assertDontSee($privateComm->avatar_url, false)
            ->assertDontSee($privateComm->banner_url, false)
            ->assertSee('bg-purple-200/40', false)
            ->assertSee('PR');

        // Member komunitas privat tetap melihat banner & PP asli komunitas
        $memberRes = $this->actingAs($member)->get(route('communities.show', $privateComm->name))->assertOk();
        $memberRes->assertSee($privateComm->avatar_url, false)
            ->assertSee($privateComm->banner_url, false);

        // Non-member pada komunitas publik tetap melihat banner & PP asli
        $publicRes = $this->actingAs($nonMember)->get(route('communities.show', $publicComm->name))->assertOk();
        $publicRes->assertSee($publicComm->avatar_url, false)
            ->assertSee($publicComm->banner_url, false);
    }
}
