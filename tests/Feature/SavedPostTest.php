<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Community;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SavedPostTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_or_modify_saved_posts(): void
    {
        $author = User::factory()->create();
        $post = Post::create([
            'user_id' => $author->id,
            'title' => 'Post Publik',
            'content' => 'Konten',
            'status' => 'published',
        ]);

        $this->get(route('saved.index'))->assertRedirect(route('login'));
        $this->post(route('saved.store', $post))->assertRedirect(route('login'));
        $this->delete(route('saved.destroy', $post))->assertRedirect(route('login'));
    }

    public function test_user_can_save_view_and_unsave_published_post_isolated_per_user(): void
    {
        $author = User::factory()->create();
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $postA = Post::create([
            'user_id' => $author->id,
            'title' => 'Post Simpan User A',
            'content' => 'Konten A',
            'status' => 'published',
        ]);

        $postB = Post::create([
            'user_id' => $author->id,
            'title' => 'Post Simpan User B',
            'content' => 'Konten B',
            'status' => 'published',
        ]);

        Comment::create([
            'user_id' => $author->id,
            'post_id' => $postA->id,
            'content' => 'Komentar Aktif',
        ]);

        $deleted = Comment::create([
            'user_id' => $author->id,
            'post_id' => $postA->id,
            'content' => '',
        ]);
        $deleted->deleted_at = now();
        $deleted->save();

        $hidden = Comment::create([
            'user_id' => $author->id,
            'post_id' => $postA->id,
            'content' => 'Komentar Tersembunyi',
        ]);
        $hidden->is_hidden = true;
        $hidden->save();

        $this->actingAs($userA)->post(route('saved.store', $postA))->assertRedirect();
        $this->actingAs($userA)->post(route('saved.store', $postA))->assertRedirect();
        $this->actingAs($userB)->post(route('saved.store', $postB))->assertRedirect();

        $this->assertDatabaseCount('saved_posts', 2);

        $resA = $this->actingAs($userA)->get(route('saved.index'));
        $resA->assertOk();
        $resA->assertSee('Post Simpan User A');
        $resA->assertSee('1 Komentar');
        $resA->assertDontSee('Post Simpan User B');

        $this->actingAs($userA)->delete(route('saved.destroy', $postA))->assertRedirect();
        $this->assertDatabaseMissing('saved_posts', [
            'user_id' => $userA->id,
            'post_id' => $postA->id,
        ]);
        $this->assertDatabaseHas('saved_posts', [
            'user_id' => $userB->id,
            'post_id' => $postB->id,
        ]);
    }

    public function test_saved_index_and_store_enforce_visibility_for_draft_hidden_private_and_posts_hidden(): void
    {
        $author = User::factory()->create();
        $hiddenAuthor = User::factory()->create(['posts_hidden' => true]);
        $viewer = User::factory()->create();

        $privateComm = Community::create([
            'name' => 'privat-saved',
            'description' => 'Privat',
            'category' => 'Teknologi',
            'created_by' => $author->id,
            'is_private' => true,
        ]);
        $privateComm->members()->attach($author->id, ['role' => 'admin']);

        $draftPost = Post::create([
            'user_id' => $author->id,
            'title' => 'Draft Rahasia',
            'content' => 'Konten',
            'status' => 'draft',
        ]);
        $hiddenPost = Post::create([
            'user_id' => $author->id,
            'title' => 'Postingan Dihidden',
            'content' => 'Konten',
            'status' => 'hidden',
        ]);
        $privatePost = Post::create([
            'user_id' => $author->id,
            'community_id' => $privateComm->id,
            'title' => 'Postingan Privat Non Member',
            'content' => 'Konten',
            'status' => 'published',
        ]);
        $postsHiddenUserPost = Post::create([
            'user_id' => $hiddenAuthor->id,
            'title' => 'Postingan Author Disembunyikan',
            'content' => 'Konten',
            'status' => 'published',
        ]);

        // Store rejects non-published, private non-member, and posts_hidden posts
        $this->actingAs($viewer)->post(route('saved.store', $draftPost))->assertNotFound();
        $this->actingAs($viewer)->post(route('saved.store', $hiddenPost))->assertNotFound();
        $this->actingAs($viewer)->post(route('saved.store', $privatePost))->assertForbidden();
        $this->actingAs($viewer)->post(route('saved.store', $postsHiddenUserPost))->assertNotFound();

        // Even if previously saved before status/privacy change, saved.index hides them
        $viewer->savedPosts()->attach([
            $draftPost->id,
            $hiddenPost->id,
            $privatePost->id,
            $postsHiddenUserPost->id,
        ]);

        $indexRes = $this->actingAs($viewer)->get(route('saved.index'));
        $indexRes->assertOk();
        $indexRes->assertDontSee('Draft Rahasia');
        $indexRes->assertDontSee('Postingan Dihidden');
        $indexRes->assertDontSee('Postingan Privat Non Member');
        $indexRes->assertDontSee('Postingan Author Disembunyikan');
    }
}
