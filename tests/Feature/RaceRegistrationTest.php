<?php

namespace Tests\Feature;

use App\Models\DiscountCode;
use App\Models\Race;
use App\Models\RaceCategory;
use App\Models\Registration;
use App\Models\RegistrationGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsRegistrationPayloads;
use Tests\TestCase;

/** Public registration when there is more than one race, and early bird prices. */
class RaceRegistrationTest extends TestCase
{
    use RefreshDatabase;
    use BuildsRegistrationPayloads;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('s3');
        Mail::fake();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function register(Race $race, RaceCategory $category, array $overrides = [], int $n = 1)
    {
        return $this->post(route('registration.store', $race), $this->payload([$this->participant($category, $n)], $overrides));
    }

    // ------------------------------------------------------------------
    // Finding the form
    // ------------------------------------------------------------------

    public function test_register_goes_to_the_only_open_race_and_old_links_still_work(): void
    {
        Race::factory()->draft()->create();
        Race::factory()->closed()->create();
        $open = Race::factory()->create();

        $this->get('/register')->assertRedirect(route('registration.create', $open));
        $this->get('/register-admin')->assertRedirect('/register');
        $this->get('/register-admin/group')->assertRedirect('/register');
    }

    public function test_register_lists_several_open_races_and_says_when_none_are(): void
    {
        $this->get('/register')->assertOk()->assertSee('Registration is closed');

        Race::factory()->create(['name' => 'First Race']);
        Race::factory()->create(['name' => 'Second Race']);
        Race::factory()->draft()->create(['name' => 'Secret Race']);

        $this->get('/register')->assertOk()->assertSee('First Race')->assertSee('Second Race')->assertDontSee('Secret Race');
    }

    public function test_the_form_shows_its_own_race(): void
    {
        $race = Race::factory()->create([
            'name'         => 'Pulag Sky Race',
            'payment_bank' => 'Summit Bank',
            'waiver'       => "### Risks\n\nMountains are **steep**. <script>alert(1)</script>",
            'rules'        => 'See [the map](/map).',
        ]);
        RaceCategory::factory()->for($race)->create(['name' => 'Pulag 42K']);
        RaceCategory::factory()->for(Race::factory())->create(['name' => 'Other 10K']);

        foreach (['registration.create', 'registration.group.create'] as $name) {
            $this->get(route($name, $race))->assertOk()
                ->assertSee('Pulag Sky Race')
                ->assertSee('Summit Bank')
                ->assertSee('Pulag 42K')
                ->assertDontSee('Other 10K')
                ->assertSee('<strong>steep</strong>', false)
                ->assertDontSee('<script>alert(1)', false)
                ->assertSee('<a target="_blank" rel="noopener" href="/map">', false)
                ->assertDontSee('Cordillera');
        }
    }

    // ------------------------------------------------------------------
    // Draft, closed and dated races
    // ------------------------------------------------------------------

    public function test_the_public_cannot_see_or_use_a_draft(): void
    {
        $race = Race::factory()->draft()->create();
        $category = RaceCategory::factory()->for($race)->create();

        $this->get(route('registration.create', $race))->assertNotFound();
        $this->get(route('registration.group.create', $race))->assertNotFound();
        $this->register($race, $category)->assertSessionHasErrors('race');
        $this->assertSame(0, Registration::count());
    }

    public function test_a_closed_race_says_so_and_refuses_entries(): void
    {
        $race = Race::factory()->closed()->create();
        $category = RaceCategory::factory()->for($race)->create();

        $this->get(route('registration.create', $race))->assertOk()->assertSee('Registration is closed')->assertDontSee('Proof of Payment');

        $this->from(route('registration.create', $race))->followingRedirects()
            ->post(route('registration.store', $race), $this->payload([$this->participant($category)]))
            ->assertSee('If you already paid, email race@example.com');
        $this->post(route('registration.group.store', $race), $this->payload($this->participants($category, 5)))
            ->assertSessionHasErrors('race');

        $this->assertSame(0, Registration::count());
        $this->assertCount(0, Storage::disk('s3')->allFiles());
    }

