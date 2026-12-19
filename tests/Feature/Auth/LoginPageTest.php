<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The login page is a plain HTML form sent by the browser (resources/js/pages/auth/Login.vue).
 */
class LoginPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_gets_the_csrf_token_and_starts_empty()
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/Login')
                ->where('csrfToken', fn (string $token) => $token === session()->token())
                ->where('email', '')
                ->where('remember', false));
    }

    public function test_a_wrong_password_comes_back_with_the_email_and_remember_me_but_never_the_password()
    {
        User::factory()->create(['email' => 'owner@example.com']);

        $this->from(route('login'))
            ->post(route('login.store'), ['email' => 'owner@example.com', 'password' => 'wrong-password', 'remember' => 'on'])
            ->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertNull(session()->getOldInput('password'));

        $this->get(route('login'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('email', 'owner@example.com')
                ->where('remember', true)
                ->where('errors.email', 'These credentials do not match our records.'));
    }

    public function test_remember_me_as_a_plain_checkbox_keeps_the_login()
    {
        $user = User::factory()->create();

        $response = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password', 'remember' => 'on']);

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
        $response->assertCookie(Auth::guard('web')->getRecallerName());
    }

    public function test_without_remember_me_there_is_no_long_login_cookie()
    {
        $user = User::factory()->create();

        $response = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
        $response->assertCookieMissing(Auth::guard('web')->getRecallerName());
    }

    public function test_an_expired_login_page_leads_back_to_a_fresh_one_with_a_message()
    {
        // Tests normally skip the CSRF check; this one keeps it, to send a login with a stale token.
        $this->app->bind(PreventRequestForgery::class, fn (Application $app) => new class($app, $app->make(Encrypter::class)) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $user = User::factory()->create();

        $this->post(route('login.store'), ['_token' => 'stale', 'email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', 'The login page had expired. Please log in again.');

        $this->assertGuest();
    }
}
