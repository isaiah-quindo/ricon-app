<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/signup');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        Notification::fake();
        $this->get('/login')->assertSee(route('register'));

        $response = $this->post('/signup', [
            'first_name' => 'Maria Alessandra',
            'last_name' => 'Dela Cruz',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        // Signing up neither logs the person in nor makes them an admin.
        $response->assertRedirect(route('register.success'));
        $this->assertGuest();
        $this->assertSame('user', User::firstWhere('email', 'test@example.com')->role);
        $this->assertSame('Maria Alessandra Dela Cruz', User::sole()->name);
        Notification::assertSentTo(User::firstWhere('email', 'test@example.com'), VerifyEmail::class);
        $this->get(route('register.success'))->assertOk()->assertSee('test@example.com')->assertDontSee('admin', false);
        $this->get(route('register.success'))->assertOk()->assertSee('your email address');

        // Asking for a new link goes through login to the page that sends one.
        $this->get(route('verification.notice'))->assertRedirect(route('login'));
        $this->post('/login', ['email' => 'test@example.com', 'password' => 'password'])->assertRedirect(route('verification.notice'));
    }

    public function test_both_names_are_needed(): void
    {
        $this->post('/signup', ['name' => 'Only One', 'first_name' => 'Only'])->assertSessionHasErrors('last_name')->assertSessionDoesntHaveErrors('first_name');
    }

    public function test_capital_letters_in_an_email_do_not_matter(): void
    {
        Notification::fake();
        $data = ['first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => ' Ana@Example.COM', 'password' => 'password', 'password_confirmation' => 'password'];
        $this->post('/signup', $data)->assertSessionHasNoErrors();
        $ana = User::sole();
        $this->assertSame('ana@example.com', $ana->email);
        $this->post('/signup', $data)->assertSessionHasErrors('email');

        $this->post('/forgot-password', ['email' => 'ANA@example.com'])->assertSessionHasNoErrors();
        Notification::assertSentTo($ana, ResetPassword::class, fn ($mail) => (bool) $this->post('/reset-password', [
            'token' => $mail->token, 'email' => 'aNa@example.com', 'password' => 'new-password', 'password_confirmation' => 'new-password',
        ])->assertSessionHasNoErrors());
        $this->post('/login', ['email' => 'ANA@EXAMPLE.COM', 'password' => 'new-password']);
        $this->assertAuthenticatedAs($ana);
    }

    public function test_a_mail_problem_still_shows_the_confirmation(): void
    {
        Event::listen(NotificationSending::class, fn () => throw new \RuntimeException('Mail is down'));
        $data = ['first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => 'ana@example.com', 'password' => 'password', 'password_confirmation' => 'password'];

        $this->post('/signup', $data)->assertRedirect(route('register.success'));
        $this->get(route('register.success'))->assertSee('Check your email')->assertSee('ana@example.com');
        $this->post('/signup', $data)->assertSessionHasErrors(['email' => 'This email already has an account. Log in instead.']);
    }

    public function test_the_old_address_goes_to_signup(): void
    {
        $this->get('/user-register')->assertRedirect('/signup');
    }
}
