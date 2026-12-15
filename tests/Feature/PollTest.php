<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\Poll;
use App\Models\Post;
use App\Models\User;
use App\Support\SafeSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PollTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_create_post_and_draft_with_poll_and_reject_invalid_options(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('posts.store'), [
                'title' => 'Voting Jadwal Belajar',
                'content' => 'Pilih hari paling cocok ya.',
                'poll_enabled' => '1',
                'poll_question' => 'Hari apa paling pas?',
                'poll_options' => ['Senin', ''],
            ])
            ->assertSessionHasErrors('poll_options');

        $this->actingAs($user)
            ->post(route('posts.store'), [
                'title' => 'Voting Duplikat',
                'content' => 'Cek opsi ganda.',
                'poll_enabled' => '1',
                'poll_question' => 'Pilih bahasa',
                'poll_options' => ['PHP', 'php'],
            ])
            ->assertSessionHasErrors('poll_options.1');

        $response = $this->actingAs($user)
            ->post(route('posts.store'), [
                'title' => 'Framework Favorit',
                'content' => 'Silakan pilih framework andalanmu.',
                'poll_enabled' => '1',
                'poll_question' => 'Pilih framework favorit:',
                'poll_options' => ['Laravel', 'Next.js', 'Django', ''],
                'poll_allow_multiple' => '1',
                'poll_duration' => '3d',
            ]);

        $post = Post::where('title', 'Framework Favorit')->firstOrFail();
        $response->assertRedirect(route('posts.show', $post));

        $poll = $post->poll()->with('options')->first();
        $this->assertNotNull($poll);
        $this->assertSame('Pilih framework favorit:', $poll->question);
        $this->assertTrue($poll->allow_multiple);
        $this->assertNotNull($poll->ends_at);
        $this->assertCount(3, $poll->options);

        $this->actingAs($user)
            ->post(route('posts.drafts.store'), [
                'title' => 'Draft Polling',
                'content' => 'Draft dulu.',
                'poll_enabled' => '1',
                'poll_question' => 'Pertanyaan draft?',
                'poll_options' => ['Opsi A', 'Opsi B'],
            ])
            ->assertRedirect(route('posts.drafts'));

        $draft = Post::where('title', 'Draft Polling')->firstOrFail();
        $this->assertSame('draft', $draft->status);
        $this->assertNotNull($draft->poll);
    }

    public function test_poll_composer_integrates_inside_post_modal_and_falls_back_to_post_title(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('withPoll: true', false)
            ->assertSee('toggle-create-poll', false)
            ->assertSee('Panjang jajak pendapat:');

        $this->actingAs($user)
            ->post(route('posts.store'), [
                'title' => 'Besok bahas topik apa?',
                'content' => 'Pilih topik diskusi yang paling dibutuhkan.',
                'poll_enabled' => '1',
                'poll_question' => '',
                'poll_options' => ['Laravel Eloquent', 'Alpine.js'],
                'poll_duration' => '24h',
            ])
            ->assertRedirect();

        $post = Post::with('poll.options')->where('title', 'Besok bahas topik apa?')->firstOrFail();
        $this->assertNotNull($post->poll);
        $this->assertSame('Besok bahas topik apa?', $post->poll->question);
        $this->assertCount(2, $post->poll->options);

        $this->actingAs($user)
            ->get(route('posts.show', $post))
            ->assertOk()
            ->assertSee('Besok bahas topik apa?')
            ->assertDontSee('<p class="text-sm font-bold text-slate-900 leading-snug" x-text="poll.question"></p>', false)
            ->assertDontSee("'Opsi '", false);
    }

    public function test_single_choice_whatsapp_style_vote_switch_and_toggle_cancel(): void
    {
        $author = User::factory()->create();
        $voter1 = User::factory()->create(['name' => 'Voter Satu', 'username' => 'voter1']);
        $voter2 = User::factory()->create(['name' => 'Voter Dua', 'username' => 'voter2']);

        $post = Post::create([
            'user_id' => $author->id,
            'title' => 'Polling Bahasa',
            'content' => 'Pilih satu saja.',
            'status' => 'published',
        ]);

        $poll = $post->poll()->create([
            'question' => 'Bahasa terbaik?',
            'allow_multiple' => false,
        ]);
        $optA = $poll->options()->create(['option_text' => 'PHP', 'sort_order' => 0]);
        $optB = $poll->options()->create(['option_text' => 'Python', 'sort_order' => 1]);

        $this->postJson(route('polls.vote', $poll), ['option_id' => $optA->id])
            ->assertUnauthorized();

        $this->actingAs($voter1)
            ->postJson(route('polls.vote', $poll), ['option_id' => $optA->id])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'poll' => [
                    'total_votes' => 1,
                    'unique_voters' => 1,
                    'user_voted_option_ids' => [$optA->id],
                ],
            ]);

        $this->actingAs($voter1)
            ->postJson(route('polls.vote', $poll), ['option_id' => $optB->id])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'poll' => [
                    'total_votes' => 1,
                    'unique_voters' => 1,
                    'user_voted_option_ids' => [$optB->id],
                ],
            ]);

        $this->actingAs($voter2)
            ->postJson(route('polls.vote', $poll), ['option_id' => $optA->id])
            ->assertOk()
            ->assertJsonPath('poll.total_votes', 2)
            ->assertJsonPath('poll.options.0.option_number', 1)
            ->assertJsonPath('poll.options.1.option_number', 2)
            ->assertJsonPath('poll.options.0.percentage', 50)
            ->assertJsonPath('poll.options.1.percentage', 50);

        $this->assertDatabaseHas('poll_votes', [
            'poll_id' => $poll->id,
            'poll_option_id' => $optA->id,
            'user_id' => $voter2->id,
        ]);
        $this->assertDatabaseMissing('poll_votes', [
            'poll_id' => $poll->id,
            'poll_option_id' => $optB->id,
            'user_id' => $voter2->id,
        ]);

        $this->actingAs($voter1)
            ->postJson(route('polls.vote', $poll), ['option_id' => $optB->id])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'poll' => [
                    'total_votes' => 1,
                    'unique_voters' => 1,
                    'user_voted_option_ids' => [],
                ],
            ]);

        $this->actingAs($author)
            ->getJson(route('polls.voters', $poll))
            ->assertOk()
            ->assertJsonPath('poll.options.0.voters.0.username', 'voter2')
            ->assertJsonCount(0, 'poll.options.1.voters');
    }

    public function test_multiple_choice_poll_and_close_reopen_expiry_constraints(): void
    {
        $author = User::factory()->create();
        $other = User::factory()->create();

        $post = Post::create([
            'user_id' => $author->id,
            'title' => 'Polling Multi Opsi',
            'content' => 'Boleh pilih lebih dari satu.',
            'status' => 'published',
        ]);

        $poll = $post->poll()->create([
            'question' => 'Skill yang dikuasai?',
            'allow_multiple' => true,
        ]);
        $opt1 = $poll->options()->create(['option_text' => 'Laravel', 'sort_order' => 0]);
        $opt2 = $poll->options()->create(['option_text' => 'Alpine.js', 'sort_order' => 1]);
        $opt3 = $poll->options()->create(['option_text' => 'Tailwind', 'sort_order' => 2]);

        $this->actingAs($other)
            ->postJson(route('polls.vote', $poll), ['option_id' => $opt1->id])
            ->assertOk();

        $this->actingAs($other)
            ->postJson(route('polls.vote', $poll), ['option_id' => $opt2->id])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'poll' => [
                    'total_votes' => 2,
                    'unique_voters' => 1,
                    'user_voted_option_ids' => [$opt1->id, $opt2->id],
                ],
            ]);

        $this->actingAs($other)
            ->postJson(route('polls.vote', $poll), ['option_id' => $opt1->id])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'poll' => [
                    'total_votes' => 1,
                    'unique_voters' => 1,
                    'user_voted_option_ids' => [$opt2->id],
                ],
            ]);

        $this->actingAs($other)
            ->postJson(route('polls.toggle-close', $poll))
            ->assertForbidden();

        $this->actingAs($author)
            ->postJson(route('polls.toggle-close', $poll))
            ->assertOk()
            ->assertJsonPath('poll.is_closed', true);

        $this->actingAs($other)
            ->postJson(route('polls.vote', $poll), ['option_id' => $opt3->id])
            ->assertStatus(422);

        $this->actingAs($author)
            ->postJson(route('polls.toggle-close', $poll))
            ->assertOk()
            ->assertJsonPath('poll.is_closed', false);

        $poll->update(['ends_at' => now()->subMinute()]);

        $this->actingAs($other)
            ->postJson(route('polls.vote', $poll), ['option_id' => $opt3->id])
            ->assertStatus(422);
    }

    public function test_polling_feed_tab_filters_posts_and_shows_empty_state(): void
    {
        $author = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();

        $this->actingAs($outsider)
            ->get(route('dashboard', ['tab' => 'polling']))
            ->assertOk()
            ->assertSee('Polling')
            ->assertSee('Belum ada postingan dengan polling.');

        $regularPost = Post::create([
            'user_id' => $author->id,
            'title' => 'Postingan Biasa Tanpa Polling',
            'content' => 'Isi biasa.',
            'status' => 'published',
        ]);

        $pollPost = Post::create([
            'user_id' => $author->id,
            'title' => 'Postingan Dengan Polling Publik',
            'content' => 'Ayo pilih.',
            'status' => 'published',
        ]);
        $publicPoll = $pollPost->poll()->create([
            'question' => 'Pertanyaan Publik?',
            'allow_multiple' => false,
        ]);
        $publicPoll->options()->create(['option_text' => 'Ya', 'sort_order' => 0]);
        $publicPoll->options()->create(['option_text' => 'Tidak', 'sort_order' => 1]);

        $draftPollPost = Post::create([
            'user_id' => $author->id,
            'title' => 'Draft Polling Tersembunyi',
            'content' => 'Masih draft.',
            'status' => 'draft',
        ]);
        $draftPoll = $draftPollPost->poll()->create([
            'question' => 'Pertanyaan Draft?',
            'allow_multiple' => false,
        ]);
        $draftPoll->options()->create(['option_text' => 'A', 'sort_order' => 0]);
        $draftPoll->options()->create(['option_text' => 'B', 'sort_order' => 1]);

        $privateCommunity = Community::create([
            'name' => 'komunitas-privat-tab',
            'description' => 'Privat.',
            'created_by' => $author->id,
            'is_private' => true,
        ]);
        $privateCommunity->members()->attach([
            $author->id => ['role' => 'admin'],
            $member->id => ['role' => 'member'],
        ]);

        $privatePollPost = Post::create([
            'user_id' => $author->id,
            'community_id' => $privateCommunity->id,
            'title' => 'Postingan Polling Privat',
            'content' => 'Khusus anggota.',
            'status' => 'published',
        ]);
        $privatePoll = $privatePollPost->poll()->create([
            'question' => 'Pertanyaan Privat?',
            'allow_multiple' => false,
        ]);
        $privatePoll->options()->create(['option_text' => 'Setuju', 'sort_order' => 0]);
        $privatePoll->options()->create(['option_text' => 'Batal', 'sort_order' => 1]);

        $this->actingAs($outsider)
            ->get(route('dashboard', ['tab' => 'polling']))
            ->assertOk()
            ->assertSee($pollPost->title)
            ->assertDontSee($regularPost->title)
            ->assertDontSee($draftPollPost->title)
            ->assertDontSee($privatePollPost->title);

        $this->get('/?tab=polling')
            ->assertOk()
            ->assertSee($pollPost->title)
            ->assertDontSee($regularPost->title)
            ->assertDontSee($privatePollPost->title);

        $this->actingAs($outsider)
            ->get(route('posts.feed', ['tab' => 'polling']))
            ->assertOk()
            ->assertSee($pollPost->title)
            ->assertDontSee($regularPost->title)
            ->assertDontSee($privatePollPost->title);

        $this->actingAs($member)
            ->getJson(route('posts.feed.order', ['tab' => 'polling']))
            ->assertOk()
            ->assertExactJson(['ids' => [$privatePollPost->id, $pollPost->id]]);
    }

    public function test_poll_post_image_url_uses_current_request_host_in_polling_tab(): void
    {
        Storage::fake('public');

        $author = User::factory()->create();

        $this->actingAs($author)
            ->post(route('posts.store'), [
                'title' => 'Polling Bergambar',
                'content' => 'Tes gambar bersama polling.',
                'images' => [UploadedFile::fake()->image('banner-test.png', 640, 480)],
                'poll_enabled' => '1',
                'poll_question' => 'Pilih pantai favorit:',
                'poll_options' => ['Pasir Putih', 'Sari Ringgung'],
            ])
            ->assertRedirect();

        $post = Post::with(['images', 'poll'])->where('title', 'Polling Bergambar')->firstOrFail();
        $this->assertCount(1, $post->images);
        $this->assertNotNull($post->poll);

        $imagePath = $post->images->first()->image_path;
        Storage::disk('public')->assertExists($imagePath);

        $this->actingAs($author)
            ->get('http://127.0.0.1:8000/dashboard?tab=polling')
            ->assertOk()
            ->assertSee('http://127.0.0.1:8000/storage/' . $imagePath, false)
            ->assertDontSee('http://localhost/storage/' . $imagePath, false);

        $this->actingAs($author)
            ->get('http://127.0.0.1:8000/feed?tab=polling')
            ->assertOk()
            ->assertSee('http://127.0.0.1:8000/storage/' . $imagePath, false);
    }

    public function test_private_community_poll_isolation_edit_and_missing_schema_safety(): void
    {
        $creator = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();

        $privateCommunity = Community::create([
            'name' => 'privat-poll',
            'description' => 'Khusus member.',
            'created_by' => $creator->id,
            'is_private' => true,
        ]);
        $privateCommunity->members()->attach([
            $creator->id => ['role' => 'admin'],
            $member->id => ['role' => 'member'],
        ]);

        $post = Post::create([
            'user_id' => $creator->id,
            'community_id' => $privateCommunity->id,
            'title' => 'Diskusi Privat Dengan Polling',
            'content' => 'Konten internal.',
            'status' => 'published',
        ]);

        $poll = $post->poll()->create([
            'question' => 'Setuju kebijakan baru?',
            'allow_multiple' => false,
        ]);
        $yes = $poll->options()->create(['option_text' => 'Setuju', 'sort_order' => 0]);
        $no = $poll->options()->create(['option_text' => 'Tidak', 'sort_order' => 1]);

        $this->actingAs($outsider)->getJson(route('posts.poll.show', $post))->assertForbidden();
        $this->actingAs($outsider)->postJson(route('polls.vote', $poll), ['option_id' => $yes->id])->assertForbidden();
        $this->actingAs($outsider)->getJson(route('polls.voters', $poll))->assertForbidden();

        $this->actingAs($member)
            ->get(route('communities.show', $privateCommunity->name))
            ->assertOk()
            ->assertSee('Setuju kebijakan baru?');

        $this->actingAs($member)
            ->postJson(route('polls.vote', $poll), ['option_id' => $yes->id])
            ->assertOk();

        $this->actingAs($creator)
            ->patch(route('posts.update', $post), [
                'title' => $post->title,
                'content' => $post->content,
                'remove_poll' => '1',
            ])
            ->assertRedirect(route('posts.show', $post));

        $this->assertNull($post->fresh()->poll);

        Schema::dropIfExists('poll_votes');
        Schema::dropIfExists('poll_options');
        Schema::dropIfExists('polls');
        SafeSchema::flush();

        $this->actingAs($member)->get(route('dashboard'))->assertOk();
        $this->actingAs($member)->get(route('dashboard', ['tab' => 'polling']))->assertOk();
        $this->actingAs($member)->get(route('posts.feed', ['tab' => 'polling']))->assertOk();
        $this->actingAs($member)->get(route('posts.show', $post))->assertOk();
        $this->actingAs($member)->get(route('communities.show', $privateCommunity->name))->assertOk();
    }
}
