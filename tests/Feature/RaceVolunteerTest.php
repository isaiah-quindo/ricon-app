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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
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

    private function assign(RaceVolunteer $volunteer, ?string $role, array $schedule = ['2027-05-01' => ['morning']])
    {
        return $this->actingAs($this->admin)->patch(route('admin.races.volunteers.update', [$volunteer->race_id, $volunteer]), ['role' => $role, 'schedule' => $schedule]);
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
        $this->actingAs($ana->user)->get(route('dashboard'))->assertSee('Pulag Sky Race')->assertSee(route('volunteer.offer.edit', $this->race));
        $this->get(route('volunteer.offer.edit', $this->race))->assertOk()->assertSee('Sweepers')->assertSee('Friday, April 30')->assertDontSee('Forerunner');

        $this->offer($ana, ['note' => 'I have a car'])->assertRedirect(route('dashboard'))->assertSessionHas('success');
        $this->offer($ana, ['roles' => [$this->marshals->id]])->assertSessionHas('success');

        $offer = RaceVolunteer::sole();
        $this->assertSame(['Course Marshal'], $offer->preferredRoles->pluck('name')->all());
        $this->assertSame(['Apr 30: Morning', 'May 1: Morning, Evening'], $offer->availabilityLines());
        $this->get(route('dashboard'))->assertSee('Applied')->assertSee('Change my application');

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
        $this->get(route('volunteer.offer.edit', $closed))->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertSee('not looking for volunteers for Closed One');
        $this->get(route('dashboard'))->assertDontSee('Closed One');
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

    // ------------------------------------------------------------ their own page

    public function test_their_page_separates_their_races_from_open_ones_and_leaves_out_past_ones(): void
    {
        $ana = $this->person('Ana');
        $this->offer($ana);
        $this->raceNeedingHelp('Needs Help');
        foreach (['Had A Role' => Status::Assigned, 'Never Placed' => Status::Offered] as $name => $status) {
            $past = $this->raceNeedingHelp($name);
            $past->update(['starts_on' => '2027-01-02', 'volunteers_from' => '2027-01-01', 'volunteers_until' => '2027-01-02']);
            $past->raceVolunteers()->make()->forceFill(['volunteer_application_id' => $ana->id, 'status' => $status, 'volunteer_role_id' => $status === Status::Assigned ? $this->sweepers->id : null])->save();
        }

        $this->get(route('dashboard'))->assertOk()->assertDontSee('Never Placed')->assertDontSee('Had A Role')->assertDontSee('Past races')
            ->assertSeeInOrder(['Coming up', 'Applied', 'In 61 days', 'Pulag Sky Race', 'Volunteer for a race', 'Needs Help', 'Apply']);
    }

    public function test_volunteers_and_runners_share_one_dashboard(): void
    {
        $entry = fn (User $user) => \App\Models\Registration::factory()->create([
            'race_category_id' => \App\Models\RaceCategory::factory()->for(\App\Models\Race::factory()->create(['name' => 'Entered Race', 'starts_on' => '2027-06-01'])),
            'email' => $user->email, 'status' => 'pending',
        ]);
        $ana = $this->person('Ana');
        $this->offer($ana);
        $entry($ana->user);
        $this->actingAs($ana->user)->get('/dashboard')->assertOk()->assertDontSee('Become a volunteer')
            // Soonest first, whether they run or volunteer.
            ->assertSeeInOrder(['Coming up', 'Pulag Sky Race', 'Role after planning', 'Entered Race', 'Bib after approval', 'Run a race', 'Entered Race', 'Add a Runner']);

        // Not a volunteer: no card, and nothing about races that need help.
        $runner = User::factory()->create(['role' => 'user']);
        $this->actingAs($runner)->get('/dashboard')->assertOk()->assertSee('Run a race')->assertSee('Become a volunteer')
            ->assertDontSee('Volunteer for a race')->assertDontSee('Pulag Sky Race')->assertDontSee('data-membership-card', false);
        \App\Models\Race::factory()->create(['name' => 'Finished Race', 'starts_on' => '2027-02-01']);
        $entry($runner);
        $this->get('/dashboard')->assertSeeInOrder(['Coming up', 'Entered Race'])->assertDontSee('Finished Race')->assertDontSee('fbq', false);

        // Under review, and already running.
        $ben = $this->person('Ben', 'received');
        $entry($ben->user);
        $this->actingAs($ben->user)->get('/dashboard')->assertSeeInOrder(['Entered Race', 'data-membership-card="pending"', 'What happens next'], false);

        foreach (['/my-races' => '/dashboard', '/volunteer/dashboard' => '/dashboard', '/volunteer/details' => '/account'] as $old => $new) {
            $this->get($old)->assertRedirect($new);
        }
    }

    public function test_approved_volunteers_get_a_membership_card(): void
    {
        foreach (['Carla Dela Cruz' => 'CC', 'ñino' => 'Ñ', '  Ana  Reyes ' => 'AR', '' => ''] as $name => $initials) {
            $this->assertSame($initials, (new User(['name' => $name]))->initials());
        }

        $carla = $this->person('Carla Dela Cruz');
        $carla->forceFill(['volunteer_number' => 7, 'reviewed_at' => '2027-02-28 17:00:00'])->save(); // March 1 in Manila
        $this->actingAs($carla->user)->get(route('dashboard'))->assertOk()
            ->assertSeeInOrder(['data-membership-card="member"', '>CC<', 'Carla Dela Cruz', 'RV-0007', 'Volunteer since', 'Mar 1, 2027', 'Edit My Details'], false);

        // Reopened: they keep their number, but the waiting card never shows it.
        $carla->forceFill(['status' => 'received'])->save();
        $this->get(route('dashboard'))->assertOk()->assertDontSee('RV-0007')->assertDontSee('data-membership-card="member"', false)
            ->assertSeeInOrder(['data-membership-card="pending"', 'Under review', 'Carla Dela Cruz', 'After approval', 'Applied'], false);
        $this->actingAs($this->person('Declined', 'declined')->user)->get(route('dashboard'))->assertOk()->assertDontSee('data-membership-card', false);
    }

    public function test_each_account_keeps_one_of_20_avatar_colors(): void
    {
        $color = fn (int $id) => (new User)->forceFill(['id' => $id])->avatarColor();
        $this->assertCount(20, array_unique(array_map($color, range(1, 20))));
        // Fixed here on purpose: these must never change for people who already have them.
        $this->assertSame(['#c2410c', '#1d4ed8', '#1e3a8a', '#c2410c'], [$color(1), $color(2), $color(20), $color(21)]);

        $ana = $this->person('Ana')->user;
        $before = $ana->avatarColor();
        $ana->update(['name' => 'Someone Else', 'email' => 'new@example.com']);
        $this->assertSame($before, $ana->fresh()->avatarColor());
        $this->actingAs($ana)->get(route('dashboard'))->assertSee("background-color: {$before}", false);
    }

    public function test_volunteers_can_add_change_and_remove_a_photo_only_they_and_admins_see(): void
    {
        $this->assertSame('s3', $name = config('volunteer.photo_disk')); // only local development differs
        $disk = Storage::fake($name);
        $this->admin->forceFill(['email_verified_at' => null])->save();
        $ana  = $this->person('Ana')->user;
        $save = fn ($file) => $this->put(route('volunteer.photo.update'), ['photo' => $file]);
        $this->actingAs($ana);

        $save(UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf'))->assertSessionHasErrors('photo');
        $save(UploadedFile::fake()->createWithContent('page.jpg', '<script>alert(1)</script>'))->assertSessionHasErrors('photo');
        $save(UploadedFile::fake()->image('big.jpg')->size(3000))->assertSessionHasErrors('photo');
        $this->assertNull($ana->fresh()->avatarUrl());

        $save(UploadedFile::fake()->image('me.jpg', 480, 480))->assertSessionHasNoErrors();
        $this->get(route('account.edit'))->assertSee('Your photo is saved.');
        $first = $ana->fresh()->avatar_path;
        $save(UploadedFile::fake()->image('me.png', 480, 480))->assertSessionHasNoErrors();
        $second = $ana->fresh()->avatar_path;
        $disk->assertMissing($first)->assertExists($second);
        $url = $ana->fresh()->avatarUrl();

        $this->actingAs($ana->fresh())->get(route('dashboard'))->assertSee($url, false);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs($this->person('Ben')->user)->get($url)->assertNotFound();
        $this->actingAs($this->admin)->get($url)->assertOk();
        $this->get(route('admin.volunteers.index'))->assertSee($url, false);

        // A photo that can't be stored keeps the old one.
        config(['filesystems.disks.broken' => ['driver' => 'local', 'root' => __FILE__], 'volunteer.photo_disk' => 'broken']);
        $this->actingAs($ana->fresh());
        $save(UploadedFile::fake()->image('new.jpg'))->assertSessionHasErrors('photo');
        $this->assertSame($second, $ana->fresh()->avatar_path);
        config(['volunteer.photo_disk' => $name]);

        $this->delete(route('volunteer.photo.destroy'))->assertSessionHas('success');
        $disk->assertMissing($second);
        $this->assertNull($ana->fresh()->avatar_path);

        $this->actingAs($this->person('Declined', 'declined')->user);
        $save(UploadedFile::fake()->image('me.jpg'))->assertNotFound();
        auth()->logout();
        $this->get($url)->assertRedirect(route('login'));
    }

    public function test_volunteers_keep_their_own_details_up_to_date(): void
    {
        $ana  = $this->person('Ana');
        $ben  = $this->person('Ben');
        $data = ['mobile_number' => '09998887777', 'city_province' => 'Itogon', 'preferred_roles' => [$this->marshals->id]];
        $save = fn (array $changes = []) => $this->put(route('volunteer.details.update'), [...$data, ...$changes]);
        $this->actingAs($ana->user);

        $this->get(route('account.edit'))->assertOk()->assertSee('ana@example.com')->assertSee('09171234567')
            ->assertSee('Your shirt size is M.')->assertDontSee('name="shirt_size"', false)->assertDontSee('maxlength="3"', false);
        $save(['mobile_number' => ''])->assertSessionHasErrors('mobile_number');
        $save(['preferred_roles' => VolunteerRole::limit(4)->pluck('id')->all()])->assertSessionHasErrors('preferred_roles');
        // Shirts are ordered early, so a size sent anyway is ignored.
        $save(['shirt_size' => 'XL', 'full_name' => 'Someone Else', 'status' => 'declined'])->assertRedirect(route('dashboard'))->assertSessionHas('success');

        $ana->refresh();
        $this->assertSame(['Ana', 'Itogon', 'M', 'approved', ['Course Marshal']], [$ana->full_name, $ana->city_province, $ana->shirt_size, $ana->status->value, $ana->roleNames()]);
        $this->assertSame('Baguio City', $ben->fresh()->city_province);

        // Everyone else only gets their password there.
        foreach ([$this->person('Declined', 'declined')->user, $this->admin] as $user) {
            $this->actingAs($user)->get(route('account.edit'))->assertOk()->assertSee('Change password')->assertDontSee('shirt size')->assertDontSee('Your photo');
            $save()->assertNotFound();
        }
    }

    // ------------------------------------------------------------ assigning

    public function test_volunteers_see_their_role_as_soon_as_it_is_saved(): void
    {
        $ana = $this->person('Ana');
        $this->offer($ana);
        $volunteer = RaceVolunteer::sole();

        $this->assign($volunteer, $this->marshals->id)->assertSessionHas('success');
        Mail::assertNothingSent();
        session()->forget('success'); // the admin's own message, from the session these tests share
        $this->actingAs($ana->user)->get(route('dashboard'))->assertSeeInOrder(['Assigned', 'Your role', 'Course Marshal'])->assertDontSee('Change my application');
        $this->offer($ana)->assertSessionHasErrors('roles');

        $this->actingAs($this->admin);
        $this->assign($volunteer, 'waitlist');
        $this->actingAs($ana->user)->get(route('dashboard'))->assertSee('On the waitlist')->assertDontSee('Your role');
        $this->actingAs($this->admin);
        $this->assign($volunteer, $this->marshals->id);
        Mail::assertNothingSent();

        $this->actingAs($this->admin)->get(route('admin.races.volunteers.assignments', $this->race))->assertOk()->assertSeeInOrder(['1 person will get this', 'Ana', 'Course Marshal']);
        $this->send()->assertSessionHas('success', 'Sent 1 email.');
        Mail::assertSent(RaceVolunteerPlaced::class, fn ($mail) => $mail->hasTo('ana@example.com') && $mail->envelope()->subject === 'Your volunteer role for Pulag Sky Race');
        $this->actingAs($ana->user)->get(route('dashboard'))->assertSee('Assigned')->assertSee('Course Marshal');
    }

    public function test_an_admin_confirms_which_times_they_work(): void
    {
        $ana = $this->person('Ana');
        $this->offer($ana);
        $this->offer($this->person('Ben'));
        [$first, $second] = RaceVolunteer::orderBy('created_at')->orderBy('id')->get()->sortBy('application.full_name')->values()->all();

        $this->assign($first, $this->sweepers->id, [])->assertSessionHasErrors('schedule');
        $this->assign($first, $this->sweepers->id, ['2027-06-01' => ['morning']])->assertSessionHasErrors('schedule');
        $this->assign($first, $this->sweepers->id, ['2027-05-01' => ['noon']])->assertSessionHasErrors('schedule.2027-05-01.0');
        $this->assertSame(Status::Offered, $first->fresh()->status);

        // Any order in, always the same order out.
        $this->assign($first, $this->sweepers->id, ['2027-05-01' => ['evening', 'morning'], '2027-04-30' => ['morning']])->assertSessionHasNoErrors();
        $this->assign($second, $this->sweepers->id, ['2027-05-01' => ['evening']]);
        $this->assertSame(['Apr 30: Morning', 'May 1: Morning, Evening'], $first->fresh()->scheduleLines());

        $index = fn (array $query = []) => $this->get(route('admin.races.volunteers.index', [$this->race, ...$query]))->assertOk();
        $this->assertEquals(['2027-04-30 morning' => 1, '2027-05-01 morning' => 1, '2027-05-01 evening' => 2], $index()->viewData('slotCounts')[$this->sweepers->id]);
        $this->assertSame(['Ana'], $index(['works' => '2027-04-30'])->viewData('volunteers')->pluck('application.full_name')->all());
        $this->assertStringContainsString('"Apr 30: Morning; May 1: Morning, Evening"', $this->get(route('admin.races.volunteers.export', $this->race))->streamedContent());

        // Their page, the email, and a new email only when the times really change.
        $this->send()->assertSessionHas('success', 'Sent 2 emails.');
        $this->assign($first, $this->sweepers->id, ['2027-04-30' => ['morning'], '2027-05-01' => ['morning', 'evening']]);
        $this->assertSame([0, false], [RaceVolunteer::toEmail()->count(), $first->fresh()->needsEmail()]);
        $this->assign($first, $this->sweepers->id, ['2027-05-01' => ['morning']]);
        $this->assertSame([1, true], [RaceVolunteer::toEmail()->count(), $first->fresh()->needsEmail()]);
        (new RaceVolunteerPlaced($first->fresh(), true))->assertSeeInHtml('Saturday, May 1: Morning (6 AM to 12 PM)')->assertSeeInText('Saturday, May 1: Morning (6 AM to 12 PM)')->assertDontSeeInHtml('place and times');
        $this->actingAs($ana->user)->get(route('dashboard'))->assertSee('Saturday, May 1: Morning (6 AM to 12 PM)')->assertDontSee('When you can help');

        // A day people work on can't be taken away, and the waitlist has no times.
        $days = ['volunteers_from' => '2027-04-30', 'volunteers_until' => '2027-04-30', 'needed' => [$this->sweepers->id => 1]];
        $this->actingAs($this->admin)->put(route('admin.races.volunteers.setup.update', $this->race), $days)->assertSessionHasErrors('volunteers_from');
        $this->assign($first, 'waitlist');
        $this->assertNull($first->fresh()->schedule);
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
        Mail::assertSent(RaceVolunteerPlaced::class, fn ($mail) => $mail->envelope()->subject === 'Your volunteer assignment for Pulag Sky Race changed');
    }

    public function test_each_persons_email_can_be_previewed(): void
    {
        foreach (['Ana', 'Ben'] as $name) {
            $this->offer($this->person($name));
        }
        $volunteers = RaceVolunteer::with('application')->get()->keyBy('application.full_name');
        $this->assign($volunteers['Ana'], $this->sweepers->id);
        $this->assign($volunteers['Ben'], 'waitlist');
        $this->person('Cara');
        $dina = $this->person('Dina');

        $placed = route('admin.races.volunteers.assignments', $this->race);
        $this->get("{$placed}?person={$volunteers['Ben']->id}")->assertOk()->assertViewHas('to', 'ben@example.com')->assertSee("You're on the volunteer waitlist for");
        $this->get("{$placed}?person={$volunteers['Ana']->id}")->assertViewHas('to', 'ana@example.com')->assertViewHas('subject', 'Your volunteer role for Pulag Sky Race');
        $this->get("{$placed}?person=nonsense")->assertOk()->assertSee('Your volunteer role for');

        $needed = route('admin.races.volunteers.invite', $this->race);
        $this->get($needed)->assertViewHas('to', 'cara@example.com');
        $response = $this->get("{$needed}?person={$dina->id}")->assertViewHas('to', 'dina@example.com');
        $this->assertStringContainsString('Hi Dina', $response->viewData('preview'));
        Mail::assertNothingSent();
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

        $this->actingAs($this->admin)->patch(route('admin.races.volunteers.update', [$other, RaceVolunteer::sole()]), ['role' => $this->sweepers->id, 'schedule' => ['2027-05-01' => ['morning']]])->assertNotFound();
        $this->assign(RaceVolunteer::sole(), VolunteerRole::where('name', 'Forerunner')->value('id'))->assertSessionHasErrors('role');
    }

    public function test_an_admin_can_add_someone_without_an_account(): void
    {
        $old = $this->person('Old Form', account: false);
        $add = fn (string $id) => $this->actingAs($this->admin)->post(route('admin.races.volunteers.store', $this->race), ['volunteer' => $id]);

        $add($old->id)->assertSessionHas('success')->assertSessionHas('assign');
        $this->assign(RaceVolunteer::sole(), $this->sweepers->id)->assertSessionHas('success');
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
        (new RaceVolunteerPlaced($volunteer->fresh(), true))->assertSeeInHtml('Your role: Sweepers')->assertSeeInText('changed. This is the new one.');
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
