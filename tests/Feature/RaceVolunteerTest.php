<?php

namespace Tests\Feature;

use App\Enums\RaceVolunteerStatus as Status;
use App\Mail\RaceVolunteerPlaced;
use App\Mail\RaceVolunteersNeeded;
use App\Models\Race;
use App\Models\RaceCategory;
use App\Models\RaceVolunteer;
use App\Models\Registration;
use App\Models\User;
use App\Models\VolunteerApplication;
use App\Models\VolunteerRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RaceVolunteerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Race $race;
    private VolunteerRole $sweepers;
    private VolunteerRole $marshals;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo('2027-03-01 04:00:00');
        $this->admin    = User::factory()->create(['role' => 'admin']);
        $this->sweepers = VolunteerRole::where('name', 'Sweepers')->sole();
        $this->marshals = VolunteerRole::where('name', 'Course Marshal')->sole();
        $this->race     = $this->raceNeedingHelp('Pulag Sky Race');
    }

    private function raceNeedingHelp(string $name, bool $open = true): Race
    {
        $race = Race::factory()->closed()->create(['name' => $name, 'starts_on' => '2027-05-01', 'volunteers_open' => $open, 'volunteers_from' => '2027-04-30', 'volunteers_until' => '2027-05-01']);
        $race->volunteerRoles()->sync([$this->sweepers->id => ['needed' => 1], $this->marshals->id => ['needed' => 5]]);

        return $race;
    }

    private function person(string $name, string $status = 'approved', bool $account = true): VolunteerApplication
    {
        $email  = str($name)->slug() . '@example.com';
        $person = new VolunteerApplication([
            'full_name' => $name, 'email' => $email, 'mobile_number' => '09171234567', 'city_province' => 'Baguio City',
            'shirt_size' => 'M', 'running_experience' => ['Trail Runner'], 'years_running' => '3–5 years', 'motivation' => 'Soup.',
        ]);
        if ($account) {
            $person->user()->associate(User::factory()->create(['role' => 'volunteer', 'name' => $name, 'email' => $email]));
        }
        $person->forceFill(['status' => $status])->save();

        return $person;
    }

    private function offer(VolunteerApplication $person, array $changes = [], ?Race $race = null)
    {
        return $this->actingAs($person->user)->put(route('volunteer.offer.update', $race ?? $this->race), [
            'roles' => [$this->sweepers->id], 'availability' => ['2027-04-30' => ['morning'], '2027-05-01' => ['morning', 'evening']], ...$changes,
        ]);
    }

    private function assign(RaceVolunteer $volunteer, ?string $role)
    {
        return $this->actingAs($this->admin)->patch(route('admin.races.volunteers.update', [$volunteer->race_id, $volunteer]), ['role' => $role]);
    }

    private function send()
    {
        return $this->actingAs($this->admin)->post(route('admin.races.volunteers.assignments.send', $this->race));
    }

    // ------------------------------------------------------------ setting up

    public function test_an_admin_chooses_roles_and_days_then_opens_volunteering(): void
    {
        $race = Race::factory()->create(['starts_on' => '2027-05-01', 'ends_on' => '2027-05-02']);
        $url  = fn (string $name) => route("admin.races.volunteers.{$name}", $race);
        $this->actingAs($this->admin);

        $this->get($url('index'))->assertOk()->assertSee('Choose Roles and Days');
        $this->patch($url('toggle'), ['open' => 1])->assertSessionHas('error');
        $this->get($url('setup'))->assertOk()->assertSee('2027-04-30')->assertSee('2027-05-02');

        $save = fn (array $changes) => $this->put($url('setup.update'), ['volunteers_from' => '2027-04-30', 'volunteers_until' => '2027-05-02', 'needed' => [$this->sweepers->id => 3, $this->marshals->id => ''], ...$changes]);
        $save(['needed' => [$this->sweepers->id => '']])->assertSessionHasErrors('needed');
        $save(['volunteers_until' => '2027-04-01'])->assertSessionHasErrors('volunteers_until');
        $save(['volunteers_until' => '2027-08-01'])->assertSessionHasErrors('volunteers_until');
        $save([])->assertSessionHasNoErrors();

        $this->assertSame([$this->sweepers->id => 3], $race->volunteerRoles()->pluck('needed', 'volunteer_roles.id')->all());
        $this->assertFalse($race->fresh()->isVolunteeringOpen());
        $this->patch($url('toggle'), ['open' => 1])->assertSessionHas('success');
        $this->assertTrue($race->fresh()->isVolunteeringOpen());
        Mail::assertNothingSent();
    }

    public function test_volunteering_is_separate_from_registration_and_ends_after_the_last_day(): void
    {
        $this->assertTrue($this->race->isVolunteeringOpen()); // registration is closed
        $this->travelTo('2027-05-01 15:59:00'); // 11:59 PM in Manila
        $this->assertTrue($this->race->isVolunteeringOpen());
        $this->assertSame(1, Race::volunteeringOpen()->count());
        $this->travelTo('2027-05-01 16:00:00');
        $this->assertFalse($this->race->isVolunteeringOpen());
        $this->assertSame(0, Race::volunteeringOpen()->count());
    }

    public function test_a_role_with_people_in_it_cannot_be_removed(): void
    {
        $volunteer = $this->race->raceVolunteers()->create(['volunteer_application_id' => $this->person('Ana')->id, 'status' => Status::Assigned, 'volunteer_role_id' => $this->sweepers->id]);

        $this->actingAs($this->admin)->put(route('admin.races.volunteers.setup.update', $this->race), [
            'volunteers_from' => '2027-04-30', 'volunteers_until' => '2027-05-01', 'needed' => [$this->marshals->id => 2],
        ])->assertSessionHasErrors('needed');
        $this->assertSame(2, $this->race->volunteerRoles()->count());
        $this->assertSame($this->sweepers->id, $volunteer->fresh()->volunteer_role_id);
    }

    public function test_an_admin_adds_and_edits_roles(): void
    {
        $setup = route('admin.races.volunteers.setup', $this->race);
        $data  = ['name' => 'Water Carrier', 'category' => 'others', 'description' => 'Carry water.'];
        $this->actingAs($this->admin)->from($setup);

        $this->post(route('admin.volunteer-roles.store'), $data)->assertRedirect($setup)->assertSessionHas('success');
        $role = VolunteerRole::where('name', 'Water Carrier')->sole();
        $this->get($setup)->assertSee('Water Carrier');
        $this->get(route('volunteer.index'))->assertSee('Carry water.')->assertSee('Others');

        $this->post(route('admin.volunteer-roles.store'), [...$data, 'name' => 'water carrier'])->assertSessionHasErrors('name', null, 'role');
        $this->post(route('admin.volunteer-roles.store'), ['name' => 'X', 'category' => 'nope'])->assertSessionHasErrors(['category', 'description'], null, 'role');
        $this->put(route('admin.volunteer-roles.update', $role), [...$data, 'name' => 'sweepers'])->assertSessionHasErrors('name', null, 'role');
        $this->put(route('admin.volunteer-roles.update', $role), [...$data, 'name' => 'Water Crew'])->assertSessionHasNoErrors();
        $this->assertSame('Water Crew', $role->fresh()->name);
    }

    public function test_removing_a_role_keeps_it_only_where_it_was_used(): void
    {
        $this->actingAs($this->admin);
        $remove = fn (VolunteerRole $role) => $this->delete(route('admin.volunteer-roles.destroy', $role));
        $past   = $this->raceNeedingHelp('Past Race');
        $past->update(['volunteers_from' => '2027-01-01', 'volunteers_until' => '2027-01-02']);

        $unused = VolunteerRole::where('name', 'Driver')->sole();
        $remove($unused)->assertSessionHas('success');
        $this->assertModelMissing($unused);

        $volunteer = $this->race->raceVolunteers()->create(['volunteer_application_id' => $this->person('Ana')->id, 'status' => Status::Assigned, 'volunteer_role_id' => $this->sweepers->id]);
        $remove($this->sweepers)->assertSessionHas('error');
        $this->assertTrue($this->sweepers->fresh()->is_active);

        $volunteer->update(['status' => Status::Waitlisted, 'volunteer_role_id' => null]);
        $remove($this->sweepers)->assertSessionHas('success');
        $this->assertFalse($this->sweepers->fresh()->is_active);
        $this->assertSame(['Course Marshal'], $this->race->volunteerRoles()->pluck('name')->all());
        $this->assertSame(2, $past->volunteerRoles()->count());

        // The race would be left with nothing to offer.
        $remove($this->marshals)->assertSessionHas('error');

        // Adding the same name again brings the old role back.
        $this->post(route('admin.volunteer-roles.store'), ['name' => 'Sweepers', 'category' => 'course', 'description' => 'New words.'])->assertSessionHasNoErrors();
        $this->assertTrue($this->sweepers->fresh()->is_active);
        $this->assertSame('New words.', $this->sweepers->fresh()->description);
    }

    // ------------------------------------------------------------ offering

    public function test_an_approved_volunteer_offers_changes_and_withdraws(): void
    {
        $ana = $this->person('Ana');
        $this->actingAs($ana->user)->get(route('volunteer.dashboard'))->assertSee('Pulag Sky Race')->assertSee('Offer to Help');
        $this->get(route('volunteer.offer.edit', $this->race))->assertOk()->assertSee('Sweepers')->assertSee('Friday, April 30')->assertDontSee('Forerunner');

        $this->offer($ana, ['note' => 'I have a car'])->assertRedirect(route('volunteer.dashboard'))->assertSessionHas('success');
        $this->offer($ana, ['roles' => [$this->marshals->id]])->assertSessionHas('success');

        $offer = RaceVolunteer::sole();
        $this->assertSame(['Course Marshal'], $offer->preferredRoles->pluck('name')->all());
        $this->assertSame(['Apr 30: Morning', 'May 1: Morning, Evening'], $offer->availabilityLines());
        $this->get(route('volunteer.dashboard'))->assertSee('Offer sent')->assertSee('Change my offer');

        $this->delete(route('volunteer.offer.withdraw', $this->race))->assertSessionHas('success');
        $this->assertSame(Status::Withdrawn, $offer->fresh()->status);
        $this->offer($ana)->assertSessionHas('success');
        $this->assertSame(Status::Offered, RaceVolunteer::sole()->status);
    }

    public function test_only_approved_volunteers_can_offer_and_only_while_open(): void
    {
        $this->offer($this->person('Waiting', 'received'))->assertForbidden();
        $this->offer($this->person('Declined', 'declined'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('volunteer.offer.edit', $this->race))->assertForbidden();
        auth()->logout();
        $this->get(route('volunteer.offer.edit', $this->race))->assertRedirect(route('login'));

        $ana = $this->person('Ana');
        $closed = $this->raceNeedingHelp('Closed One', false);
        $this->offer($ana, race: $closed)->assertSessionHasErrors('roles');
        $this->get(route('volunteer.offer.edit', $closed))->assertRedirect(route('volunteer.dashboard'));
        $this->get(route('volunteer.dashboard'))->assertSee('not looking for volunteers for Closed One');
        $this->get(route('volunteer.dashboard'))->assertDontSee('Closed One');
        $this->assertSame(0, RaceVolunteer::count());
    }

    public function test_an_offer_needs_real_roles_days_and_times(): void
    {
        $ana   = $this->person('Ana');
        $other = VolunteerRole::where('name', 'Forerunner')->sole();

        $this->offer($ana, ['roles' => []])->assertSessionHasErrors('roles');
        $this->offer($ana, ['roles' => [$other->id]])->assertSessionHasErrors('roles.0');
        $this->offer($ana, ['availability' => []])->assertSessionHasErrors('availability');
        $this->offer($ana, ['availability' => ['2027-06-01' => ['morning']]])->assertSessionHasErrors('availability');
        $this->offer($ana, ['availability' => ['2027-05-01' => ['noon']]])->assertSessionHasErrors('availability.2027-05-01.0');
        $this->assertSame(0, RaceVolunteer::count());
    }

    // ------------------------------------------------------------ assigning

    public function test_volunteers_only_see_their_role_once_it_is_sent(): void
    {
        $ana = $this->person('Ana');
        $this->offer($ana);
        $volunteer = RaceVolunteer::sole();

        $this->assign($volunteer, $this->marshals->id)->assertSessionHas('success');
        Mail::assertNothingSent();
        session()->forget('success'); // the admin's own message, from the session these tests share
        $this->actingAs($ana->user)->get(route('volunteer.dashboard'))->assertSee('Offer sent')->assertDontSee('Course Marshal')->assertDontSee('Change my offer');
        $this->offer($ana)->assertSessionHasErrors('roles');

        $this->actingAs($this->admin)->get(route('admin.races.volunteers.assignments', $this->race))->assertOk()->assertSeeInOrder(['1 person will get this', 'Ana', 'Course Marshal']);
        $this->send()->assertSessionHas('success', 'Sent 1 email.');
        Mail::assertSent(RaceVolunteerPlaced::class, fn ($mail) => $mail->hasTo('ana@example.com') && $mail->envelope()->subject === 'Your volunteer role for Pulag Sky Race');
        $this->actingAs($ana->user)->get(route('volunteer.dashboard'))->assertSee('Assigned')->assertSee('Course Marshal');
    }

    public function test_assignments_go_only_to_people_with_news(): void
    {
        foreach (['Ana', 'Ben', 'Cara'] as $name) {
            $this->offer($this->person($name));
        }
        [$ana, $ben] = RaceVolunteer::orderBy('created_at')->orderBy('id')->get()->all();
        $this->assign($ana, $this->sweepers->id);
        $this->assign($ben, 'waitlist');

        $this->send();
        $this->send();
        Mail::assertSentCount(2);

        // Once told something, they can't silently go back to having no role.
        $this->assign($ana, null)->assertSessionHas('error');
        $this->assign($ana, $this->marshals->id);
        $this->send();
        Mail::assertSentCount(3);
        Mail::assertSent(RaceVolunteerPlaced::class, fn ($mail) => $mail->envelope()->subject === 'Your volunteer role for Pulag Sky Race changed');
    }

    public function test_a_failed_email_can_be_sent_again(): void
    {
        $this->offer($this->person('Ana'));
        $this->assign(RaceVolunteer::sole(), $this->sweepers->id);

        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('Mail is down'));
        $this->send()->assertSessionHas('error', 'Sent 0 emails. 1 could not be sent. 1 still to send. Open this page again to send more.');
        $this->assertNull(RaceVolunteer::sole()->emailed_at);
    }

    public function test_going_over_the_number_needed_warns_but_saves(): void
    {
        foreach (['Ana', 'Ben'] as $name) {
            $this->offer($this->person($name));
        }
        RaceVolunteer::all()->each(fn ($volunteer) => $this->assign($volunteer, $this->sweepers->id));

        $this->assertStringContainsString('That role now has 2 people, but needs only 1.', session('success'));
        $this->assertSame(2, RaceVolunteer::where('status', 'assigned')->count());
    }

    public function test_withdrawing_frees_the_spot_and_they_cannot_be_assigned(): void
    {
        $ana = $this->person('Ana');
        $this->offer($ana);
        $volunteer = RaceVolunteer::sole();
        $this->assign($volunteer, $this->sweepers->id);
        $this->actingAs($ana->user)->delete(route('volunteer.offer.withdraw', $this->race));

        $this->actingAs($this->admin)->get(route('admin.races.volunteers.index', $this->race))->assertSee('0 of 1')->assertSee('Was Sweepers');
        $this->assign($volunteer, $this->marshals->id)->assertSessionHas('error');
        $this->send();
        Mail::assertNothingSent();
    }

    public function test_a_volunteer_belongs_to_one_race_only(): void
    {
        $this->offer($this->person('Ana'));
        $other = $this->raceNeedingHelp('Other');

        $this->actingAs($this->admin)->patch(route('admin.races.volunteers.update', [$other, RaceVolunteer::sole()]), ['role' => $this->sweepers->id])->assertNotFound();
        $this->assign(RaceVolunteer::sole(), VolunteerRole::where('name', 'Forerunner')->value('id'))->assertSessionHasErrors('role');
    }

    public function test_an_admin_can_add_someone_without_an_account(): void
    {
        $old = $this->person('Old Form', account: false);
        $add = fn (string $id) => $this->actingAs($this->admin)->post(route('admin.races.volunteers.store', $this->race), ['volunteer' => $id, 'role' => $this->sweepers->id]);

        $add($old->id)->assertSessionHas('success');
        $add($old->id)->assertSessionHasErrors('volunteer');
        $add($this->person('Waiting', 'received')->id)->assertSessionHasErrors('volunteer');
        $this->assertSame(Status::Assigned, RaceVolunteer::sole()->status);

        $body = (new RaceVolunteerPlaced(RaceVolunteer::sole()))->render();
        $this->assertStringContainsString('email us so we can', $body);
        $this->assertStringNotContainsString('volunteer page', $body);
    }

    public function test_the_list_warns_about_runners_filters_and_exports(): void
    {
        $category = RaceCategory::factory()->for($this->race)->create(['name' => '21K']);
        Registration::factory()->for($category)->create(['email' => 'ANA@example.com', 'status' => 'approved']);
        Registration::factory()->for($category)->create(['email' => 'ben@example.com', 'status' => 'rejected']);
        $this->offer($this->person('Ana'));
        $this->offer($this->person('Ben'), ['roles' => [$this->marshals->id], 'availability' => ['2027-05-01' => ['evening']]]);
        $this->actingAs($this->admin);

        $names = fn (array $query) => $this->get(route('admin.races.volunteers.index', [$this->race, ...$query]))->assertOk()->viewData('volunteers')->pluck('application.full_name')->all();
        $this->assertSame(['Ana', 'Ben'], $names([]));
        $this->assertSame(['Ana'], $names(['day' => '2027-04-30']));
        $this->assertSame(['Ben'], $names(['role' => $this->marshals->id]));
        $this->assertSame([], $names(['status' => 'assigned']));
        $this->assertSame(1, substr_count($this->get(route('admin.races.volunteers.index', $this->race))->getContent(), 'Also running 21K'));

        $csv = $this->get(route('admin.races.volunteers.export', [$this->race, 'day' => '2027-04-30']))->streamedContent();
        $this->assertStringContainsString('ana@example.com', $csv);
        $this->assertStringNotContainsString('ben@example.com', $csv);
    }

    // ------------------------------------------------------------ inviting

    public function test_invites_go_once_to_approved_people_who_have_not_offered(): void
    {
        $this->offer($this->person('Already Offered'));
        $this->person('Ana');
        $this->person('Waiting', 'received');
        $this->person('No Account', account: false);
        $url = route('admin.races.volunteers.invite', $this->race);

        $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('1 person will get this')->assertSee('1 approved volunteer has no account');
        $this->post($url)->assertSessionHas('success', 'Sent 1 email.');
        $this->post($url);
        Mail::assertSentCount(1);
        Mail::assertSent(RaceVolunteersNeeded::class, fn ($mail) => $mail->hasTo('ana@example.com'));

        $this->person('New Later');
        $this->post($url);
        Mail::assertSentCount(2);

        $this->race->update(['volunteers_open' => false]);
        $this->person('Too Late');
        $this->post($url)->assertSessionHas('error');
        Mail::assertSentCount(2);
    }

    public function test_the_emails_say_the_right_thing(): void
    {
        $ana = $this->person('Ana');
        $volunteer = $this->race->raceVolunteers()->create(['volunteer_application_id' => $ana->id, 'status' => Status::Waitlisted]);

        (new RaceVolunteersNeeded($this->race, $ana))->assertSeeInHtml('We need volunteers for Pulag Sky Race')->assertSeeInText(route('volunteer.offer.edit', $this->race));
        (new RaceVolunteerPlaced($volunteer))->assertSeeInHtml('All roles are filled for now')->assertSeeInText('on the waitlist');
        $volunteer->update(['status' => Status::Assigned, 'volunteer_role_id' => $this->sweepers->id]);
        (new RaceVolunteerPlaced($volunteer->fresh(), true))->assertSeeInHtml('Your role: Sweepers')->assertSeeInText('changed. This is your new one.');
    }

    // ------------------------------------------------------------ everything around it

    public function test_an_application_cannot_be_reopened_while_they_have_a_role(): void
    {
        $ana = $this->person('Ana');
        $this->offer($ana);
        $this->assign(RaceVolunteer::sole(), $this->sweepers->id);

        $this->post(route('admin.volunteer-applications.reopen', $ana))->assertSessionHas('error');
        $this->assign(RaceVolunteer::sole(), 'waitlist');
        $this->post(route('admin.volunteer-applications.reopen', $ana))->assertSessionHas('success');
        $this->send();
        Mail::assertNothingSent();
    }

    public function test_the_dashboard_says_who_still_needs_a_role(): void
    {
        $this->offer($this->person('Ana'));
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertSee('Volunteers to Assign')->assertSee('Pulag Sky Race');
        $this->assign(RaceVolunteer::sole(), $this->sweepers->id);
        $this->get(route('admin.dashboard'))->assertDontSee('Volunteers to Assign');
    }

    public function test_volunteers_cannot_open_the_admin_pages(): void
    {
        $this->actingAs($this->person('Ana')->user);
        $this->delete(route('admin.volunteer-roles.destroy', $this->sweepers))->assertForbidden();
        foreach (['index', 'setup', 'invite', 'assignments', 'export'] as $page) {
            $this->get(route("admin.races.volunteers.{$page}", $this->race))->assertForbidden();
        }
    }
}
