<?php

namespace Database\Factories;

use App\Enums\RaceStatus;
use App\Models\Race;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * An open race with everything filled in.
 *
 * @extends Factory<Race>
 */
class RaceFactory extends Factory
{
    protected $model = Race::class;

    public function definition(): array
    {
        return [
            'name'                   => 'Test Trail Race',
            'slug'                   => 'test-race-' . Str::lower(Str::random(6)),
            'starts_on'              => '2027-05-01',
            'contact_email'          => 'race@example.com',
            'status'                 => RaceStatus::Open,
            'payment_bank'           => 'Test Bank',
            'payment_account_name'   => 'Test Organizer',
            'payment_account_number' => '1234 5678',
            'waiver'                 => 'Test waiver text.',
            'rules'                  => 'Test rules text.',
        ];
    }

    public function draft(): static
    {
        return $this->state(['status' => RaceStatus::Draft]);
    }

    public function closed(): static
    {
        return $this->state(['status' => RaceStatus::Closed]);
    }
}
