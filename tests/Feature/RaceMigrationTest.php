<?php

namespace Tests\Feature;

use App\Models\Race;
use App\Models\Registration;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Races were added to a database that already held the 2026 race. */
class RaceMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Not RefreshDatabase: its transaction would change how SQLite rebuilds tables here.
        $this->artisan('migrate');
    }

    public function test_existing_registrations_move_under_tgc_100_untouched(): void
    {
        $migration = require database_path('migrations/2026_12_25_000001_create_races_table.php');
        $prices = require database_path('migrations/2026_12_25_000003_add_price_periods_to_race_categories.php');
        $registration = Registration::factory()->approved()->create(['bib_number' => 7, 'price_paid' => 1234]);
        $categoryId = $registration->race_category_id;

        $prices->down();
        $migration->down();
        $this->assertSame(1, DB::table('registrations')->count());
        $migration->up();

        // The single early bird becomes the first of the list, and survives a rollback.
        $old = ['early_bird_price' => 900, 'early_bird_ends_at' => '2027-01-10 12:00:00'];
        DB::table('race_categories')->update($old);
        $prices->up();
        $prices->down();
        $this->assertEquals($old, (array) DB::table('race_categories')->select(array_keys($old))->sole());
        $prices->up();
        $early = Race::sole()->raceCategories->sole()->earlyBirds()->sole();
        $this->assertSame([900.0, '2027-01-10 12:00:00'], [$early['price'], $early['ends_at']->toDateTimeString()]);

        $race = Race::sole();
        $this->assertSame(['tgc-100-2026', 'closed'], [$race->slug, $race->status->value]);
        $this->assertStringContainsString('The Great Cordillera 100', $race->waiver);
        $this->assertSame([], $race->missingToOpen());

        $registration->refresh();
        $this->assertSame([$categoryId, 7], [$registration->race_category_id, $registration->bib_number]);
        $this->assertEquals(1234, $registration->price_paid);
        $this->assertTrue($registration->raceCategory->race->is($race));
    }
}
