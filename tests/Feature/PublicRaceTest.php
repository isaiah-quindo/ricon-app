<?php

namespace Tests\Feature;

use App\Models\Race;
use App\Models\RaceCategory;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicRaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-25 04:00:00'); // noon in Manila
    }

    public function test_tgc_100_2026_pages_load_and_old_addresses_lead_to_them(): void
    {
        $base = '/races/tgc100-2026';
        $moved = ['/rules' => 'rules', '/faqs' => 'faqs', '/runners-handbook' => 'handbook'];
        foreach (['100km', '60km', '21km', '10km'] as $slug) {
            $moved["/race-category/{$slug}"] = $slug;
            $moved["/race-category/{$slug}/route"] = "{$slug}/route";
        }

        foreach ($moved as $old => $new) {
            $this->get($old)->assertStatus(302)->assertRedirect("{$base}/{$new}");
            $this->get("{$base}/{$new}")->assertOk()->assertSee('aria-label="TGC 100 2026"', false);
        }

        $this->get($base)->assertOk()->assertSee('Held November 13 to 15, 2026');
        $this->get('/race-category/5km')->assertNotFound();
    }

    public function test_tgc_100_2026_race_links_to_its_own_pages(): void
    {
        Race::factory()->closed()->create(['slug' => 'tgc-100-2026', 'starts_on' => '2026-11-13']);

        $this->get('/races/tgc-100-2026')->assertRedirect('/races/tgc100-2026');
        $this->get('/')->assertSee('href="' . route('tgc100-2026.index') . '"', false);
    }

    public function test_races_are_listed_as_upcoming_until_their_last_day_is_over_in_manila(): void
    {
        Race::factory()->create(['name' => 'Later Race', 'starts_on' => '2027-06-01']);
        Race::factory()->closed()->create(['name' => 'Ends Today', 'starts_on' => '2026-12-24', 'ends_on' => '2026-12-25']);
        Race::factory()->closed()->create(['name' => 'Old Race', 'starts_on' => '2026-12-24']);
        Race::factory()->draft()->create(['name' => 'Secret Race']);

        foreach (['/', '/races'] as $page) {
            $this->get($page)->assertOk()
                ->assertSeeInOrder(['Upcoming Races', 'Ends Today', 'Later Race', 'Past Races', 'Old Race'])
                ->assertDontSee('Secret Race');
        }

        $this->travelTo('2026-12-25 16:30:00'); // just past midnight in Manila
        $this->get('/')->assertSeeInOrder(['Later Race', 'Past Races', 'Ends Today']);
    }

    public function test_home_page_without_an_upcoming_race(): void
    {
        $empty = 'Our next race is on the way';
        $this->get('/')->assertOk()->assertSee($empty)->assertDontSee('Upcoming Races')->assertDontSee('Past Races');

        $old = Race::factory()->closed()->create(['starts_on' => '2026-11-01']);
        $this->get('/')->assertSee('href="#past-races"', false)->assertSee('id="past-races"', false)
            ->assertSee($empty)->assertDontSee('Upcoming Races');
        $this->get('/races')->assertSee($empty)->assertSee($old->name);

        Race::factory()->create();
        $this->get('/')->assertSee('See Upcoming Races')->assertDontSee($empty)->assertDontSee('See Past Races');
    }

    public function test_race_page_shows_active_categories_todays_fee_and_full_ones(): void
    {
        $race = Race::factory()->create(['location' => 'Baguio City', 'rules' => '**Carry** a whistle.']);
        RaceCategory::factory()->for($race)->create(['name' => 'Long', 'price' => 9000, 'distance_km' => '100',
            'early_birds' => [['price' => 7500, 'ends_at' => '2027-01-31T15:59:00Z']]]);
        $short = RaceCategory::factory()->for($race)->create(['name' => 'Short', 'price' => 1500, 'distance_km' => '10', 'max_slots' => 1]);
        RaceCategory::factory()->for($race)->inactive()->create(['name' => 'Hidden Distance']);
        Registration::factory()->create(['race_category_id' => $short->id]);

        $this->get($race->publicUrl())->assertOk()
            ->assertSeeInOrder(['Baguio City', 'Long', '₱7,500', 'Early bird until Jan 31, 2027, 11:59 PM', 'Short', '₱1,500', 'Full'])
            ->assertSee('<strong>Carry</strong>', false)
            ->assertSee(route('registration.create', $race))
            ->assertDontSee('Hidden Distance')
            ->assertDontSee('All distances are full.');
    }

    public function test_race_page_says_why_nobody_can_register(): void
    {
        $race = Race::factory()->create(['registration_opens_at' => '2027-01-10 01:00:00']);
        $category = RaceCategory::factory()->for($race)->create(['max_slots' => 1]);
        $sees = fn ($text) => $this->get($race->publicUrl())->assertOk()->assertSee($text)->assertDontSee(route('registration.create', $race));

        $sees('Registration opens on January 10, 2027, 9:00 AM Philippine time.');

        $race->update(['registration_opens_at' => null]);
        Registration::factory()->create(['race_category_id' => $category->id]);
        $sees('All distances are full.');

        $race->update(['status' => 'closed']);
        $sees('Registration is closed.');

        $race->update(['status' => 'open', 'starts_on' => '2026-12-01']);
        $sees('This race is finished.');
    }

    public function test_volunteer_button_only_shows_while_volunteering_is_open(): void
    {
        $race = Race::factory()->create();
        $this->get($race->publicUrl())->assertDontSee(route('volunteer.index'));

        $race->update(['volunteers_open' => true, 'volunteers_from' => '2027-05-01', 'volunteers_until' => '2027-05-01']);
        $this->get($race->publicUrl())->assertSee(route('volunteer.index'));
    }

    public function test_only_admins_can_open_a_draft(): void
    {
        $race = Race::factory()->draft()->create();
        $this->get($race->publicUrl())->assertNotFound();
        $this->actingAs(User::factory()->create())->get($race->publicUrl())->assertNotFound();

        $this->actingAs(User::factory()->create(['role' => 'admin']))->get($race->publicUrl())
            ->assertOk()->assertSee('Draft. Only admins can see this page.');
        $this->get(route('admin.races.show', $race))->assertSee($race->publicUrl());
    }

    public function test_admin_cannot_take_the_address_of_the_static_pages(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('admin.races.store'), ['name' => 'TGC100 2026', 'starts_on' => '2027-01-01', 'contact_email' => 'race@example.com'])
            ->assertSessionHasErrors('slug');
    }

    public function test_changelog_lists_each_version(): void
    {
        $this->get('/changelog')->assertOk()->assertSeeInOrder(['v2.0', 'December 25, 2026', 'Races', 'Volunteers']);
    }
}
