<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    // The roles the volunteer page already listed: name, category, description.
    private const ROLES = [
        ['Aid Station Crew', 'course', 'Prepare and manage aid stations, assist runners, and help maintain station operations.'],
        ['Trail Workers', 'course', 'Prepare, maintain, and improve race trails before, during, and after the event, including clearing footing and helping with trail development.'],
        ['Course Marshal', 'course', 'Guide runners, monitor course sections, and help ensure runners stay on the designated route.'],
        ['Sweepers', 'course', 'Stay at the back of the field to monitor the last runners, ensure no one is left behind, and report course conditions and hazards.'],
        ['Forerunner', 'course', 'Checks and prepares the course before runners arrive, verifying course markings and hazards, and reporting issues to the organizer.'],
        ['Course Tagging', 'course', 'Ribbon-tagging, reflectors, ground flags, arrow signs, and caution tape along the route.'],
        ['Race Base Operations', 'ops', 'Assist with registration, gear check, baggage counter, logistics, and general race-day activities.'],
        ['Drop-Bag Coordinator', 'ops', "Help manage and transport runners' drop bags to and from designated aid stations."],
        ['Logistics & Setup/Teardown Crew', 'ops', 'Help with event setup, equipment movement, signage, barriers, and venue preparation.'],
        ['Traffic & Parking Marshal', 'ops', 'Manage vehicle movement around the race venue and aid stations, directing traffic and keeping access routes clear.'],
        ['Driver', 'ops', 'Transport runners, staff, and supplies between key locations, and assist with runner withdrawals.'],
        ['Other Event Roles', 'ops', 'Additional opportunities may be available depending on the needs of each race.'],
        ['Medical Doctor', 'medical', 'Provide on-site medical care, assessing conditions like dehydration, injuries, and fatigue, and making treatment or withdrawal decisions.'],
        ['First Aid Responder', 'medical', 'Deliver immediate care for minor injuries, stabilize runners, and escalate serious cases to medical teams.'],
        ['Safety & Medical Support', 'medical', 'Assist designated safety and medical teams within your assigned responsibilities.'],
        ['Base Camp Communications Team', 'media', 'Support race communications, progress tracking, radio coordination, and announcements throughout race day.'],
        ['Photographers', 'media', 'Help capture runners, stories, and the atmosphere of the race.'],
        ['Emcee/Host', 'media', 'Lead event communications at the start/finish area, guiding the program and keeping runners and spectators informed.'],
        ['Finish Line Team', 'finish', 'Assist with runner arrivals, medals, timing coordination, and welcoming runners at the finish.'],
    ];

    public function up(): void
    {
        Schema::create('volunteer_roles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name')->unique();
            $table->string('category');
            $table->text('description');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Inserted here, not in a seeder, so production gets them on deploy.
        foreach (self::ROLES as $i => [$name, $category, $description]) {
            DB::table('volunteer_roles')->insert([
                'id'          => (string) Str::uuid7(),
                'name'        => $name,
                'category'    => $category,
                'description' => $description,
                'sort_order'  => $i + 1,
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('volunteer_roles');
    }
};
