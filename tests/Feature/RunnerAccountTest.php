<?php

namespace Tests\Feature;

use App\Mail\RegistrationApproved;
use App\Mail\RegistrationReceived;
use App\Mail\RunnerAccountInvite;
use App\Models\Race;
use App\Models\RaceCategory;
use App\Models\Registration;
use App\Models\RegistrationGroup;
use App\Models\User;
use App\Services\RunnerAccountLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsRegistrationPayloads;
use Tests\TestCase;

class RunnerAccountTest extends TestCase
{
    use BuildsRegistrationPayloads, RefreshDatabase;

    private const PASSWORD = ['password' => 'new-password', 'password_confirmation' => 'new-password'];

    private Race $race;
    private RaceCategory $category;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('s3');
        Mail::fake();
        $this->travelTo('2027-01-10 04:00:00');
        $this->race     = Race::factory()->create(['name' => 'Pulag Sky Race', 'starts_on' => '2027-05-01']);
        $this->category = RaceCategory::factory()->for($this->race)->create(['name' => 'Pulag 42K', 'bib_start_number' => 42]);
    }

    private function entry(string $email, array $data = []): Registration
    {
        return Registration::factory()->create(['race_category_id' => $this->category->id, 'email' => $email, 'shirt_size' => 'M', ...$data]);
    }

    private function key(string $email): string
    {
        parse_str(parse_url(RunnerAccountLink::url($email), PHP_URL_QUERY), $query);

        return $query['key'];
    }

    private function claim(string $email, ?string $key = null)
    {
        return $this->post(route('runner.account.store'), ['key' => $key ?? $this->key($email), 'first_name' => 'Ana', 'last_name' => 'Reyes', ...self::PASSWORD]);
    }

    // ------------------------------------------------------------ emails

    public function test_a_runner_gets_one_email_with_a_link_to_create_an_account(): void
    {
        $this->post(route('registration.store', $this->race), $this->payload($this->participants($this->category, 1)))->assertSessionHasNoErrors();

        Mail::assertSentCount(1);
        Mail::assertSent(RegistrationReceived::class, function ($mail) {
            $mail->assertHasTo('runner1@example.com');
            $mail->assertSeeInHtml('Create My Account')->assertSeeInHtml('Pulag 42K')->assertSeeInHtml('race@example.com');
            $mail->assertSeeInText('Create My Account')->assertDontSeeInHtml('Group reference');

            return true;
        });
        $this->get(route('registration.success', $this->race))->assertSee('Check your email');

        // Someone with an account is sent to it instead.
        User::factory()->create(['email' => 'runner1@example.com']);
        (new RegistrationReceived($this->race, 'runner1@example.com', Registration::with('raceCategory')->get()))
            ->assertSeeInHtml(route('dashboard'))->assertDontSeeInHtml('Create My Account');
    }

    public function test_a_group_sends_one_email_per_address(): void
    {
        $people = $this->participants($this->category, 5);
        $people[1]['email'] = 'Runner1@Example.com';
        $this->post(route('registration.group.store', $this->race), $this->payload($people))->assertSessionHasNoErrors();

        // Four addresses among five runners, plus the organizer.
        Mail::assertSentCount(5);
        $reference = RegistrationGroup::sole()->reference_code;
        Mail::assertSent(RegistrationReceived::class, function ($mail) use ($reference) {
            if ($mail->hasTo('coach@club.example')) {
                $mail->assertSeeInHtml($reference)->assertSeeInHtml('Coach Reyes');
            } elseif ($mail->hasTo('runner1@example.com')) {
                $mail->assertSeeInHtml('Runner1 and Runner2')->assertDontSeeInHtml($reference);
            }

            return true;
        });
    }

    public function test_an_organizer_who_is_also_running_gets_one_email(): void
    {
        $this->post(route('registration.group.store', $this->race), $this->payload($this->participants($this->category, 5), [
            'organizer' => $this->organizerPayload(['email' => 'runner3@example.com']),
        ]))->assertSessionHasNoErrors();

        Mail::assertSentCount(5);
        Mail::assertSent(RegistrationReceived::class, fn ($mail) => $mail->hasTo('runner3@example.com') && $mail->organized && $mail->entries->count() === 1);
    }

    public function test_a_mail_problem_never_loses_an_entry(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('Mail is down'));

        $this->post(route('registration.store', $this->race), $this->payload($this->participants($this->category, 1)))
            ->assertRedirect(route('registration.success', $this->race));
        $this->assertSame(1, Registration::count());
    }

    public function test_the_approved_and_rejected_emails_have_the_link_too(): void
    {
        $entry = $this->entry('ana@example.com', ['bib_number' => 1]);

        (new RegistrationApproved($entry))->assertSeeInHtml('Create My Account');
        (new \App\Mail\RegistrationRejected($entry))->assertSeeInHtml('Create My Account');
    }

    // ------------------------------------------------------------ the link

    public function test_the_link_creates_a_verified_account_and_shows_their_races(): void
    {
        $this->entry('Ana@Example.com', ['first_name' => 'Ana', 'last_name' => 'Reyes']);

        $this->get(RunnerAccountLink::url('Ana@Example.com'))->assertOk()->assertSee('value="Ana"', false)->assertSee('value="Reyes"', false)->assertSee('ana@example.com');
        $this->claim('Ana@Example.com')->assertRedirect(route('dashboard'));

        $user = User::sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['ana@example.com', 'user', true], [$user->email, $user->role, $user->hasVerifiedEmail()]);
        $this->get(route('dashboard'))->assertOk()->assertSee('Pulag Sky Race')->assertSee('Checking payment');
    }

    public function test_the_link_never_changes_an_account_in_use(): void
    {
        $user  = User::factory()->create(['email' => 'ana@example.com']);
        $admin = User::factory()->unverified()->create(['email' => 'boss@example.com', 'role' => 'admin']);

        foreach ([$user, $admin] as $person) {
            $hash = $person->fresh()->password;
            $this->get(RunnerAccountLink::url($person->email))->assertRedirect(route('login'));
            $this->claim($person->email)->assertRedirect(route('login'));
            $this->assertGuest();
            $this->assertSame($hash, $person->fresh()->password);
        }

        // Logging in then opens their races.
        $this->post('/login', ['email' => 'ana@example.com', 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->get(RunnerAccountLink::url('ana@example.com'))->assertRedirect(route('dashboard'));
        $this->get(RunnerAccountLink::url('other@example.com'))->assertOk()->assertSee('another account');
    }

    public function test_the_link_works_once(): void
    {
        $key = $this->key('ana@example.com');
        $this->claim('ana@example.com', $key);
        $this->post('/logout');

        $this->claim('ana@example.com', $key)->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame(1, User::count());
    }

    public function test_taking_over_an_unverified_account_logs_out_whoever_made_it(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->unverified()->create(['email' => 'ana@example.com', 'role' => 'volunteer']);
        $user->forceFill(['remember_token' => 'theirs'])->save();
        DB::table('sessions')->insert(['id' => 'theirs', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->claim('ana@example.com')->assertRedirect(route('dashboard'));

        $user->refresh();
        $this->assertDatabaseMissing('sessions', ['id' => 'theirs']);
        $this->assertNotSame('theirs', $user->remember_token);
        $this->assertTrue(password_verify('new-password', $user->password));
        $this->assertSame(['volunteer', true], [$user->role, $user->hasVerifiedEmail()]);
    }

    public function test_resetting_a_password_logs_out_other_sessions(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'theirs', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->post('/reset-password', ['token' => Password::createToken($user), 'email' => $user->email, ...self::PASSWORD])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('sessions', ['id' => 'theirs']);
    }

    public function test_expired_and_made_up_links_are_refused(): void
    {
        $key = $this->key('ana@example.com');
        $this->travel(RunnerAccountLink::DAYS)->days();
        $this->travel(1)->minutes();

        $page = route('runner.account.create', ['key' => $key]);
        $this->get($page)->assertOk()->assertSee('expired')->assertDontSee('ana@example.com');
        $this->claim('ana@example.com', $key)->assertRedirect($page);
        $this->assertSame(0, User::count());

        $this->from($page)->post(route('runner.account.resend'), ['key' => $key])->assertRedirect($page);
        Mail::assertSent(RunnerAccountInvite::class, fn ($mail) => $mail->hasTo('ana@example.com') && $mail->assertSeeInHtml('Create My Account'));

        // Encrypted by us, but for something else.
        foreach (['nope', '', Crypt::encryptString('2027-01-01'), Crypt::encryptString('{"email":"ana@example.com","until":9999999999}')] as $fake) {
            $this->get(route('runner.account.create', ['key' => $fake]))->assertNotFound();
            $this->claim('ana@example.com', $fake);
            $this->post(route('runner.account.resend'), ['key' => $fake]);
            $this->travel(2)->minutes();
        }
        $this->assertSame(0, User::count());
        Mail::assertSentCount(1);
    }

    // ------------------------------------------------------------ my races

    public function test_people_only_see_and_edit_their_own_entries(): void
    {
        $ana  = User::factory()->create(['email' => 'ana@example.com']);
        $mine = $this->entry('ANA@example.com', ['first_name' => 'Ana', 'status' => 'approved', 'bib_number' => 7, 'admin_notes' => 'Private remark']);
        $this->entry('ana@example.com', ['first_name' => 'Junior', 'status' => 'rejected', 'admin_notes' => 'Private remark']);
        $other = $this->entry('ben@example.com', ['first_name' => 'Benjo']);

        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->actingAs($ana)->get(route('dashboard'))->assertOk()
            ->assertSee('Ana')->assertSee('42-007')->assertSee('Junior')->assertSee('Not approved')
            ->assertDontSee('Benjo')->assertDontSee('Private remark');

        $this->get(route('runner.races.edit', $mine))->assertOk();
        $this->get(route('runner.races.edit', $other))->assertNotFound();
        $this->put(route('runner.races.update', $other), [])->assertNotFound();

        $unverified = User::factory()->unverified()->create(['email' => 'ben@example.com']);
        $this->actingAs($unverified)->get(route('dashboard'))->assertRedirect(route('verification.notice'));
        $this->get(route('runner.races.edit', $other))->assertRedirect(route('verification.notice'));
    }

    public function test_organizers_see_names_and_status_only(): void
    {
        $group = RegistrationGroup::factory()->create(['organizer_email' => 'Coach@example.com', 'admin_notes' => 'Private remark']);
        $this->entry('ben@example.com', ['first_name' => 'Benjo', 'registration_group_id' => $group->id, 'status' => 'approved', 'bib_number' => 3,
            'address' => 'Secret Street', 'mobile_number' => '0917 555', 'emergency_contact_name' => 'Secret Contact', 'birthdate' => '1988-08-08']);

        $coach = User::factory()->create(['email' => 'coach@example.com']);
        $this->actingAs($coach)->get(route('dashboard'))->assertOk()
            ->assertSee($group->reference_code)->assertSee('Benjo')->assertSee('42-003')->assertSee('Payment being checked')
            ->assertDontSee('ben@example.com')->assertDontSee('Secret')->assertDontSee('0917 555')->assertDontSee('1988')->assertDontSee('Private remark');
        $this->get(route('runner.races.edit', Registration::sole()))->assertNotFound();
    }

    public function test_runners_edit_a_few_details_until_the_cutoff(): void
    {
        $entry = $this->entry('ana@example.com', ['first_name' => 'Ana', 'admin_notes' => 'Paid in cash']);
        $this->actingAs(User::factory()->create(['email' => 'ana@example.com']));
        $save = fn (array $data = []) => $this->put(route('runner.races.update', $entry), [
            'mobile_number' => '0917 2', 'emergency_contact_name' => $entry->emergency_contact_name,
            'emergency_contact_number' => $entry->emergency_contact_number, ...$data,
        ]);

        $old = $entry->mobile_number;
        $this->get(route('runner.races.edit', $entry))->assertSee('Your shirt size is M.')->assertDontSee('name="shirt_size"', false);
        $save(['mobile_number' => ''])->assertSessionHasErrors('mobile_number');
        // Shirts are ordered early, so a size sent anyway is ignored.
        $save(['shirt_size' => 'L', 'first_name' => 'Hacker', 'status' => 'approved', 'email' => 'x@example.com', 'emergency_contact_name' => "Mom\n\nCategory change · fake"])->assertSessionHas('success');
        $entry->refresh();
        $this->assertSame(['Ana', 'payment_submitted', 'ana@example.com', 'M', '0917 2'], [$entry->first_name, $entry->status, $entry->email, $entry->shirt_size, $entry->mobile_number]);

        // Admins see their own note, then what changed.
        $notes = $entry->adminNoteEntries();
        $this->assertSame(['text', 'change'], array_column($notes, 'type'));
        $this->assertSame(['Runner update', "{$old} → 0917 2"], [$notes[1]['title'], $notes[1]['rows']['Mobile']]);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.registrations.show', $entry))->assertSee('Runner update');

        // Two weeks before May 1, to the end of the day in Manila.
        $this->actingAs(User::firstWhere('email', 'ana@example.com'));
        $this->travelTo('2027-04-17 15:59:00');
        $save(['mobile_number' => '0917 3'])->assertSessionHas('success');
        $this->travelTo('2027-04-17 16:00:00');
        $save(['mobile_number' => '0917 4'])->assertSessionHas('error');
        $this->get(route('runner.races.edit', $entry))->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertDontSee('Edit Details');

        $this->race->update(['runner_edits_until' => '2027-04-20']);
        $save(['mobile_number' => '0917 4'])->assertSessionHas('success');
        $entry->update(['status' => 'rejected']);
        $save(['mobile_number' => '0917 5'])->assertSessionHas('error');
        $this->assertSame('0917 4', $entry->fresh()->mobile_number);
    }

    public function test_an_admin_sets_the_cutoff(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $data = $this->race->only('name', 'contact_email', 'payment_bank', 'payment_account_name', 'payment_account_number', 'waiver', 'rules');

        $this->get(route('admin.races.edit', $this->race))->assertOk()->assertSee('Runners can edit details until');
        $this->put(route('admin.races.update', $this->race), [...$data, 'starts_on' => '2027-05-01', 'runner_edits_until' => '2027-03-01'])->assertSessionHasNoErrors();
        $this->assertSame('2027-03-01', $this->race->fresh()->runnerEditsUntil()->toDateString());
    }

    // ------------------------------------------------------------ registering again

    public function test_the_form_fills_in_people_registered_before(): void
    {
        $this->entry('ana@example.com', ['first_name' => 'Ana', 'last_name' => 'Reyes', 'shirt_size' => 'S']);
        $this->travel(1)->minutes();
        $this->entry('ana@example.com', ['first_name' => 'Junior', 'last_name' => 'Reyes']);
        $this->travel(1)->minutes();
        $this->entry('ana@example.com', ['first_name' => 'ana', 'last_name' => 'reyes', 'shirt_size' => 'L']);
        $form = route('registration.create', $this->race);

        $this->get($form)->assertOk()->assertDontSee('Who are you registering?')->assertViewHas('runners', fn ($runners) => $runners->isEmpty());
        $this->actingAs(User::factory()->unverified()->create(['email' => 'ANA@example.com']))->get($form)->assertViewHas('runners', fn ($runners) => $runners->isEmpty());
        User::query()->update(['email' => 'ana@example.com', 'email_verified_at' => now()]);

        $this->actingAs(User::sole())->get($form)->assertOk()->assertSee('Who are you registering?')->assertSee('Someone else')
            ->assertViewHas('runners', fn ($runners) => $runners->pluck('first_name')->all() === ['ana', 'Junior']
                && $runners[0]['shirt_size'] === 'L' && ! array_key_exists('race_category_id', $runners[0]));

        User::query()->update(['role' => 'admin']);
        $this->actingAs(User::sole())->get($form)->assertDontSee('Who are you registering?');
    }

    public function test_a_new_account_starts_the_form_with_its_own_name(): void
    {
        $user = User::factory()->create(['first_name' => 'Maria Alessandra', 'last_name' => 'Dela Cruz', 'email' => 'maria@example.com', 'role' => 'volunteer']);
        $this->assertSame('Maria Alessandra Dela Cruz', $user->name);
        $form = route('registration.create', $this->race);
        $own  = ['first_name' => 'Maria Alessandra', 'last_name' => 'Dela Cruz', 'email' => 'maria@example.com'];
        $this->actingAs($user)->get($form)->assertOk()->assertViewHas('runners', fn ($runners) => $runners->all() === [$own]);

        // Volunteers already told us more.
        $application = new \App\Models\VolunteerApplication(['full_name' => $user->name, 'email' => $user->email, 'mobile_number' => '0917 1', 'city_province' => 'Baguio', 'shirt_size' => 'XXL', 'running_experience' => ['Trail Runner'], 'years_running' => '3–5 years', 'motivation' => 'x']);
        $application->user()->associate($user)->save();
        $this->get($form)->assertViewHas('runners', fn ($runners) => $runners->all() === [[...$own, 'mobile_number' => '0917 1', 'shirt_size' => '2XL']]);

        // Entries come first, and nobody is listed twice.
        $this->entry('maria@example.com', ['first_name' => 'Junior', 'last_name' => 'Dela Cruz']);
        $this->get($form)->assertViewHas('runners', fn ($runners) => $runners->pluck('first_name')->all() === ['Junior', 'Maria Alessandra']);
        $this->entry('maria@example.com', ['first_name' => 'maria alessandra', 'last_name' => 'dela cruz', 'shirt_size' => 'S']);
        $this->get($form)->assertViewHas('runners', fn ($runners) => $runners->count() === 2 && $runners->contains('shirt_size', 'S'));
    }

    public function test_the_group_form_fills_in_the_organizer_only(): void
    {
        $this->entry('coach@example.com', ['first_name' => 'Unmistakable', 'mobile_number' => '0917 777']);
        $this->actingAs(User::factory()->create(['email' => 'coach@example.com', 'name' => 'Coach Reyes']));

        $this->get(route('registration.group.create', $this->race))->assertOk()->assertDontSee('Unmistakable')
            ->assertViewHas('organizer', ['name' => 'Coach Reyes', 'email' => 'coach@example.com', 'mobile' => '0917 777', 'team' => null]);
    }

    public function test_the_menu_leads_to_the_right_page(): void
    {
        $this->get('/about')->assertSee('Log In');
        foreach (['user' => 'dashboard', 'volunteer' => 'dashboard', 'admin' => 'admin.dashboard'] as $role => $page) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get('/about')->assertSee(route($page))->assertDontSee('Log In');
        }
    }
}
