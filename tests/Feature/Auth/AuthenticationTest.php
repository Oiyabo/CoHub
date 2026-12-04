<?php

namespace Tests\Feature\Auth;

use App\Models\Community;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertRedirect('/?auth=login');
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_authenticate_using_username(): void
    {
        $user = User::factory()->create([
            'username' => 'customuser123',
            'password' => 'password',
        ]);

        $response = $this->post('/login', [
            'login' => 'customuser123',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_not_authenticate_using_display_name(): void
    {
        User::factory()->create([
            'name' => 'Budi Santoso',
            'username' => 'budi_unik',
            'password' => 'password',
        ]);

        $response = $this->post('/login', [
            '_auth_form' => 'login',
            'login' => 'Budi Santoso',
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors('login');
    }

    public function test_login_redirect_preserves_flashed_errors_across_modal_redirect(): void
    {
        $user = User::factory()->create(['is_blocked' => true]);
        $token = \Illuminate\Support\Facades\Password::createToken($user);

        $resetRes = $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

        $resetRes->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $loginRedirect = $this->get(route('login'));
        $loginRedirect->assertRedirect('/?auth=login')
            ->assertSessionHasErrors('email');

        $homeRes = $this->get('/?auth=login');
        $homeRes->assertOk()
            ->assertSee("authModal: 'login'", false)
            ->assertSee('Akun Anda telah diblokir oleh Administrator.');
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    public function test_session_id_is_regenerated_on_login_and_invalidated_on_logout(): void
    {
        $user = User::factory()->create();

        $this->get('/');
        $initialSessionId = session()->getId();
        $initialToken = csrf_token();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
        $loggedInSessionId = session()->getId();
        $this->assertNotSame($initialSessionId, $loggedInSessionId);

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
        $this->assertNotSame($loggedInSessionId, session()->getId());
        $this->assertNotSame($initialToken, csrf_token());
    }

    public function test_blocked_user_active_session_is_invalidated_immediately(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $author = User::factory()->create();
        $post = Post::create([
            'user_id' => $author->id,
            'title' => 'Post Uji',
            'content' => 'Konten uji',
            'status' => 'published',
        ]);

        // Login normal
        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $sessionIdBeforeBlock = session()->getId();

        // User diblokir saat sesi masih aktif (simulasikan request berikutnya yang memuat ulang user dari session/DB)
        $user->update(['is_blocked' => true]);
        $this->app['auth']->forgetGuards();

        // Request halaman terproteksi harus memutus sesi
        $this->get(route('dashboard'))
            ->assertRedirect('/?auth=login')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertNotSame($sessionIdBeforeBlock, session()->getId());

        // Request JSON saat user diblokir juga harus memutus sesi & mengembalikan 403
        $this->actingAs($user->fresh())
            ->postJson(route('api.posts.vote', $post), ['vote_type' => 'upvote'])
            ->assertStatus(403)
            ->assertJson(['success' => false]);
        $this->assertGuest();

        // Admin yang diblokir juga harus ter-logout dan sesi di-invalidate saat akses /admin
        $blockedAdmin = User::factory()->create(['role' => 'admin', 'is_blocked' => true]);
        $this->actingAs($blockedAdmin)
            ->get(route('admin.dashboard'))
            ->assertRedirect('/?auth=login');
        $this->assertGuest();
    }

    public function test_login_rate_limiting_blocks_after_five_failed_attempts(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'email' => $user->email,
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('email');
        }

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_protected_routes_require_authentication(): void
    {
        $author = User::factory()->create();
        $community = Community::create([
            'name' => 'comm-auth-check',
            'created_by' => $author->id,
        ]);
        $post = Post::create([
            'user_id' => $author->id,
            'community_id' => $community->id,
            'title' => 'Post Uji Auth',
            'content' => 'Konten',
            'status' => 'published',
        ]);

        // Halaman & aksi web yang wajib login harus redirect ke login
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('search.index'))->assertRedirect(route('login'));
        $this->get(route('profile.edit'))->assertRedirect(route('login'));
        $this->get(route('saved.index'))->assertRedirect(route('login'));
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
        $this->get(route('communities.create'))->assertRedirect(route('login'));
        $this->get(route('communities.edit', $community->name))->assertRedirect(route('login'));
        $this->get(route('posts.drafts'))->assertRedirect(route('login'));
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));

        // Endpoint JSON / API yang wajib login harus mengembalikan 401
        $this->getJson(route('communities.check-name', ['name' => 'comm-auth-check']))->assertUnauthorized();
        $this->postJson(route('api.posts.vote', $post), ['vote_type' => 'upvote'])->assertUnauthorized();
        $this->postJson(route('comments.store', $post), ['content' => 'Tes'])->assertUnauthorized();
        $this->postJson(route('reports.store'), [
            'reportable_type' => 'post',
            'reportable_id' => $post->id,
            'reason' => 'Spam',
        ])->assertUnauthorized();
    }

    public function test_authenticated_user_is_redirected_away_from_guest_auth_routes(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('login'))->assertRedirect(route('dashboard', absolute: false));
        $this->actingAs($user)->get(route('register'))->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_auth_modals_and_profile_password_form_render_shared_visibility_toggles(): void
    {
        $response = $this->get('/');
        $response->assertOk()
            ->assertSee('id="modal_login_password"', false)
            ->assertSee('id="modal_register_password"', false)
            ->assertSee('id="modal_register_password_confirmation"', false)
            ->assertSee('id="modal_reset_password"', false)
            ->assertSee('id="modal_reset_password_confirmation"', false)
            ->assertSee(":type=\"showPassword ? 'text' : 'password'\"", false)
            ->assertSee('showPassword = !showPassword', false)
            ->assertSee('d="m2 2 20 20"', false);

        $html = $response->getContent();
        $this->assertSame(5, substr_count($html, 'showPassword = !showPassword'));
        $this->assertSame(5, substr_count($html, '<svg x-show="showPassword"'));
        $this->assertSame(5, substr_count($html, '<svg x-show="!showPassword"'));
        // 3 Alpine state scopes: 1 login + 1 shared register + 1 shared reset
        $this->assertSame(3, substr_count($html, 'x-data="{ showPassword: false }"'));

        $user = User::factory()->create();
        $profileRes = $this->actingAs($user)->get(route('profile.edit'))->assertOk()
            ->assertSee('id="update_password_current_password"', false)
            ->assertSee('id="update_password_password"', false)
            ->assertSee('id="update_password_password_confirmation"', false);

        $profileHtml = $profileRes->getContent();
        $this->assertSame(3, substr_count($profileHtml, 'showPassword = !showPassword'));
        // 2 Alpine state scopes: 1 current_password + 1 shared new password & confirmation
        $this->assertSame(2, substr_count($profileHtml, 'x-data="{ showPassword: false }"'));
    }
}
