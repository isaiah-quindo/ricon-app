<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('races', function (Blueprint $table) {
            // Separate from status: volunteers are still needed after registration closes.
            $table->boolean('volunteers_open')->default(false);
            $table->date('volunteers_from')->nullable();
            $table->date('volunteers_until')->nullable();
        });

        // The roles a race needs, and how many people for each.
        Schema::create('race_volunteer_roles', function (Blueprint $table) {
            $table->foreignUuid('race_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('volunteer_role_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('needed');
            $table->primary(['race_id', 'volunteer_role_id']);
        });

        // One person helping at one race.
        Schema::create('race_volunteers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('race_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('volunteer_application_id')->constrained()->cascadeOnDelete();
            $table->string('status')->default('offered')->index();
            $table->json('availability')->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignUuid('volunteer_role_id')->nullable()->constrained()->restrictOnDelete();
            // What the last email told them. Volunteers only see this, never unsent changes.
            $table->string('emailed_status')->nullable();
            $table->foreignUuid('emailed_role_id')->nullable()->constrained('volunteer_roles')->nullOnDelete();
            $table->timestamp('emailed_at')->nullable();
            $table->timestamps();
            $table->unique(['race_id', 'volunteer_application_id']);
        });

        Schema::create('race_volunteer_preferences', function (Blueprint $table) {
            $table->foreignUuid('race_volunteer_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('volunteer_role_id')->constrained()->restrictOnDelete();
            $table->primary(['race_volunteer_id', 'volunteer_role_id']);
        });

        // Who already got the "we need volunteers" email, so nobody gets it twice.
        Schema::create('race_volunteer_invites', function (Blueprint $table) {
            $table->foreignUuid('race_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('volunteer_application_id')->constrained()->cascadeOnDelete();
            $table->timestamp('sent_at');
            $table->primary(['race_id', 'volunteer_application_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('race_volunteer_invites');
        Schema::dropIfExists('race_volunteer_preferences');
        Schema::dropIfExists('race_volunteers');
        Schema::dropIfExists('race_volunteer_roles');
        Schema::table('races', fn (Blueprint $table) => $table->dropColumn(['volunteers_open', 'volunteers_from', 'volunteers_until']));
    }
};