    public function test_registration_dates_are_followed(): void
    {
        $race = Race::factory()->create([
            'registration_opens_at'  => '2027-01-10 00:00:00',
            'registration_closes_at' => '2027-02-10 00:00:00',
        ]);

        foreach (['2027-01-09 23:59' => false, '2027-01-10 00:00' => true, '2027-02-09 23:59' => true, '2027-02-10 00:00' => false] as $time => $open) {
            $this->travelTo($time);
            $this->assertSame($open, $race->isRegistrationOpen(), $time);
            $this->assertSame($open, Race::registrationOpen()->exists(), $time);
        }

        $this->travelTo('2027-01-09 12:00');
        $this->get(route('registration.create', $race))->assertSee('January 10, 2027, 8:00 AM');
    }

    public function test_an_admin_can_still_enter_a_runner_and_is_told_it_is_not_public(): void
    {
        $race = Race::factory()->closed()->create();
        $category = RaceCategory::factory()->for($race)->create();
        $this->actingAs($this->admin());

        $this->get(route('registration.create', $race))->assertOk()->assertSee('open to the public');
        $this->register($race, $category)->assertSessionHasNoErrors();
        $this->assertSame(1, Registration::count());
    }

    // ------------------------------------------------------------------
    // Races kept apart
    // ------------------------------------------------------------------

    public function test_two_races_can_share_a_category_slug_with_separate_bibs_and_slots(): void
    {
        [$a, $b] = [Race::factory()->create(), Race::factory()->create()];
        $first  = RaceCategory::factory()->for($a)->create(['slug' => '21k', 'bib_start_number' => 21, 'max_slots' => 1]);
        $second = RaceCategory::factory()->for($b)->create(['slug' => '21k', 'bib_start_number' => 21, 'max_slots' => 1]);

        $this->register($a, $first)->assertSessionHasNoErrors();
        $this->register($b, $second)->assertSessionHasNoErrors();
        $this->register($a, $first, n: 2)->assertSessionHasErrors('participants.0.race_category_id');

        foreach (Registration::all() as $registration) {
            $registration->assignBibNumber();
            $this->assertSame('21-001', $registration->fresh()->formatted_bib);
        }
    }

    public function test_a_category_from_another_race_or_an_inactive_one_is_refused(): void
    {
        $race = Race::factory()->create();
        $other = RaceCategory::factory()->for(Race::factory())->create();
        $inactive = RaceCategory::factory()->for($race)->inactive()->create();

        $this->register($race, $other)->assertSessionHasErrors('participants.0.race_category_id');
        $this->register($race, $inactive)->assertSessionHasErrors('participants.0.race_category_id');
        $this->assertSame(0, Registration::count());
    }

    // ------------------------------------------------------------------
    // Early bird
    // ------------------------------------------------------------------

    private function earlyBirdCategory(): RaceCategory
    {
        return RaceCategory::factory()->priced(1000)->create([
            'early_birds' => [['price' => 800, 'ends_at' => '2027-01-10T12:00:00+00:00']],
        ]);
    }

    public function test_early_bird_ends_on_time(): void
    {
        $category = $this->earlyBirdCategory();
        $race = $category->race;

        $this->travelTo('2027-01-10 11:59:59');
        $this->get(route('registration.create', $race))->assertSee('Early bird until Jan 10, 8:00 PM')->assertSee('"price":800', false);
        $this->register($race, $category);

        $this->travelTo('2027-01-10 12:00:00');
        $this->get(route('registration.create', $race))->assertDontSee('Early bird until')->assertSee('"price":1000', false);
        $this->register($race, $category, n: 2);

        $this->assertEquals([800, 1000], Registration::orderBy('email')->pluck('price_paid')->map(fn ($p) => (float) $p)->all());
    }

