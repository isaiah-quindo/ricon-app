<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\PaymentProof;
use App\Models\Race;
use App\Models\RaceCategory;
use App\Models\Registration;
use App\Models\RegistrationGroup;
use App\Models\User;
use App\Models\VolunteerApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->travelTo('2027-01-15 04:00:00'); // noon in Manila
    }

    private function dashboard(array $query = [])
    {
        return $this->get(route('admin.dashboard', $query))->assertOk();
    }

    private function order(array $attributes): Order
    {
        $order = new Order;
        $order->forceFill(['full_name' => 'Buyer', 'email' => 'b@example.com', 'mobile_number' => '0917', 'subtotal' => 500, 'shipping_fee' => 100, 'total' => 600, ...$attributes])->save();

        return $order;
    }

    private function paid(RaceCategory $category, float $price, string $verifiedAt, string $status = 'approved'): void
    {
        $registration = Registration::factory()->for($category)->create(['status' => $status, 'price_paid' => $price]);
        PaymentProof::where('registration_id', $registration->id)->delete();
        PaymentProof::create(['registration_id' => $registration->id, 'image_path' => 'x.jpg', 'status' => 'verified', 'verified_at' => $verifiedAt]);
    }

    public function test_it_says_when_nothing_is_waiting(): void
    {
        $this->dashboard()->assertSee('all caught up')->assertSee('No open races');
    }

    public function test_each_count_matches_the_list_it_links_to(): void
    {
        // Two races: waiting work shows up whichever race it belongs to.
        foreach (Race::factory()->count(2)->create() as $race) {
            $category = RaceCategory::factory()->for($race)->create();
            Registration::factory()->for($category)->create(['status' => 'payment_submitted']);
            Registration::factory()->for($category)->create(['status' => 'approved']);
        }
        RegistrationGroup::factory()->create(['participant_count' => 5, 'payment_status' => 'pending']);
        RegistrationGroup::factory()->create(['participant_count' => 5, 'payment_status' => 'verified']);
        RegistrationGroup::factory()->partyOfOne()->create(['payment_status' => 'pending']);
        $this->order(['status' => 'payment_submitted']);
        $this->order(['status' => 'confirmed']);
        $volunteer = new VolunteerApplication([
            'full_name' => 'Joanna', 'email' => 'j@example.com', 'mobile_number' => '0917', 'city_province' => 'Baguio',
            'shirt_size' => 'M', 'running_experience' => ['Trail Runner'], 'years_running' => '3–5 years', 'motivation' => 'Soup.',
        ]);
        $volunteer->user()->associate(User::factory()->create(['role' => 'volunteer']));
        $volunteer->save();

        $response = $this->dashboard()->assertDontSee('all caught up');
        $this->assertSame(['registrations' => 2, 'groups' => 1, 'orders' => 1, 'volunteers' => 1], $response->viewData('waiting'));

        foreach ([
            [route('admin.registrations.index', ['race' => 'all', 'status' => 'payment_submitted']), 'registrations', 2],
            [route('admin.registration-groups.index', ['race' => 'all', 'payment_status' => 'pending']), 'groups', 1],
            [route('admin.orders.index', ['status' => 'payment_submitted']), 'orders', 1],
            [route('admin.volunteer-applications.index', ['status' => 'received']), 'applications', 1],
        ] as [$url, $list, $count]) {
            $response->assertSee($url);
            $this->assertSame($count, $this->get($url)->assertOk()->viewData($list)->total());
        }
    }

    public function test_it_lists_only_open_races_with_their_own_numbers(): void
    {
        $open = Race::factory()->create(['name' => 'Open Race', 'starts_on' => '2027-05-01']);
        Race::factory()->draft()->create(['name' => 'Draft Race']);
        Race::factory()->closed()->create(['name' => 'Closed Race']);
        $category = RaceCategory::factory()->for($open)->create(['max_slots' => 40]);
        foreach (['approved', 'approved', 'payment_submitted', 'rejected'] as $status) {
            Registration::factory()->for($category)->create(['status' => $status, 'price_paid' => 1500]);
        }

        $this->dashboard()
            ->assertSeeInOrder(['Open Race', '3 of 40', '₱3,000'])
            ->assertDontSee('Draft Race')
            ->assertDontSee('Closed Race');
    }

    public function test_revenue_keeps_entries_and_shop_apart_and_uses_philippine_days(): void
    {
        $first  = RaceCategory::factory()->for(Race::factory())->create();
        $second = RaceCategory::factory()->for(Race::factory())->create();
        $this->paid($first, 1000, '2027-01-14 15:59:00');  // Jan 14, 11:59 PM in Manila
        $this->paid($second, 2000, '2027-01-14 16:00:00'); // Jan 15, midnight in Manila
        $this->paid($first, 5000, '2027-01-14 16:00:00', 'rejected');
        $this->paid($first, 700, '2026-12-25 04:00:00');   // only within 30 days
        $this->order(['status' => 'shipped', 'payment_verified_at' => '2027-01-15 01:00:00']);
        $this->order(['status' => 'cancelled', 'payment_verified_at' => '2027-01-15 01:00:00']);

        $week = $this->dashboard()->viewData('revenue');
        $this->assertCount(7, $week);
        $this->assertSame(['date' => 'Jan 14', 'entries' => 1000.0, 'shop' => 0.0], $week[5]);
        $this->assertSame(['date' => 'Jan 15', 'entries' => 2000.0, 'shop' => 600.0], $week[6]);

        $month = $this->dashboard(['range' => 30])->viewData('revenue');
        $this->assertCount(30, $month);
        $this->assertSame(3700.0, $month->sum('entries'));
    }
}
