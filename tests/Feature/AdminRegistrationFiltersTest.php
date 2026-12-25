<?php

namespace Tests\Feature;

use App\Models\Race;
use App\Models\RaceCategory;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminRegistrationFiltersTest extends TestCase
{
    use RefreshDatabase;

    private Race $race;
    private RaceCategory $long;
    private RaceCategory $short;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->race  = Race::factory()->create();
        $this->long  = RaceCategory::factory()->for($this->race)->create(['bib_start_number' => 100]);
        $this->short = RaceCategory::factory()->for($this->race)->create(['bib_start_number' => 2100]);
        $this->runner('Ana', 'Reyes', $this->long, ['bib_number' => 13, 'status' => 'approved', 'sex' => 'female']);
        $this->runner('Ana', 'Cruz', $this->short, ['bib_number' => 13, 'status' => 'approved', 'sex' => 'female']);
        $this->runner('Ben', 'Reyes', $this->short, ['email' => 'trail13@example.com', 'sex' => 'male']);
    }

    private function runner(string $first, string $last, RaceCategory $category, array $attributes): void
    {
        Registration::factory()->for($category)->create(['first_name' => $first, 'last_name' => $last, 'email' => strtolower("$first.$last@example.com"), ...$attributes]);
    }

    private function found(array $query): array
    {
        return $this->get(route('admin.races.registrations', [$this->race, ...$query]))->assertOk()
            ->viewData('registrations')->map(fn ($r) => "$r->first_name $r->last_name")->sort()->values()->all();
    }

    public function test_it_finds_runners_by_name_email_and_bib(): void
    {
        $this->assertSame(['Ana Cruz', 'Ana Reyes'], $this->found(['search' => 'ana']));
        $this->assertSame(['Ana Reyes'], $this->found(['search' => 'ana reyes']));
        $this->assertSame(['Ana Reyes'], $this->found(['search' => 'Reyes, Ana']));
        $this->assertSame(['Ben Reyes'], $this->found(['search' => 'trail13@']));
        $this->assertSame(['Ana Cruz', 'Ana Reyes'], $this->found(['search' => '13']));
        $this->assertSame(['Ana Reyes'], $this->found(['search' => '100-013']));
        $this->assertSame([], $this->found(['search' => '99999999999999']));
    }

    public function test_search_and_filters_work_together_and_reach_the_csv(): void
    {
        $query = ['search' => 'reyes', 'sex' => 'female'];
        $this->assertSame(['Ana Reyes'], $this->found($query));

        $csv = $this->get(route('admin.registrations.export', ['race' => $this->race->id, ...$query]))->streamedContent();
        $this->assertSame(1, substr_count($csv, '@example.com'));
        $this->assertStringContainsString('ana.reyes@example.com', $csv);
    }

    public function test_each_tag_removes_only_its_own_filter(): void
    {
        $url = fn (array $query) => e(route('admin.races.registrations', [$this->race, ...$query]));

        $this->get(route('admin.races.registrations', [$this->race, 'search' => 'ana', 'status' => 'approved', 'sex' => 'female']))
            ->assertSee('Status: Approved')
            ->assertSee('Sex: Female')
            ->assertSee('href="' . $url(['search' => 'ana', 'sex' => 'female']) . '"', false)
            ->assertSee('href="' . $url(['status' => 'approved', 'sex' => 'female']) . '"', false);

        $this->get(route('admin.races.registrations', $this->race))->assertDontSee('Clear all');
    }

    public function test_the_all_races_list_keeps_its_race_when_a_tag_is_removed(): void
    {
        $this->get(route('admin.registrations.index', ['race' => 'all', 'category' => $this->long->id]))
            ->assertOk()
            ->assertSee($this->race->name . ': ' . $this->long->name)
            ->assertSee('href="' . route('admin.registrations.index', ['race' => 'all']) . '"', false);
    }
}
