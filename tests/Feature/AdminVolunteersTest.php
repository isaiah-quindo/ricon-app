<?php

namespace Tests\Feature;

use App\Enums\VolunteerApplicationStatus as Status;
use App\Models\User;
use App\Models\VolunteerApplication;
use App\Models\VolunteerRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminVolunteersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
    }

    private function applicant(string $name, Status $status = Status::Approved, array $attributes = [], ?string $role = 'Sweepers'): VolunteerApplication
    {
        $application = new VolunteerApplication([
            'full_name' => $name, 'email' => str($name)->slug() . '@example.com', 'mobile_number' => '09171234567', 'city_province' => 'Baguio City',
            'shirt_size' => 'M', 'running_experience' => ['Trail Runner'], 'years_running' => '3–5 years', 'motivation' => 'Soup.', ...$attributes,
        ]);
        $application->forceFill(['status' => $status, 'reviewed_at' => $status === Status::Received ? null : '2026-12-20 17:00:00'])->save();
        if ($role) {
            $application->preferredRoles()->attach(VolunteerRole::where('name', $role)->sole());
        }

        return $application;
    }

    private function names(array $query = []): array
    {
        return $this->get(route('admin.volunteers.index', $query))->assertOk()->viewData('volunteers')->pluck('full_name')->all();
    }

    public function test_only_approved_people_are_listed_by_name(): void
    {
        $this->get(route('admin.volunteers.index'))->assertSee('No volunteers yet');

        $this->applicant('Zoe Cruz');
        $this->applicant('Ana Reyes');
        $this->applicant('Waiting Person', Status::Received);
        $this->applicant('Declined Person', Status::Declined);

        $this->assertSame(['Ana Reyes', 'Zoe Cruz'], $this->names());
    }

    public function test_approving_adds_them_and_reopening_takes_them_off(): void
    {
        $application = $this->applicant('Ana Reyes', Status::Received);

        $this->post(route('admin.volunteer-applications.approve', $application));
        $this->assertSame(['Ana Reyes'], $this->names());

        $this->post(route('admin.volunteer-applications.reopen', $application));
        $this->assertSame([], $this->names());
    }

    public function test_it_filters_by_search_role_and_shirt_size(): void
    {
        $other = VolunteerRole::where('name', '!=', 'Sweepers')->first()->name;
        $this->applicant('Ana Reyes', attributes: ['mobile_number' => '09990001111']);
        $this->applicant('Ben Cruz', attributes: ['shirt_size' => 'XL'], role: $other);
        $this->applicant('Old Form', attributes: ['preferred_role' => 'Sweepers'], role: null);
        $this->applicant('Ana Waiting', Status::Received);

        $this->assertSame(['Ana Reyes'], $this->names(['search' => 'ana']));
        $this->assertSame(['Ana Reyes'], $this->names(['search' => '0999000']));
        $this->assertSame(['Ana Reyes', 'Old Form'], $this->names(['role' => 'Sweepers']));
        $this->assertSame(['Ben Cruz'], $this->names(['shirt_size' => 'XL']));
        $this->get(route('admin.volunteers.index', ['search' => 'nobody']))->assertSee('No volunteers match');
    }

    public function test_the_csv_follows_the_filters(): void
    {
        $this->applicant('Ana Reyes');
        $this->applicant('Ben Cruz', attributes: ['shirt_size' => 'XL']);
        $this->applicant('Waiting Person', Status::Received);

        $csv = $this->get(route('admin.volunteers.export', ['shirt_size' => 'M']))->assertOk()->streamedContent();

        $this->assertCount(2, explode("\n", trim($csv)));
        $this->assertStringContainsString('"Ana Reyes",09171234567,ana-reyes@example.com,"Baguio City",M,Sweepers,2026-12-21', $csv);
    }

    public function test_the_application_links_back_to_where_you_came_from(): void
    {
        $application = $this->applicant('Ana Reyes');

        $this->get(route('admin.volunteer-applications.show', [$application, 'from' => 'volunteers']))->assertSee('Back to Volunteers');
        $this->get(route('admin.volunteer-applications.show', $application))->assertSee('Back to Volunteer Applications');
    }

    public function test_volunteers_cannot_see_the_list(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'volunteer']));

        foreach (['admin.volunteers.index', 'admin.volunteers.export'] as $page) {
            $this->assertNotSame(200, $this->get(route($page))->getStatusCode());
        }
    }
}
