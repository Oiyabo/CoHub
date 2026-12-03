<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertRedirect('/?auth=forgot');
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $response = $this->from('/')->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
        $response->assertRedirect('/')
            ->assertSessionHas('auth_modal', 'forgot')
            ->assertSessionHas('forgot_status');

        $this->get('/')
            ->assertOk()
            ->assertSee("authModal: 'forgot'", false)
            ->assertSee(session('forgot_status'));
    }

    public function test_generic_session_status_does_not_open_forgot_modal(): void
    {
        $this->withSession(['status' => 'Operasi berhasil.'])
            ->get('/')
            ->assertOk()
            ->assertSee('authModal: null', false);
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $response = $this->get('/reset-password/'.$notification->token);

            $response->assertRedirect();

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('dashboard', absolute: false))
                ->assertCookie(Auth::guard('web')->getRecallerName());

            $this->assertAuthenticatedAs($user);

            return true;
        });
    }

    public function test_blocked_user_is_not_logged_in_after_password_reset(): void
    {
        Notification::fake();

        $user = User::factory()->create(['is_blocked' => true]);

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response
                ->assertSessionHasErrors('email')
                ->assertRedirect(route('login'))
                ->assertCookieMissing(Auth::guard('web')->getRecallerName());

            $this->assertGuest();

            return true;
        });
    }
}
