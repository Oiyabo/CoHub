<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_requires_auth_handles_empty_query_and_validates_inputs(): void
    {
        $user = User::factory()->create(['name' => 'Pengguna Cari']);
        $otherUser = User::factory()->create(['name' => 'Target Tidak Muncul']);

        $this->get(route('search.index'))->assertRedirect(route('login'));

        $this->actingAs($user)
            ->get(route('search.index'))
            ->assertOk()
            ->assertDontSee($otherUser->name);

        $this->actingAs($user)
            ->get(route('search.index', ['tab' => 'invalid']))
            ->assertSessionHasErrors('tab');

        $this->actingAs($user)
            ->get(route('search.index', ['q' => str_repeat('x', 101)]))
            ->assertSessionHasErrors('q');
    }

    public function test_search_posts_tab_respects_status_privacy_and_posts_hidden(): void
    {
        $author = User::factory()->create();
        $hiddenAuthor = User::factory()->create(['posts_hidden' => true]);
        $viewer = User::factory()->create();

        $privateComm = Community::create([
            'name' => 'search-privat',
            'description' => 'Privat',
            'category' => 'Teknologi',
            'created_by' => $author->id,
            'is_private' => true,
        ]);
        $privateComm->members()->attach($author->id, ['role' => 'admin']);

        Post::create([
            'user_id' => $author->id,
            'title' => 'Laravel Searchable Publik',
            'content' => 'Konten',
            'status' => 'published',
        ]);
        Post::create([
            'user_id' => $author->id,
            'title' => 'Laravel Draft Rahasia',
            'content' => 'Konten',
            'status' => 'draft',
        ]);
        Post::create([
            'user_id' => $author->id,
            'title' => 'Laravel Hidden Status',
            'content' => 'Konten',
            'status' => 'hidden',
        ]);
        Post::create([
            'user_id' => $author->id,
            'community_id' => $privateComm->id,
            'title' => 'Laravel Privat Komunitas',
            'content' => 'Konten',
            'status' => 'published',
        ]);
        Post::create([
            'user_id' => $hiddenAuthor->id,
            'title' => 'Laravel PostsHidden Author',
            'content' => 'Konten',
            'status' => 'published',
        ]);

        $res = $this->actingAs($viewer)->get(route('search.index', ['q' => 'laravel', 'tab' => 'posts']));
        $res->assertOk();
        $res->assertSee('Laravel Searchable Publik');
        $res->assertDontSee('Laravel Draft Rahasia');
        $res->assertDontSee('Laravel Hidden Status');
        $res->assertDontSee('Laravel Privat Komunitas');
        $res->assertDontSee('Laravel PostsHidden Author');
    }

    public function test_search_communities_and_users_tabs_respect_privacy_blocks_and_avatars(): void
    {
        Storage::fake('public');

        $creator = User::factory()->create();
        $activeUser = User::factory()->create([
            'name' => 'Nadia Developer',
            'username' => 'nadiadev',
        ]);
        $avatar = UploadedFile::fake()->image('nadia.png', 150, 150);
        $this->actingAs($activeUser)->patch(route('profile.update'), [
            'name' => $activeUser->name,
            'username' => $activeUser->username,
            'email' => $activeUser->email,
            'avatar' => $avatar,
        ])->assertRedirect();
        $activeUser->refresh();

        User::factory()->create([
            'name' => 'Blocked Developer',
            'username' => 'blockeddev',
            'is_blocked' => true,
        ]);

        $publicComm = Community::create([
            'name' => 'web-developer-id',
            'description' => 'Diskusi web modern',
            'category' => 'Teknologi',
            'created_by' => $creator->id,
            'is_private' => false,
        ]);
        Community::create([
            'name' => 'web-developer-privat',
            'description' => 'Diskusi tertutup',
            'category' => 'Teknologi',
            'created_by' => $creator->id,
            'is_private' => true,
        ]);

        $viewer = User::factory()->create(['name' => 'ViewerBiasa']);

        $commRes = $this->actingAs($viewer)->get(route('search.index', ['q' => 'web developer', 'tab' => 'communities']));
        $commRes->assertOk();
        $commRes->assertSee('c/' . $publicComm->name);
        $commRes->assertDontSee('c/web-developer-privat');

        $userRes = $this->actingAs($viewer)->get(route('search.index', ['q' => 'developer', 'tab' => 'users']));
        $userRes->assertOk();
        $userRes->assertSee('Nadia Developer');
        $userRes->assertSee($activeUser->avatar_url);
        $userRes->assertDontSee('Blocked Developer');
    }
}
