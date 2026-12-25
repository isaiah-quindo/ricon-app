<?php

namespace Tests\Feature;

use App\Mail\VolunteerApplicationReceived;
use App\Models\User;
use App\Models\VolunteerApplication;
use App\Models\VolunteerRole;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class VolunteerRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Notification::fake();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'full_name'             => 'Joanna Reyes',
            'email'                 => 'Joanna@Example.com',
            'password'              => 'mountain-pass',
            'password_confirmation' => 'mountain-pass',
            'mobile_number'         => '09171234567',
            'city_province'         => 'Baguio City',
            'shirt_size'            => 'M',
            'running_experience'    => ['Trail Runner'],
            'years_running'         => '3–5 years',
            'skills_certifications' => ['Driving'],
            'preferred_roles'       => VolunteerRole::whereIn('name', ['Sweepers', 'Driver'])->pluck('id')->all(),
            'motivation'            => 'Someone handed me soup at km 70.',
            'heard_from'            => 'I ran a RiCON race',
        ], $overrides);
    }

    private function apply(array $overrides = [])
    {
        return $this->postJson('/volunteer/apply', $this->payload($overrides));
    }

    private function volunteer(array $attributes = []): User
    {
        return User::factory()->create(['role' => 'volunteer'] + $attributes);
    }

    private function verificationUrl(User $user): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
    }

    public function test_the_page_shows_the_form_and_all_roles(): void
    {
        $this->assertSame(19, VolunteerRole::count());

        $this->get('/volunteer/apply')
            ->assertOk()
            ->assertSee('Why do you want to volunteer?')
            ->assertSee('Logistics &amp; Setup/Teardown Crew', false)
            ->assertSee('id="vol_password"', false);
    }

    public function test_the_landing_page_is_public_and_leads_to_the_form(): void
    {
        $this->get('/volunteer')
            ->assertOk()
            ->assertSee(route('volunteer.apply'))
            ->assertSee('Drop-Bag Coordinator')
            ->assertDontSee('id="volForm"', false);

        $this->get('/programs/volunteer')->assertNotFound();
    }

    public function test_a_role_picked_on_the_landing_page_is_ticked_in_the_form(): void
    {
        $role = VolunteerRole::firstWhere('name', 'Sweepers');

        $this->get('/volunteer')->assertSee(route('volunteer.apply', ['role' => $role->id]));
        $this->get('/volunteer/apply?role=' . $role->id)
            ->assertSee('You picked')
            ->assertSee('value="' . $role->id . '" checked', false);

        $this->get('/volunteer/apply?role=nonsense')->assertOk()->assertDontSee('You picked');
        $this->get('/volunteer/apply?role[]=x')->assertOk()->assertDontSee('You picked');
    }

    public function test_the_landing_page_sends_applicants_to_their_dashboard(): void
    {
        $this->apply()->assertOk();

        $this->get('/volunteer')->assertSee('My Application')->assertSee(route('volunteer.dashboard'))->assertDontSee(route('volunteer.apply'));
    }

    public function test_applying_creates_a_volunteer_account_and_application(): void
    {
        $this->apply()->assertOk()->assertJson(['status' => 'created', 'verify_email' => true]);

        $user = User::sole();
        $this->assertSame('joanna@example.com', $user->email);
        $this->assertSame('volunteer', $user->role);
        $this->assertAuthenticatedAs($user);

        $application = VolunteerApplication::sole();
        $this->assertTrue($application->user->is($user));
        $this->assertSame('received', $application->status->value);
        $this->assertSame(['Sweepers', 'Driver'], $application->roleNames());

        Notification::assertSentTo($user, VerifyEmail::class);
        Mail::assertSent(VolunteerApplicationReceived::class, fn ($mail) => $mail->hasTo('joanna@example.com')
            && str_contains($mail->render(), 'Sweepers, Driver'));
    }

    public function test_the_emails_render_with_the_right_links_and_answers(): void
    {
        $this->apply()->assertOk();
        $user = User::sole();
        $mail = new VolunteerApplicationReceived(VolunteerApplication::sole());

        $mail->assertSeeInHtml('Sweepers');
        $mail->assertSeeInHtml(route('volunteer.dashboard'));
        $mail->assertSeeInHtml('Verify your email');
        $mail->assertSeeInText('Baguio City');

        $verify = (new VerifyEmail)->toMail($user);
        $html = (string) $verify->render();
        $this->assertSame('Verify your email for RiCON', $verify->subject);
        $this->assertStringContainsString('/verify-email/' . $user->id . '/', $html);
        $this->assertStringContainsString('follow your volunteer application', $html);

        // Someone already verified isn't asked to do it again.
        $user->markEmailAsVerified();
        (new VolunteerApplicationReceived(VolunteerApplication::sole()))->assertDontSeeInHtml('Verify your email');
    }

    public function test_role_and_status_cannot_be_set_through_the_form(): void
    {
        $this->apply(['role' => 'admin', 'status' => 'approved', 'user_id' => 999])->assertOk();

        $this->assertSame('volunteer', User::sole()->role);
        $this->assertSame('received', VolunteerApplication::sole()->status->value);
        $this->assertSame(User::sole()->id, VolunteerApplication::sole()->user_id);
    }

    public function test_invalid_answers_create_nothing(): void
    {
        $this->apply([
            'password_confirmation' => 'different',
            'shirt_size'            => 'Huge',
            'preferred_roles'       => VolunteerRole::limit(4)->pluck('id')->all(),
            'motivation'            => '',
        ])->assertStatus(422)->assertJsonValidationErrors(['password', 'shirt_size', 'preferred_roles', 'motivation']);

        $this->assertSame(0, User::count());
        $this->assertSame(0, VolunteerApplication::count());
    }

    public function test_an_email_with_an_account_must_log_in_first(): void
    {
        $this->volunteer(['email' => 'joanna@example.com']);

        $this->apply()->assertStatus(422)->assertJsonValidationErrors('email');
        $this->assertSame(0, VolunteerApplication::count());
    }

    public function test_a_returning_volunteer_can_apply_again_once_the_last_application_is_closed(): void
    {
        $user = $this->volunteer();
        $this->actingAs($user);

        $this->apply()->assertOk()->assertJson(['verify_email' => false]);
        $this->apply()->assertStatus(422)->assertJsonValidationErrors('application');
        $this->get('/volunteer/apply')->assertSee('already have an application under review')->assertDontSee('id="volForm"', false);

        $application = VolunteerApplication::sole();
        $this->assertSame($user->email, $application->email);
        $application->status = 'declined';
        $application->save();

        $this->get('/volunteer/apply')->assertSee('id="volForm"', false)->assertDontSee('id="vol_password"', false);
        $this->apply()->assertOk();
        $this->assertSame(1, User::count());
        $this->assertSame(2, $user->volunteerApplications()->count());
    }

    public function test_admins_are_asked_to_log_out_and_cannot_apply(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        $this->get('/volunteer/apply')->assertOk()->assertSee('Log Out and Apply')->assertDontSee('id="volForm"', false);
        $this->apply()->assertForbidden();

        $this->assertDatabaseCount('volunteer_applications', 0);
        $this->assertSame('admin', $admin->fresh()->role);
    }

    public function test_a_volunteer_can_log_out_from_the_form_and_return_to_it(): void
    {
        $this->actingAs($this->volunteer());
        $this->get('/volunteer/apply')->assertSee('Not you? Log out')->assertSee('id="volForm"', false);

        $this->post('/logout', ['next' => 'volunteer.apply'])->assertRedirect(route('volunteer.apply'));
        $this->assertGuest();
        $this->get('/volunteer/apply')->assertDontSee('Not you? Log out');

        // Any other target is ignored.
        $this->actingAs($this->volunteer());
        $this->post('/logout', ['next' => 'https://example.com'])->assertRedirect('/');
    }

    public function test_the_portal_needs_a_login_and_a_verified_email(): void
    {
        $this->get('/volunteer/dashboard')->assertRedirect('/login');
        $this->actingAs($this->volunteer(['email_verified_at' => null]))
            ->get('/volunteer/dashboard')->assertRedirect('/verify-email');
    }

    public function test_volunteers_see_only_their_own_application(): void
    {
        $this->apply()->assertOk();
        $owner = User::sole();
        $owner->markEmailAsVerified();

        $this->actingAs($owner)->get('/volunteer/dashboard')->assertOk()->assertSee('Under review')->assertSee('Sweepers, Driver');
        $this->actingAs($this->volunteer())->get('/volunteer/dashboard')->assertOk()->assertDontSee('Sweepers')->assertSee('not applied');
    }

    public function test_login_and_verification_lead_to_the_portal(): void
    {
        $user = $this->volunteer(['email_verified_at' => null]);

        // The link is opened on a device that isn't logged in yet.
        $url = $this->verificationUrl($user);
        $this->get($url)->assertRedirect('/login');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect($url);
        $this->get($url)->assertRedirect('/volunteer/dashboard?verified=1');
        $this->get('/volunteer/dashboard?verified=1')->assertOk()->assertSee('Your email is verified.');
        $this->get('/volunteer/dashboard')->assertOk()->assertDontSee('Your email is verified.');
        $this->get('/login')->assertRedirect('/volunteer/dashboard');
    }

    public function test_older_applications_are_linked_only_after_the_email_is_verified(): void
    {
        $old = VolunteerApplication::create([
            'full_name' => 'Joanna Reyes', 'email' => 'JOANNA@example.com', 'mobile_number' => '0917', 'city_province' => 'Baguio',
            'running_experience' => ['Trail Runner'], 'years_running' => '3–5 years', 'preferred_role' => 'Other', 'preferred_role_other' => 'Cook',
        ]);
        $user = $this->volunteer(['email' => 'joanna@example.com', 'email_verified_at' => null]);
        $this->assertNull($old->fresh()->user_id);

        $this->actingAs($user)->get($this->verificationUrl($user));

        $this->assertSame($user->id, $old->fresh()->user_id);
        $this->assertSame(['Cook'], $old->fresh()->roleNames());
    }

    public function test_volunteers_have_no_admin_access(): void
    {
        $this->actingAs($this->volunteer());

        $adminRoutes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => preg_match('#^admin(/|$)#', $r->uri()));
        $this->assertNotEmpty($adminRoutes);

        foreach ($adminRoutes as $route) {
            $this->assertContains('auth', $route->gatherMiddleware(), $route->uri());
            $this->assertContains('admin', $route->gatherMiddleware(), $route->uri());

            if (in_array('GET', $route->methods()) && ! str_contains($route->uri(), '{')) {
                $this->get($route->uri())->assertForbidden();
            }
        }
    }

    public function test_admins_can_read_and_export_the_new_answers(): void
    {
        $this->apply()->assertOk();
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get('/admin/volunteer-applications')->assertOk()->assertSee('Sweepers, Driver');
        $this->get('/admin/volunteer-applications/' . VolunteerApplication::sole()->id)
            ->assertOk()->assertSee('Someone handed me soup at km 70.');
        $this->assertStringContainsString('Sweepers; Driver', $this->get('/admin/volunteer-applications/export')->streamedContent());
    }
}
