<?php

namespace Tests\Feature;

use App\Enums\RaceStatus;
use App\Mail\GroupRegistrationSummary;
use App\Mail\RegistrationApproved;
use App\Mail\RegistrationRejected;
use App\Models\Race;
use App\Models\RaceCategory;
use App\Models\Registration;
use App\Models\RegistrationGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsRegistrationPayloads;
use Tests\TestCase;

/** Creating and running races in admin. */
class AdminRaceTest extends TestCase
{
    use RefreshDatabase;
    use BuildsRegistrationPayloads;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('s3');
        Mail::fake();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
    }

    private function details(array $overrides = []): array
    {
        return [
            'name'                   => 'Pulag Sky Race',
            'starts_on'              => '2027-05-01',
            'contact_email'          => 'pulag@example.com',
            'payment_bank'           => 'Summit Bank',
            'payment_account_name'   => 'Summit Org',
            'payment_account_number' => '999',
            'waiver'                 => 'Waiver.',
            'rules'                  => 'Rules.',
            ...$overrides,
        ];
    }

    private function categoryDetails(array $overrides = []): array
    {
        return [
            'name' => 'Pulag 42K', 'price' => 2000, 'distance_km' => '42', 'max_slots' => 100, 'bib_start_number' => 42, 'is_active' => 1,
            ...$overrides,
        ];
    }

    public function test_only_admins_reach_races(): void
    {
        $race = Race::factory()->create();
        $this->actingAs(User::factory()->create(['role' => 'volunteer']));

        $this->get(route('admin.races.index'))->assertForbidden();
        $this->post(route('admin.races.store'), $this->details())->assertForbidden();
        $this->patch(route('admin.races.updateStatus', $race), ['status' => 'closed'])->assertForbidden();
    }

    public function test_a_race_goes_from_draft_to_open_once_complete(): void
    {
        $this->get(route('admin.races.create'))->assertOk()->assertSee('Acknowledgment of Risks');
        $this->post(route('admin.races.store'), $this->details([
            'rules' => '', 'status' => 'open', 'registration_opens_at' => '2027-01-10T08:00',
        ]))->assertSessionHasNoErrors();

        $race = Race::sole();
        $this->assertSame('pulag-sky-race', $race->slug);
        $this->assertSame(RaceStatus::Draft, $race->status);
        // Typed in Philippine time, stored in UTC.
        $this->assertSame('2027-01-10 00:00', $race->registration_opens_at->format('Y-m-d H:i'));

        $this->assertSame(['At least one active category', 'Rules'], $race->missingToOpen());
        $this->patch(route('admin.races.updateStatus', $race), ['status' => 'open'])->assertSessionHas('error');
        $this->assertSame(RaceStatus::Draft, $race->fresh()->status);

        $this->post(route('admin.races.categories.store', $race), $this->categoryDetails())->assertSessionHasNoErrors();
        $this->put(route('admin.races.update', $race), $this->details())->assertSessionHasNoErrors();
        $this->patch(route('admin.races.updateStatus', $race), ['status' => 'open'])->assertSessionHas('success');
        $this->assertSame(RaceStatus::Open, $race->fresh()->status);

        // An open race can't lose what its form needs.
        $this->put(route('admin.races.update', $race), $this->details(['payment_account_number' => '']))->assertSessionHasErrors('payment_account_number');

        foreach (['index', 'show', 'edit'] as $page) {
            $this->get(route("admin.races.{$page}", $page === 'index' ? [] : $race))->assertOk()->assertSee('Pulag Sky Race');
        }
    }

    public function test_the_address_is_unique_and_never_changes(): void
    {
        $race = Race::factory()->create(['slug' => 'pulag-sky-race']);

        $this->post(route('admin.races.store'), $this->details())->assertSessionHasErrors('slug');
        $this->put(route('admin.races.update', $race), $this->details(['name' => 'Renamed', 'slug' => 'renamed']));
        $this->assertSame(['Renamed', 'pulag-sky-race'], [$race->fresh()->name, $race->fresh()->slug]);
    }

    public function test_a_qr_code_only_follows_its_own_account(): void
    {
        $race = Race::factory()->create(['payment_account_number' => '999', 'payment_qr' => 'races/old.png']);

        Race::query()->update(['credit_hours' => 5, 'credit_amount' => 1200, 'kit_hours' => 10]);
        $this->post(route('admin.races.store'), $this->details(['name' => 'Same Account']));
        $this->assertSame([5.0, 1200.0, 10.0], array_values(Race::firstWhere('name', 'Same Account')->only('credit_hours', 'credit_amount', 'kit_hours')));
        $this->assertSame('races/old.png', Race::firstWhere('name', 'Same Account')->payment_qr);

        $this->post(route('admin.races.store'), $this->details(['name' => 'Other Account', 'payment_account_number' => '111']));
        $this->assertNull(Race::firstWhere('name', 'Other Account')->payment_qr);

        $this->put(route('admin.races.update', $race), $this->details(['payment_account_number' => '222']));
        $this->assertNull($race->fresh()->payment_qr);

        $this->put(route('admin.races.update', $race), $this->details([
            'payment_account_number' => '333', 'payment_qr' => UploadedFile::fake()->image('qr.png'),
        ]));
        Storage::disk('s3')->assertExists($race->fresh()->payment_qr);
    }

    public function test_the_waiver_locks_after_the_first_registration(): void
    {
        $race = Race::factory()->create(['waiver' => 'Original.']);
        Registration::factory()->for(RaceCategory::factory()->for($race))->create();

        $this->get(route('admin.races.edit', $race))->assertSee('already agreed to this text');
        $this->put(route('admin.races.update', $race), $this->details(['waiver' => 'Changed.', 'rules' => 'New rules.']))->assertSessionHasNoErrors();
        $this->assertSame(['Original.', 'New rules.'], [$race->fresh()->waiver, $race->fresh()->rules]);
    }

    public function test_races_and_categories_in_use_cannot_be_deleted(): void
    {
        $race = Race::factory()->create();
        $used = RaceCategory::factory()->for($race)->create();
        $empty = RaceCategory::factory()->for($race)->create();
        Registration::factory()->for($used)->create();

        $this->delete(route('admin.race-categories.destroy', $used))->assertSessionHas('error');
        $this->delete(route('admin.races.destroy', $race))->assertSessionHas('error');
        $this->assertSame(1, Registration::count());

        $this->delete(route('admin.race-categories.destroy', $empty))->assertSessionHas('success');
        $this->assertModelMissing($empty);

        $blank = Race::factory()->create();
        $this->delete(route('admin.races.destroy', $blank))->assertSessionHas('success');
        $this->assertModelMissing($blank);
    }

    public function test_category_slugs_stay_fixed_and_early_bird_is_checked(): void
    {
        $race = Race::factory()->create();
        $this->get(route('admin.races.categories.create', $race))->assertOk();
        $this->post(route('admin.races.categories.store', $race), $this->categoryDetails([
            // Out of order, with a blank row.
            'early_birds' => [['price' => 1700, 'ends_at' => '2027-03-01T00:00'], ['price' => '', 'ends_at' => ''], ['price' => 1500, 'ends_at' => '2027-02-01T00:00']],
            'late_price' => 2500, 'late_starts_at' => '2027-04-01T00:00',
        ]))->assertSessionHasNoErrors();
        $this->post(route('admin.races.categories.store', $race), $this->categoryDetails());
        $this->assertEqualsCanonicalizing(['pulag-42k', 'pulag-42k-2'], RaceCategory::pluck('slug')->all());

        $category = RaceCategory::firstWhere('slug', 'pulag-42k');
        $this->assertSame(
            [[1500.0, '2027-01-31 16:00'], [1700.0, '2027-02-28 16:00']],
            $category->earlyBirds()->map(fn ($early) => [$early['price'], $early['ends_at']->format('Y-m-d H:i')])->all(),
        );
        $this->assertSame('2027-03-31 16:00', $category->late_starts_at->format('Y-m-d H:i'));
        $this->get(route('admin.races.categories.index', $race))->assertOk()->assertSee('₱1,700.00')->assertSee('Late ₱2,500.00');
        $this->get(route('admin.race-categories.edit', $category))->assertOk()->assertSee('2027-02-01T00:00');

        $this->put(route('admin.race-categories.update', $category), $this->categoryDetails(['name' => 'Renamed']));
        $category->refresh();
        $this->assertSame(['Renamed', 'pulag-42k', null], [$category->name, $category->slug, $category->early_birds]);

        $update = route('admin.race-categories.update', $category);
        $early = fn (...$rows) => ['early_birds' => array_map(fn ($row) => ['price' => $row[0], 'ends_at' => $row[1]], $rows)];
        foreach ([
            ['early_birds.0.ends_at', $early([1500, ''])],
            ['early_birds.0.price', $early(['', '2027-02-01T00:00'])],
            ['early_birds.0.price', $early([2000, '2027-02-01T00:00'])],
            ['early_birds.0.ends_at', $early([1500, '2027-02-01T00:00'], [1600, '2027-02-01T00:00'])],
            ['early_birds', $early([1600, '2027-02-01T00:00'], [1500, '2027-03-01T00:00'])],
            ['late_price', ['late_price' => 2000, 'late_starts_at' => '2027-04-01T00:00']],
            ['late_starts_at', ['late_price' => 2500]],
            ['late_price', ['late_starts_at' => '2027-04-01T00:00']],
            ['late_starts_at', $early([1500, '2027-05-01T00:00']) + ['late_price' => 2500, 'late_starts_at' => '2027-04-01T00:00']],
        ] as [$field, $details]) {
            $this->put($update, $this->categoryDetails($details))->assertSessionHasErrors($field);
        }
    }

    public function test_lists_and_export_filter_by_race_and_start_on_the_latest(): void
    {
        $old = Race::factory()->create(['name' => 'Old Race', 'starts_on' => '2026-11-13']);
        $new = Race::factory()->create(['name' => 'New Race', 'starts_on' => '2027-11-13']);
        foreach ([[$old, 'Oldrunner'], [$new, 'Newrunner']] as [$race, $name]) {
            $category = RaceCategory::factory()->for($race)->create(['name' => $name . ' 21K']);
            $group = RegistrationGroup::create([
                'reference_code' => "GRP-{$name}", 'leader_email' => 'a@example.com', 'organizer_name' => $name, 'organizer_email' => 'a@example.com',
                'participant_count' => 5, 'subtotal' => 1, 'group_discount_percentage' => 5, 'discount_total' => 0, 'total_due' => 1, 'payment_status' => 'pending',
            ]);
            Registration::factory()->for($category)->create(['last_name' => $name, 'registration_group_id' => $group->id]);
        }

        foreach (['admin.registrations.index', 'admin.registration-groups.index'] as $page) {
            $this->get(route($page))->assertOk()->assertSee('Newrunner')->assertDontSee('Oldrunner');
            $this->get(route($page, ['race' => $old->id]))->assertOk()->assertSee('Oldrunner')->assertDontSee('Newrunner');
            $this->get(route($page, ['race' => 'all']))->assertOk()->assertSee('Oldrunner')->assertSee('Newrunner');
        }

        // A link to one group works from any race.
        $this->get(route('admin.registrations.index', ['group' => 'GRP-Oldrunner']))->assertSee('Oldrunner');

        $csv = $this->get(route('admin.registrations.export'))->streamedContent();
        $this->assertStringContainsString('New Race', $csv);
        $this->assertStringNotContainsString('Old Race', $csv);
        $csv = $this->get(route('admin.registrations.export', ['race' => 'all']))->streamedContent();
        $this->assertStringContainsString('Old Race', $csv);

        $this->get(route('admin.discount-codes.create'))->assertOk()->assertSeeInOrder(['All races', 'New Race', 'Old Race', 'Newrunner 21K', 'Oldrunner 21K']);
    }

    public function test_registrations_and_groups_open_inside_their_race(): void
    {
        $old = Race::factory()->create(['name' => 'Old Race', 'starts_on' => '2026-11-13']);
        $new = Race::factory()->create(['name' => 'New Race', 'starts_on' => '2027-11-13']);
        foreach ([[$old, 'Oldrunner'], [$new, 'Newrunner']] as [$race, $name]) {
            $group = RegistrationGroup::create([
                'reference_code' => "GRP-{$name}", 'leader_email' => 'a@example.com', 'organizer_name' => $name, 'organizer_email' => 'a@example.com',
                'participant_count' => 5, 'subtotal' => 1, 'group_discount_percentage' => 5, 'discount_total' => 0, 'total_due' => 1, 'payment_status' => 'pending',
            ]);
            $registrations[] = Registration::factory()->for(RaceCategory::factory()->for($race))->create(['last_name' => $name, 'registration_group_id' => $group->id]);
        }

        $list = route('admin.races.registrations', $old);
        // The race in the address wins over one in the query string.
        foreach ([$list, "{$list}?race={$new->id}", "{$list}?group=GRP-Oldrunner", route('admin.races.registration-groups', $old)] as $url) {
            $this->get($url)->assertOk()->assertSee('Old Race')->assertSee('Oldrunner')
                ->assertDontSee('Newrunner')->assertDontSee('id="race-filter"', false);
        }

        $this->get("{$list}?status=approved")->assertSee(e(route('admin.registrations.export', ['status' => 'approved', 'race' => $old->id])), false);
        $this->get(route('admin.races.show', $old))->assertSee($list);
        $this->get(route('admin.registrations.show', $registrations[0]))->assertSee($list);
        $this->get(route('admin.registration-groups.show', $registrations[0]->group))->assertSee(route('admin.races.registration-groups', $old));
    }

    public function test_the_overview_counts_only_its_own_race(): void
    {
        $race     = Race::factory()->create();
        $category = RaceCategory::factory()->for($race)->create(['name' => 'Ridge 50K', 'max_slots' => 40]);
        $other    = RaceCategory::factory()->for(Race::factory())->create(['name' => 'Elsewhere 5K']);
        foreach (['approved', 'approved', 'payment_submitted', 'rejected'] as $status) {
            Registration::factory()->for($category)->create(['status' => $status, 'price_paid' => 1500]);
        }
        Registration::factory()->for($other)->create(['status' => 'approved', 'price_paid' => 9999]);

        $this->get(route('admin.races.show', $race))->assertOk()
            ->assertViewHas('stats', fn ($stats) => $stats['total'] === 4 && $stats['pending'] === 1
                && $stats['approved'] === 2 && $stats['rejected'] === 1 && (float) $stats['revenue'] === 3000.0)
            ->assertSee('₱3,000')->assertSee('Of 40 in all categories');

        $this->get(route('admin.races.categories.index', $race))->assertOk()
            ->assertSee('Ridge 50K')->assertDontSee('Elsewhere 5K');
    }

    public function test_a_runner_can_only_move_within_their_race(): void
    {
        $race = Race::factory()->create();
        $other = RaceCategory::factory()->for(Race::factory())->create(['name' => 'Elsewhere 5K']);
        $same = RaceCategory::factory()->for($race)->create(['name' => 'Nearby 5K']);
        $registration = Registration::factory()->for(RaceCategory::factory()->for($race))->create();

        $this->get(route('admin.registrations.show', $registration))->assertSee('Nearby 5K')->assertDontSee('Elsewhere 5K');
        $url = route('admin.registrations.changeCategory', $registration);
        $this->patch($url, ['race_category_id' => $other->id, 'amount_added' => 0])->assertSessionHasErrors('race_category_id');
        $this->patch($url, ['race_category_id' => $same->id, 'amount_added' => 0])->assertSessionHasNoErrors();
    }

    public function test_emails_name_the_race(): void
    {
        $race = Race::factory()->create(['name' => 'Pulag Sky Race', 'contact_email' => 'pulag@example.com']);
        $category = RaceCategory::factory()->for($race)->create();
        $this->post(route('registration.group.store', $race), $this->payload($this->participants($category, 5)));
        $registration = Registration::first();

        foreach ([new RegistrationApproved($registration), new RegistrationRejected($registration), new GroupRegistrationSummary(RegistrationGroup::sole())] as $mail) {
            $mail->assertSeeInHtml('Pulag Sky Race')->assertSeeInHtml('mailto:pulag@example.com')->assertDontSeeInHtml('Cordillera');
        }
    }
}
