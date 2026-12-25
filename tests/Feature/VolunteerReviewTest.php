<?php

namespace Tests\Feature;

use App\Enums\VolunteerApplicationStatus as Status;
use App\Mail\VolunteerApplicationApproved;
use App\Mail\VolunteerApplicationDeclined;
use App\Models\User;
use App\Models\VolunteerApplication;
use App\Models\VolunteerRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class VolunteerReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private VolunteerApplication $application;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->admin = User::factory()->create(['role' => 'admin', 'name' => 'Race Director']);
        $this->application = $this->makeApplication('Joanna Reyes');
    }

    private function makeApplication(string $name): VolunteerApplication
    {
        $user = User::factory()->create(['role' => 'volunteer', 'name' => $name]);
        $application = new VolunteerApplication([
            'full_name' => $name, 'email' => $user->email, 'mobile_number' => '09171234567', 'city_province' => 'Baguio City',
            'shirt_size' => 'M', 'running_experience' => ['Trail Runner'], 'years_running' => '3–5 years',
            'motivation' => 'Soup.',
        ]);
        $application->user()->associate($user);
        $application->save();
        $application->preferredRoles()->attach($this->role('Sweepers'));

        return $application;
    }

    private function role(string $name): VolunteerRole
    {
        return VolunteerRole::where('name', $name)->sole();
    }

    private function url(string $action = ''): string
    {
        return rtrim("/admin/volunteer-applications/{$this->application->id}/{$action}", '/');
    }

    public function test_only_admins_can_change_a_volunteers_shirt_size(): void
    {
        $this->actingAs($this->application->user)->patch($this->url('shirt-size'), ['shirt_size' => 'XL']);
        $this->assertSame('M', $this->application->fresh()->shirt_size);

        $this->actingAs($this->admin)->patch($this->url('shirt-size'), ['shirt_size' => 'Huge'])->assertSessionHasErrors('shirt_size');
        $this->patch($this->url('shirt-size'), ['shirt_size' => 'XL', 'full_name' => 'Someone Else'])->assertSessionHas('success');
        $this->assertSame(['XL', 'Joanna Reyes'], [$this->application->fresh()->shirt_size, $this->application->fresh()->full_name]);
        $this->get($this->url())->assertOk()->assertSee(route('admin.volunteer-applications.shirt-size', $this->application));
    }

    public function test_approved_volunteers_get_an_id_that_is_never_reused(): void
    {
        $ben     = $this->makeApplication('Ben Cruz');
        $approve = fn (VolunteerApplication $person) => $this->actingAs($this->admin)->post("/admin/volunteer-applications/{$person->id}/approve");
        $reopen  = fn (VolunteerApplication $person) => $this->post("/admin/volunteer-applications/{$person->id}/reopen");
        $code    = fn (VolunteerApplication $person) => $person->fresh()->volunteer_code;

        $this->assertNull($code($this->application));
        $approve($this->application);
        $approve($ben);
        $approve($ben);
        $this->assertSame(['RV-0001', 'RV-0002'], [$code($this->application), $code($ben)]);

        // Reopening keeps it, and nobody else gets it meanwhile.
        $reopen($ben);
        $approve($cara = $this->makeApplication('Cara Lim'));
        $approve($ben);
        $this->assertSame(['RV-0002', 'RV-0003'], [$code($ben), $code($cara)]);

        // Declined later, then applied again: the number moves to the new application.
        $reopen($ben);
        $ben->fresh()->forceFill(['status' => 'declined'])->save();
        $this->travel(1)->days();
        $again = $ben->fresh()->replicate(['volunteer_number', 'reviewed_by', 'reviewed_at']);
        $again->forceFill(['status' => 'received'])->save();
        $approve($again);
        $this->assertSame([null, 'RV-0002'], [$code($ben), $code($again)]);

        foreach (['RV-0002', 'rv2'] as $term) {
            $this->assertSame(['Ben Cruz'], $this->get(route('admin.volunteers.index', ['search' => $term]))->assertSee('RV-0002')->viewData('volunteers')->pluck('full_name')->all());
        }
        $this->assertStringContainsString('RV-0002,"Ben Cruz"', $this->get(route('admin.volunteers.export'))->streamedContent());
        $this->assertSame('RV-12345', (new VolunteerApplication)->forceFill(['volunteer_number' => 12345])->volunteer_code);
        $this->actingAs($again->user)->get(route('dashboard'))->assertSeeInOrder(['data-membership-card="member"', 'Ben Cruz', 'RV-0002'], false);
    }

    public function test_approving_records_who_decided_and_emails(): void
    {
        $this->actingAs($this->admin)->post($this->url('approve'))->assertRedirect($this->url())->assertSessionHas('success');

        $application = $this->application->fresh();
        $this->assertSame(Status::Approved, $application->status);
        $this->assertTrue($application->reviewer->is($this->admin));
        $this->assertNotNull($application->reviewed_at);
        $this->assertNotNull($application->decision_emailed_at);
        Mail::assertSent(VolunteerApplicationApproved::class, fn ($mail) => $mail->hasTo($application->email));

        $mail = new VolunteerApplicationApproved($application);
        $mail->assertSeeInHtml('when we need volunteers for a race');
        $mail->assertSeeInText(route('dashboard'));

        $this->get($this->url())->assertSee('Race Director')->assertDontSee('Approve and Send Email');
    }

    public function test_an_approved_volunteer_does_not_apply_twice(): void
    {
        $this->actingAs($this->admin)->post($this->url('approve'));

        $this->actingAs($this->application->user)->get('/dashboard')
            ->assertSee('data-membership-card="member"', false)->assertSee('Volunteer for a race')->assertDontSee('Apply again');
        $this->get('/volunteer/apply')->assertSee('already a RiCON volunteer')->assertDontSee('id="volForm"', false);
    }

    public function test_declining_previews_then_sends_the_note(): void
    {
        $this->actingAs($this->admin)->get($this->url('decline'))->assertOk()->assertSee('Decline and Send Email');
        $this->post($this->url('decline/preview'), ['decision_note' => 'Try <b>us</b> again'])
            ->assertOk()->assertSee('Try &lt;b&gt;us&lt;/b&gt; again', false);
        $this->assertNull($this->application->fresh()->decision_note);
        $this->assertSame(Status::Received, $this->application->fresh()->status);
        Mail::assertNothingSent();

        $this->post($this->url('decline'), ['decision_note' => 'Please try again after your first aid course.'])->assertSessionHas('success');

        $application = $this->application->fresh();
        $this->assertSame(Status::Declined, $application->status);
        Mail::assertSent(VolunteerApplicationDeclined::class, fn ($mail) => $mail->hasTo($application->email));
        (new VolunteerApplicationDeclined($application))->assertSeeInHtml('Please try again after your first aid course.');

        // They can apply again now.
        $this->actingAs($application->user)->get('/dashboard')->assertSee('Apply again');
        $this->get('/volunteer/apply')->assertSee('id="volForm"', false);
    }

    public function test_a_decided_application_cannot_be_decided_again(): void
    {
        $this->actingAs($this->admin)->post($this->url('approve'));

        $this->post($this->url('approve'))->assertSessionHas('error');
        $this->post($this->url('decline'))->assertSessionHas('error');
        $this->get($this->url('decline'))->assertRedirect($this->url());

        $this->assertSame(Status::Approved, $this->application->fresh()->status);
        Mail::assertSentCount(1);
    }

    public function test_a_mail_outage_keeps_the_decision_and_can_be_sent_again(): void
    {
        $this->actingAs($this->admin)->post($this->url('resend-email'))->assertNotFound();

        $fake = Mail::getFacadeRoot();
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('Mail is down'));
        $this->post($this->url('approve'))->assertSessionHas('error');
        $this->assertSame(Status::Approved, $this->application->fresh()->status);
        $this->assertNull($this->application->fresh()->decision_emailed_at);

        Mail::swap($fake);
        $this->get($this->url())->assertSee('The email has not been sent.');
        $this->post($this->url('resend-email'))->assertSessionHas('success');
        Mail::assertSent(VolunteerApplicationApproved::class);
        $this->assertNotNull($this->application->fresh()->decision_emailed_at);
    }

    public function test_a_decision_can_be_reopened_and_made_again(): void
    {
        $this->actingAs($this->admin)->post($this->url('reopen'))->assertSessionHas('error');
        $this->post($this->url('decline'), ['decision_note' => 'Wrong person.']);
        $this->post($this->url('reopen'))->assertRedirect($this->url())->assertSessionHas('success');

        $application = $this->application->fresh();
        $this->assertSame(Status::Received, $application->status);
        $this->assertNull($application->reviewed_by);
        $this->assertNull($application->decision_note);
        $this->assertNull($application->decision_emailed_at);
        Mail::assertSentCount(1);

        $this->post($this->url('approve'))->assertSessionHas('success');
        $this->assertSame(Status::Approved, $this->application->fresh()->status);
    }

    public function test_an_old_application_stays_closed_once_they_applied_again(): void
    {
        $this->actingAs($this->admin)->post($this->url('decline'));
        $newer = $this->application->fresh()->replicate(['reviewed_by', 'reviewed_at', 'decision_emailed_at']);
        $newer->status = Status::Received;
        $newer->save();

        $this->post($this->url('reopen'))->assertSessionHas('error');
        $this->assertSame(Status::Declined, $this->application->fresh()->status);
    }

    public function test_the_list_and_export_hide_approved_people_unless_asked(): void
    {
        $this->makeApplication('Marco Santos');
        $this->actingAs($this->admin)->post($this->url('approve'));
        $this->get($this->url()); // uses up the "is now a volunteer" message

        $this->get('/admin/volunteer-applications')->assertSee('Marco Santos')->assertDontSee('Joanna Reyes')->assertSee('1 result');
        $this->get('/admin/volunteer-applications?approved=1')->assertSee('Marco Santos')->assertSee('Joanna Reyes')->assertSee('2 results');
        $this->get('/admin/volunteer-applications?search=joanna')->assertDontSee('joanna@', false)->assertSee('0 results');
        $this->get('/admin/volunteer-applications?status=declined&approved=1')->assertSee('Joanna Reyes')->assertDontSee('Marco Santos');
        $this->get('/admin/volunteer-applications?status=received')->assertSee('Marco Santos')->assertDontSee('Joanna Reyes');
        $this->get('/admin/volunteer-applications?status=nonsense')->assertSee('Marco Santos')->assertDontSee('Joanna Reyes');

        $this->assertStringNotContainsString('Race Director', $this->get('/admin/volunteer-applications/export')->streamedContent());
        $csv = $this->get('/admin/volunteer-applications/export?status=declined&approved=1')->streamedContent();
        $this->assertStringContainsString('Race Director', $csv);
        $this->assertStringNotContainsString('Marco Santos', $csv);
    }

    public function test_volunteers_cannot_review_applications(): void
    {
        $this->actingAs($this->application->user);

        foreach (['approve', 'decline', 'decline/preview', 'resend-email', 'reopen'] as $action) {
            $this->post($this->url($action))->assertForbidden();
        }
        $this->assertSame(Status::Received, $this->application->fresh()->status);
    }
}