    public function test_a_form_loaded_before_the_deadline_keeps_its_price_for_two_hours(): void
    {
        $category = $this->earlyBirdCategory();
        $quote = ['quoted_at' => Crypt::encryptString('2027-01-10T09:00:00+00:00')];

        $this->travelTo('2027-01-10 13:59:00');
        $this->register($category->race, $category, $quote);
        $this->assertEquals(800, Registration::sole()->price_paid);

        $this->travelTo('2027-01-10 14:00:01');
        $this->register($category->race, $category, $quote, 2);
        $this->assertEquals(1000, Registration::where('email', 'runner2@example.com')->sole()->price_paid);

        // A made up load time counts for nothing.
        $this->register($category->race, $category, ['quoted_at' => '2027-01-01'], 3);
        $this->register($category->race, $category, ['quoted_at' => ['x']], 4);
        $this->assertEquals(2000, Registration::whereIn('email', ['runner3@example.com', 'runner4@example.com'])->sum('price_paid'));
    }

    public function test_the_form_keeps_its_load_time_after_a_validation_error(): void
    {
        $category = $this->earlyBirdCategory();
        $url = route('registration.create', $category->race);
        $quote = Crypt::encryptString('2027-01-10T11:00:00+00:00');

        $this->travelTo('2027-01-10 12:30:00');
        $this->from($url)->followingRedirects()
            ->post(route('registration.store', $category->race), ['quoted_at' => $quote])
            ->assertSee($quote)
            ->assertSee('"price":800', false);
    }

    public function test_discounts_apply_on_top_of_early_bird(): void
    {
        $category = $this->earlyBirdCategory();
        $race = $category->race;
        DiscountCode::factory()->forCategories($category)->create(['code' => 'TEN', 'discount_percentage' => 10]);
        $this->travelTo('2027-01-09 12:00:00');

        $this->postJson(route('registration.validateDiscount', $race), ['code' => 'TEN', 'race_category_id' => $category->id])
            ->assertOk()->assertJson(['base_price' => 800, 'discount_amount' => 80, 'total' => 720]);

        $this->register($race, $category, ['discount_code' => 'TEN']);
        $this->assertEquals(720, Registration::sole()->price_paid);

        $this->post(route('registration.group.store', $race), $this->payload($this->participants($category, 5)));
        $this->assertEquals(4000, RegistrationGroup::sole()->subtotal);
        $this->assertEquals(3800, RegistrationGroup::sole()->total_due);
    }

    public function test_the_fee_moves_through_each_early_bird_then_regular_then_late(): void
    {
        $category = RaceCategory::factory()->priced(1000)->create([
            // Order in storage doesn't matter.
            'early_birds'    => [
                ['price' => 900, 'ends_at' => '2027-01-20T12:00:00+00:00'],
                ['price' => 800, 'ends_at' => '2027-01-10T12:00:00+00:00'],
            ],
            'late_price'     => 1300,
            'late_starts_at' => '2027-02-10 12:00:00',
        ]);
        $url = route('registration.create', $category->race);

        foreach ([
            ['2027-01-10 11:59:59', 800, 'Early bird until Jan 10, 8:00 PM, then ₱900'],
            ['2027-01-10 12:00:00', 900, 'Early bird until Jan 20, 8:00 PM, then ₱1,000'],
            ['2027-01-20 12:00:00', 1000, '₱1,300 from Feb 10, 8:00 PM'],
            ['2027-02-10 11:59:59', 1000, '₱1,300 from Feb 10, 8:00 PM'],
            ['2027-02-10 12:00:00', 1300, 'Late registration fee'],
        ] as $n => [$time, $fee, $text]) {
            $this->travelTo($time);
            $this->get($url)->assertSee($text)->assertSee("\"price\":{$fee}", false);
            $this->register($category->race, $category, n: $n + 1);
            $this->assertEquals($fee, Registration::where('email', 'runner' . ($n + 1) . '@example.com')->sole()->price_paid);
        }

        // Loaded before the late fee started, sent within two hours of it.
        $this->travelTo('2027-02-10 13:00:00');
        $this->register($category->race, $category, ['quoted_at' => Crypt::encryptString('2027-02-10T11:30:00+00:00')], 9);
        $this->assertEquals(1000, Registration::where('email', 'runner9@example.com')->sole()->price_paid);

        // The admin pages show the fee charged, not today's.
        $first = Registration::where('email', 'runner1@example.com')->sole();
        $this->assertEquals(800, $first->fee_before_discount);
        $this->actingAs($this->admin())->get(route('admin.registrations.show', $first))->assertOk()->assertSee('₱800.00');
    }
}
