<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What volunteering at this race earns.
        Schema::table('races', function (Blueprint $table) {
            $table->decimal('credit_hours', 5, 2)->default(6);
            $table->decimal('credit_amount', 10, 2)->default(1500);
            $table->decimal('kit_hours', 5, 2)->default(9);
        });

        Schema::table('race_categories', fn (Blueprint $table) => $table->boolean('free_kit')->default(false));

        // The reward is saved with the hours, so changing a race's settings later leaves it alone.
        Schema::table('race_volunteers', function (Blueprint $table) {
            $table->decimal('hours', 5, 2)->nullable();
            $table->string('reward')->nullable();
            $table->decimal('reward_amount', 10, 2)->nullable();
            $table->foreignId('hours_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('hours_at')->nullable();
            $table->decimal('emailed_hours', 5, 2)->nullable();
        });

        Schema::table('registrations', fn (Blueprint $table) => $table->decimal('credit_amount', 10, 2)->nullable());

        // Which reward paid for which entry. Uses on rejected entries don't count.
        Schema::create('volunteer_credit_uses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('race_volunteer_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('registration_id')->constrained()->cascadeOnDelete();
            $table->string('reward');
            $table->decimal('amount', 10, 2);
            $table->timestamps();
            $table->unique(['race_volunteer_id', 'registration_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('volunteer_credit_uses');
        Schema::table('registrations', fn (Blueprint $table) => $table->dropColumn('credit_amount'));
        Schema::table('race_volunteers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('hours_by');
            $table->dropColumn(['hours', 'reward', 'reward_amount', 'hours_at', 'emailed_hours']);
        });
        Schema::table('race_categories', fn (Blueprint $table) => $table->dropColumn('free_kit'));
        Schema::table('races', fn (Blueprint $table) => $table->dropColumn(['credit_hours', 'credit_amount', 'kit_hours']));
    }
};
