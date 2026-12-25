<?php

namespace Tests\Feature;

use App\Mail\RegistrationReceived;
use App\Mail\VolunteerRewardEarned;
use App\Models\DiscountCode;
use App\Models\PaymentProof;
use App\Models\Race;
use App\Models\RaceCategory;
use App\Models\RaceVolunteer;
use App\Models\Registration;
use App\Models\User;
use App\Models\VolunteerApplication;
use App\Models\VolunteerCreditUse;
use App\Services\VolunteerCredits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsRegistrationPayloads;
use Tests\TestCase;

class VolunteerCreditTest extends TestCase
{
    use BuildsRegistrationPayloads, RefreshDatabase;

    private User $admin;
    private Race $worked;
    private Race $race;
    private RaceCategory $short;
    private RaceCategory $long;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('s3');
        Mail::fake();
        $this->travelTo('2027-01-10 04:00:00');
        $this->admin  = User::factory()->create(['role' => 'admin']);
        $this->worked = $this->pastRace('Cordillera 2026', '2026-11-15');
        $this->race   = Race::factory()->create(['name' => 'Pulag Sky Race', 'starts_on' => '2027-05-01']);
        $this->short  = RaceCategory::factory()->for($this->race)->create(['name' => 'Pulag 10K', 'price' => 1000, 'free_kit' => true]);
        $this->long   = RaceCategory::factory()->for($this->race)->create(['name' => 'Pulag 50K', 'price' => 5000]);
    }

    private function pastRace(string $name, string $lastDay): Race
    {
        return Race::factory()->closed()->create(['name' => $name, 'starts_on' => $lastDay, 'ends_on' => $lastDay]);
    }

    private function person(string $name = 'Maria', bool $account = true): VolunteerApplication
    {
        $email  = strtolower($name) . '@example.com';
        $person = new VolunteerApplication([
            'full_name' => $name, 'email' => $email, 'mobile_number' => '09171234567', 'city_province' => 'Baguio City',
            'shirt_size' => 'M', 'running_experience' => ['Trail Runner'], 'years_running' => '3–5 years', 'motivation' => 'Soup.',
        ]);
        if ($account) {
            $person->user()->associate(User::factory()->create(['role' => 'volunteer', 'name' => $name, 'email' => $email]));
        }
        $person->forceFill(['status' => 'approved'])->save();

        return $person;
    }

    /** Puts them on a race's list and records their hours the way an admin does. */
    private function work(VolunteerApplication $person, float|string|null $hours, ?Race $race = null): RaceVolunteer
    {
        $race ??= $this->worked;
        $row    = $race->raceVolunteers()->firstOrCreate(['volunteer_application_id' => $person->id]);
        $this->record($row, $hours)->assertSessionHasNoErrors();

        return $row->fresh();
    }

    private function record(RaceVolunteer $row, float|string|null $hours, mixed $was = 'now')
    {
        return $this->actingAs($this->admin)->patch(route('admin.races.volunteers.hours', [$row->race_id, $row]), [
            'hours' => $hours, 'was' => $was === 'now' ? $row->fresh()->hours : $was, 'hours_for' => $row->id,
        ]);
    }

    private function enter(VolunteerApplication $person, RaceCategory $category, ?string $reward, array $changes = [], array $runner = [])
    {
        return $this->actingAs($person->user)->post(route('registration.store', $category->race), $this->payload(
            [[...$this->participant($category), 'email' => $person->email, ...$runner]],
            ['use_reward' => $reward, ...$changes],
        ));
    }

    private function credits(VolunteerApplication $person): VolunteerCredits
    {
        return VolunteerCredits::forUser($person->user->fresh());
    }

    // ------------------------------------------------------------ hours

    public function test_hours_earn_the_highest_reward_reached(): void
    {
        $person = $this->person();
        foreach ([[5.75, null, null], [6, 'credit', 1500.0], [8.75, 'credit', 1500.0], [9, 'kit', null], [0, null, null]] as [$hours, $reward, $amount]) {
            $row = $this->work($person, $hours);
            $this->assertSame([(float) $hours, $reward, $amount], [$row->hours, $row->reward, $row->reward_amount]);
        }
        $this->assertSame($this->admin->id, $row->hours_by);
        $this->assertNull($this->work($person, null)->hours);
        Mail::assertNothingSent();
    }

    public function test_a_race_can_change_its_rewards_without_touching_recorded_ones(): void
    {
        $save = fn (array $rewards) => $this->actingAs($this->admin)->put(route('admin.volunteer-rewards.update', $this->worked), ['race' => $this->worked->id, ...$rewards]);
        $first = $this->work($this->person(), 6);

        $save(['credit_hours' => 5, 'credit_amount' => 1500, 'kit_hours' => 4])->assertSessionHasErrors('kit_hours');
        $save(['credit_hours' => 4, 'credit_amount' => 2000, 'kit_hours' => 12])->assertSessionHasNoErrors();

        $this->record($first, 6);
        $this->assertSame(1500.0, $first->fresh()->reward_amount);
        $this->assertSame(2000.0, $this->work($this->person('Ben'), 10)->reward_amount);
        $this->get(route('admin.volunteer-rewards.index'))->assertOk()->assertSee('value="2000"', false);
    }

    public function test_the_rewards_page_sets_each_race_and_the_categories_a_free_kit_covers(): void
    {
        $numbers = ['credit_hours' => 5, 'credit_amount' => 1200, 'kit_hours' => 10];
        $url     = route('admin.volunteer-rewards.update', $this->race);
        $other   = RaceCategory::factory()->for($this->worked)->create(['free_kit' => true]);

        $this->actingAs($this->person()->user)->get(route('admin.volunteer-rewards.index'))->assertForbidden();
        $this->put($url, $numbers)->assertForbidden();

        $this->actingAs($this->admin)->put($url, [...$numbers, 'free_kit' => [$other->id]])->assertSessionHasErrors('free_kit.0');
        $this->put($url, [...$numbers, 'free_kit' => [$this->long->id]])->assertRedirect(route('admin.volunteer-rewards.index') . "#race-{$this->race->id}");
        $this->assertSame([false, true, true], [$this->short->fresh()->free_kit, $this->long->fresh()->free_kit, $other->fresh()->free_kit]);
        $this->assertSame([5.0, 1200.0, 10.0, 6.0], [$this->race->fresh()->credit_hours, $this->race->fresh()->credit_amount, $this->race->fresh()->kit_hours, $this->worked->fresh()->credit_hours]);

        $this->put($url, $numbers);
        $this->assertFalse($this->long->fresh()->free_kit);

        // A race that's over keeps its categories as they were.
        $this->put(route('admin.volunteer-rewards.update', $this->worked), $numbers)->assertSessionHasNoErrors();
        $this->assertTrue($other->fresh()->free_kit);
        $this->worked->fresh()->update(['kit_hours' => 9]);

        // A mistake shows on that race's card only.
        $this->followingRedirects()->put($url, ['race' => $this->race->id, 'credit_hours' => 5, 'credit_amount' => 1, 'kit_hours' => 4])
            ->assertOk()->assertSee('A free race kit must need more hours than the credit.')->assertSee('value="9"', false);
    }

    public function test_hours_wait_for_the_last_day_and_need_real_numbers(): void
    {
        $person = $this->person();
        $early  = $this->race->raceVolunteers()->create(['volunteer_application_id' => $person->id]);
        $this->record($early, 9)->assertRedirect(route('admin.races.volunteers.index', $this->race) . "#v-{$early->id}")->assertSessionHas('error');
        $this->assertNull($early->fresh()->hours);

        $row = $this->worked->raceVolunteers()->create(['volunteer_application_id' => $person->id]);
        foreach (['-1', '201', 'six', '6.1'] as $wrong) {
            $this->record($row, $wrong)->assertSessionHasErrors('hours');
        }
        // The message shows in their own row.
        $page = route('admin.races.volunteers.index', $this->worked);
        $this->from($page)->followingRedirects()->record($row, '6.1')->assertOk()->assertSee('Use quarter hours');

        // Not through another race's address, and not by volunteers.
        $this->actingAs($this->admin)->patch(route('admin.races.volunteers.hours', [$this->worked, $early]), ['hours' => 9])->assertNotFound();
        $this->actingAs($person->user)->patch(route('admin.races.volunteers.hours', [$this->worked, $row]), ['hours' => 9])->assertForbidden();
        $this->assertNull($row->fresh()->hours);

        // Hours aren't offered before the first volunteer day.
        $this->actingAs($this->admin)->get(route('admin.races.volunteers.index', $this->race))->assertDontSee('Hours worked');
    }

    public function test_hours_open_on_the_first_volunteer_day_while_planning_goes_on(): void
    {
        $race = Race::factory()->create(['starts_on' => '2027-06-12', 'ends_on' => '2027-06-14', 'volunteers_from' => '2027-06-11', 'volunteers_until' => '2027-06-14']);
        $row  = $race->raceVolunteers()->create(['volunteer_application_id' => $this->person()->id]);
        $page = route('admin.races.volunteers.index', $race);

        $this->travelTo('2027-06-10 15:00:00'); // 11 PM the day before, in Manila
        $this->record($row, 6)->assertSessionHas('error', 'You can record hours from Jun 11, 2027, the first day volunteers are needed.');

        $this->travelTo('2027-06-10 17:00:00');
        $this->get($page)->assertSee('Hours worked')->assertSee('Would like');
        $this->record($row, 6)->assertSessionHasNoErrors();
        $this->assertSame([6.0, 'credit'], [(float) $row->fresh()->hours, $row->fresh()->reward]);

        $this->travelTo('2027-06-14 04:00:00');
        $this->get($page)->assertSee('Hours worked')->assertDontSee('Would like');

        // Without volunteer days, it's the race's first day. It's never later than its last.
        $this->assertSame('2027-06-12', $race->fill(['volunteers_from' => null])->hoursFrom()->toDateString());
        $this->assertSame('2027-06-14', $race->fill(['volunteers_from' => '2027-07-01'])->hoursFrom()->toDateString());
    }

    public function test_an_old_tab_does_not_undo_newer_hours(): void
    {
        $row = $this->work($this->person(), 7);
        $this->record($row, 3, was: null)->assertSessionHasErrors('hours');
        $this->assertSame(7.0, $row->fresh()->hours);
    }

    public function test_a_past_race_without_roles_still_takes_volunteers_and_hours(): void
    {
        $person = $this->person();
        $page   = route('admin.races.volunteers.index', $this->worked);
        $this->actingAs($this->admin)->get($page)->assertOk()->assertSee('Add Volunteer')->assertDontSee('What help does this race need?');
        $this->post(route('admin.races.volunteers.store', $this->worked), ['volunteer' => $person->id])->assertSessionHasNoErrors();
        $this->get($page)->assertSee('1 person has no hours recorded yet')->assertSee('Record Hours')->assertSee('Hours worked');
        $this->work($person, 9);
        $this->get($page)->assertSee('Everyone has their hours recorded')->assertSee('Send Rewards Email (1)')->assertSee('9 hours')->assertSee('Free race kit')->assertSee('Rewards email not sent yet');
        $this->get(route('admin.volunteers.index'))->assertSee('1 free race kit');
    }

    // ------------------------------------------------------------ use-by dates

    public function test_credit_lasts_a_year_and_working_again_in_time_extends_it(): void
    {
        $person = $this->person();
        $this->work($person, 6);
        $this->assertSame('2027-11-15', $this->credits($person)->expiresOn()->toDateString());

        // Under 6 hours earns nothing, but still extends.
        $this->travelTo('2027-11-15 04:00:00');
        $this->work($person, 3, $this->pastRace('Second', '2027-11-15'));
        $this->assertSame([1500.0, '2028-11-15'], [$this->credits($person)->balance(), $this->credits($person)->expiresOn()->toDateString()]);

        $this->travelTo('2028-11-15 15:00:00'); // 11 PM on the last day in Manila
        $this->assertSame(1500.0, $this->credits($person)->balance());
        $this->travelTo('2028-11-15 17:00:00');
        $this->assertSame(0.0, $this->credits($person)->balance());

        // Too late: only the new race's credit counts. Not showing up never extends.
        $this->work($person, 6, $this->pastRace('Third', '2028-11-16'));
        $this->assertSame([1500.0, '2029-11-16'], [$this->credits($person)->balance(), $this->credits($person)->expiresOn()->toDateString()]);
    }

    public function test_not_showing_up_does_not_extend(): void
    {
        $person = $this->person();
        $this->work($person, 6);
        $this->travelTo('2027-06-02 04:00:00');
        $this->work($person, 0, $this->pastRace('Second', '2027-06-01'));
        $this->assertSame('2027-11-15', $this->credits($person)->expiresOn()->toDateString());
    }

    public function test_rewards_follow_the_person_and_need_a_verified_email(): void
    {
        $person = $this->person();
        $this->work($person, 6);
        // Reopened, declined, then approved on a new application.
        $person->forceFill(['status' => 'declined'])->save();
        $again = $person->replicate(['volunteer_number'])->forceFill(['status' => 'approved']);
        $again->save();
        $this->assertSame(1500.0, $this->credits($person)->balance());
        $this->assertSame(1500.0, VolunteerCredits::forApplication($again)->balance());

        $person->user->forceFill(['email_verified_at' => null])->save();
        $this->assertTrue($this->credits($person)->isEmpty());
        $this->assertTrue(VolunteerCredits::forUser(null)->isEmpty());
    }

    // ------------------------------------------------------------ spending

    public function test_credit_comes_off_the_fee_and_the_rest_stays(): void
    {
        $person = $this->person();
        $this->work($person, 6);
        $this->enter($person, $this->short, 'credit', ['proof_of_payment' => null])->assertSessionHasNoErrors()
            ->assertRedirect(route('registration.success', $this->race));

        $entry = Registration::sole();
        $this->assertSame(['0.00', '1000.00', 1000.0], [$entry->price_paid, $entry->credit_amount, $entry->fee_before_discount]);
        $this->assertSame(500.0, $this->credits($person)->balance());
        $this->assertSame(0, PaymentProof::count());
        Mail::assertSent(RegistrationReceived::class, fn ($mail) => $mail->assertSeeInHtml('₱1,000 used')->assertSeeInHtml('check your entry, which') !== null);
        $this->get(route('registration.success', $this->race))->assertDontSee('proof of payment');

        $this->get(route('dashboard'))->assertSee('paid with ₱1,000 volunteer credit')->assertSee('Checking entry')->assertDontSee('Checking payment');

        // The rest goes toward a longer race, with a receipt for what's left.
        $this->enter($person, $this->long, 'credit', ['proof_of_payment' => null])->assertSessionHasErrors('proof_of_payment');
        $this->enter($person, $this->long, 'credit')->assertSessionHasNoErrors();
        $this->assertSame('4500.00', Registration::where('race_category_id', $this->long->id)->sole()->price_paid);
        $this->assertSame(1, PaymentProof::count());
        $this->assertSame(0.0, $this->credits($person)->balance());

        $this->get(route('dashboard'))->assertOk()->assertSee('You have nothing left to use')->assertSee('₱1,000 used');
    }

    public function test_several_credits_are_spent_together_earliest_first(): void
    {
        $person = $this->person();
        $first  = $this->work($person, 6);
        $second = $this->work($person, 7, $this->pastRace('Second', '2026-12-20'));
        $this->assertSame(3000.0, $this->credits($person)->balance());

        $this->short->update(['price' => 2000]);
        $this->enter($person, $this->short, 'credit')->assertSessionHasNoErrors();
        $this->assertSame([$first->id => 1500.0, $second->id => 500.0], VolunteerCreditUse::pluck('amount', 'race_volunteer_id')->all());
        $this->assertSame(1000.0, $this->credits($person)->balance());
    }

    public function test_a_free_kit_pays_the_whole_fee_once_in_covered_categories(): void
    {
        $person = $this->person();
        $this->work($person, 9);
        $this->enter($person, $this->long, 'kit')->assertSessionHasErrors(['use_reward' => "A free race kit doesn't cover Pulag 50K."]);
        DiscountCode::factory()->create(['code' => 'TEN', 'all_races' => true]);
        $this->enter($person, $this->short, 'kit', ['discount_code' => 'TEN'])->assertSessionHasErrors('use_reward');
        $this->enter($person, $this->short, 'credit')->assertSessionHasErrors('use_reward');

        $this->enter($person, $this->short, 'kit', ['proof_of_payment' => null])->assertSessionHasNoErrors();
        $this->assertTrue(Registration::sole()->usedFreeKit());
        $this->enter($person, $this->short, 'kit')->assertSessionHasErrors('use_reward');
        $this->assertSame(1, Registration::count());
    }

    public function test_a_code_comes_off_before_credit(): void
    {
        $person = $this->person();
        $this->work($person, 6);
        DiscountCode::factory()->create(['code' => 'TEN', 'all_races' => true, 'discount_percentage' => 10]);
        $this->enter($person, $this->long, 'credit', ['discount_code' => 'TEN'])->assertSessionHasNoErrors();

        $entry = Registration::sole();
        $this->assertSame(['3000.00', '500.00', '1500.00', 5000.0], [$entry->price_paid, $entry->discount_amount, $entry->credit_amount, $entry->fee_before_discount]);
        $this->assertSame(1, DiscountCode::sole()->used_count);
    }

    public function test_rewards_are_refused_when_they_should_be(): void
    {
        $person = $this->person();
        $this->work($person, 6);
        $try = fn (...$with) => $this->enter($person, $this->long, 'credit', ...$with);

        $try(runner: ['email' => 'friend@example.com'])->assertSessionHasErrors('use_reward');
        // The form promised more than they have, so they may have paid too little.
        $try(changes: ['credit_shown' => '5000'])->assertSessionHasErrors('use_reward');
        $this->enter($person, $this->long, 'gold')->assertSessionHasErrors('use_reward');
        $this->enter($this->person('Ben'), $this->long, 'credit')->assertSessionHasErrors('use_reward');
        auth()->logout();
        $this->post(route('registration.store', $this->race), $this->payload($this->participants($this->long, 1), ['use_reward' => 'credit']))->assertSessionHasErrors('use_reward');

        $this->travelTo('2027-11-16 04:00:00');
        $try()->assertSessionHasErrors('use_reward');
        $this->assertSame(0, Registration::count());

        // A receipt is still required without a reward.
        $this->enter($person, $this->short, null, ['proof_of_payment' => null])->assertSessionHasErrors('proof_of_payment');
    }

    public function test_an_expected_credit_and_a_different_case_email_are_fine(): void
    {
        $person = $this->person();
        $this->work($person, 6);
        $this->enter($person, $this->long, 'credit', ['credit_shown' => '1500'], ['email' => 'MARIA@Example.com'])->assertSessionHasNoErrors();
        $this->assertSame('3500.00', Registration::sole()->price_paid);
    }

    public function test_groups_cannot_use_rewards(): void
    {
        $person = $this->person();
        $this->work($person, 6);
        $this->actingAs($person->user)->post(route('registration.group.store', $this->race), $this->payload($this->participants($this->short, 5), ['use_reward' => 'credit']))->assertSessionHasNoErrors();
        $this->assertSame(0, VolunteerCreditUse::count());
        $this->get(route('registration.group.create', $this->race))->assertOk()->assertDontSee('Use your volunteer rewards?');
    }

    // ------------------------------------------------------------ after submitting

    public function test_rejecting_gives_credit_back_and_approving_takes_it_again(): void
    {
        $person = $this->person();
        $this->work($person, 6);
        $this->enter($person, $this->long, 'credit');
        $entry = Registration::sole();

        $this->actingAs($this->admin)->post(route('admin.registrations.reject', $entry), ['admin_notes' => 'Blurry receipt'])->assertSessionHasNoErrors();
        $this->assertSame(1500.0, $this->credits($person)->balance());
        $this->actingAs($person->user)->get(route('dashboard'))->assertSee('You got your volunteer credit back');

        $this->actingAs($this->admin)->post(route('admin.registrations.approve', $entry))->assertSessionHas('success');
        $this->assertSame(0.0, $this->credits($person)->balance());

        // Rejected, then the credit goes to another entry: the first can't have it too.
        $this->post(route('admin.registrations.reject', $entry), ['admin_notes' => 'No']);
        $this->enter($person, $this->short, 'credit', ['proof_of_payment' => null])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.registrations.approve', $entry))->assertSessionHas('error');
        $this->assertSame('rejected', $entry->fresh()->status);
    }

    public function test_a_covered_entry_is_approved_without_a_receipt_and_adds_no_revenue(): void
    {
        $person = $this->person();
        $this->work($person, 9);
        $this->enter($person, $this->short, 'kit', ['proof_of_payment' => null]);
        $entry = Registration::sole();

        $this->actingAs($this->admin)->get(route('admin.registrations.show', $entry))->assertOk()
            ->assertSee('No payment to check')->assertSee('Free Race Kit')->assertSee('Cordillera 2026');
        $this->post(route('admin.registrations.approve', $entry))->assertSessionHas('success');
        $this->assertSame(0.0, (float) Registration::where('status', 'approved')->sum('price_paid'));
        $this->get(route('admin.dashboard'))->assertOk();
        $this->get(route('admin.races.show', $this->race))->assertOk()->assertSee('₱0');

        $csv  = array_map(fn ($line) => str_getcsv($line, escape: ''), explode("\n", trim($this->get(route('admin.registrations.export'))->streamedContent())));
        $line = array_combine($csv[0], $csv[1]);
        $this->assertSame(['1000.00', 'yes'], [$line['credit_used'], $line['free_kit']]);
    }

    public function test_used_rewards_cannot_be_taken_away(): void
    {
        $person = $this->person();
        $row    = $this->work($person, 6);
        $this->enter($person, $this->short, 'credit', ['proof_of_payment' => null]);

        foreach ([3, 9, null] as $hours) {
            $this->record($row, $hours)->assertSessionHasErrors('hours');
        }
        $this->assertSame(6.0, $row->fresh()->hours);
        $this->record($row, 8)->assertSessionHasNoErrors();
        $this->assertSame(500.0, $this->credits($person)->balance());
    }

    // ------------------------------------------------------------ what they see

    public function test_the_form_and_dashboard_offer_what_they_have(): void
    {
        $person = $this->person();
        $form   = route('registration.create', $this->race);
        $this->actingAs($person->user)->get($form)->assertDontSee('Use your volunteer rewards?');
        $this->get(route('dashboard'))->assertSee('My credits')->assertSee('We add it here after the race');

        $this->work($person, 6);
        $this->work($person, 9, $this->pastRace('Second', '2026-12-20'));
        $this->actingAs($person->user)->get($form)->assertSee('Use my ₱1,500 credit')->assertSee('Pays the whole fee for Pulag 10K.')->assertSee('December 20, 2027');
        $this->get(route('dashboard'))->assertSee('₱1,500')->assertSee('and 1 free race kit')->assertSee('Expires December 20, 2027')->assertDontSee('Use it for')
            ->assertSeeInOrder(['My credits', 'History', 'Earned', 'Second', 'Dec 20, 2026', 'Free kit', 'Cordillera 2026', 'Nov 15, 2026', '₱1,500'])->assertDontSee('Past races');

        // Someone who never volunteered sees none of it.
        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->assertDontSee('My credits');
    }

    public function test_the_rewards_email_is_previewed_and_sent_once_until_hours_change(): void
    {
        $this->work($this->person('Cara'), 0);
        $person = $this->person();
        $row    = $this->work($person, 6);
        $this->work($this->person('Ben', account: false), 9);

        $page = route('admin.races.volunteers.rewards', $this->worked);
        $this->get($page)->assertOk()->assertSee('6 h, ₱1,500 credit')->assertSee('9 h, Free race kit')->assertDontSee('Cara');
        Mail::assertNothingSent();

        $this->post($page)->assertSessionHas('success', 'Sent 2 emails.');
        Mail::assertSent(VolunteerRewardEarned::class, function ($mail) {
            $mail->hasTo('ben@example.com')
                ? $mail->assertSeeInHtml('Create My Account')->assertSeeInText('Free race kit')
                : $mail->assertSeeInHtml('November 15, 2027')->assertSeeInText('₱1,500 credit')->assertHasSubject('You earned a reward for volunteering at Cordillera 2026');

            return true;
        });
        $this->post($page)->assertSessionHas('success', 'Sent 0 emails.');

        // Corrected to zero after being told: they hear about it.
        $this->work($person, 0);
        $this->assertTrue($row->fresh()->needsRewardEmail());
        $this->post($page)->assertSessionHas('success', 'Sent 1 email.');
        Mail::assertSent(VolunteerRewardEarned::class, fn ($mail) => $mail->changed && $mail->hasTo($person->email) && $mail->assertSeeInHtml('0 hours') !== null);
    }

    public function test_the_category_form_saves_free_kits(): void
    {
        $this->actingAs($this->admin)->get(route('admin.race-categories.edit', $this->long))->assertSee('A free race kit covers this category');
        $this->put(route('admin.race-categories.update', $this->long), [
            ...$this->long->only(['name', 'price', 'distance_km', 'max_slots', 'bib_start_number']), 'is_active' => 1, 'free_kit' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertTrue($this->long->fresh()->free_kit);
    }
}
