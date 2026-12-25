<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VolunteerMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VolunteerMembershipTest extends TestCase
{
    use RefreshDatabase;

    private function membership(array $overrides = []): VolunteerMembership
    {
        return VolunteerMembership::create(array_merge([
            'full_name'        => 'Juan Dela Cruz',
            'email'            => 'volunteer@example.com',
            'mobile_number'    => '09171234567',
            'orientation_date' => '2026-10-22',
            'gcash_reference'  => '1234 5678 9012',
        ], $overrides));
    }

    public function test_the_old_fee_page_redirects_to_the_volunteer_page(): void
    {
        $this->get('/programs/volunteer/membership')->assertRedirect('/volunteer');
    }

    public function test_admin_sees_filters_and_exports_memberships(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->membership();
        $this->membership([
            'full_name'        => 'Maria Santos',
            'orientation_date' => '2026-10-17',
            'gcash_reference'  => '9999 8888 7777',
        ]);

        $this->actingAs($admin)
            ->get('/admin/volunteer-memberships')
            ->assertOk()
            ->assertSee('Juan Dela Cruz')
            ->assertSee('Maria Santos');

        $this->actingAs($admin)
            ->get('/admin/volunteer-memberships?orientation_date=2026-10-17')
            ->assertOk()
            ->assertSee('Maria Santos')
            ->assertDontSee('Juan Dela Cruz');

        $response = $this->actingAs($admin)->get('/admin/volunteer-memberships/export');
        $response->assertOk();
        $this->assertStringContainsString('9999 8888 7777', $response->streamedContent());
    }

    public function test_non_admins_cannot_view_memberships(): void
    {
        $this->get('/admin/volunteer-memberships')->assertRedirect('/login');
    }

    public function test_it_is_hidden_from_the_admin_menu(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('All Volunteers')
            ->assertDontSee('Volunteer Memberships');
    }
}
