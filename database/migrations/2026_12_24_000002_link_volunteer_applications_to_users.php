<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('volunteer_applications', function (Blueprint $table) {
            // Null on applications sent before volunteers had accounts.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->default('received')->index();
            $table->text('motivation')->nullable();
            $table->text('contribution')->nullable();
            $table->string('heard_from')->nullable();
            $table->string('placement_notes')->nullable();

            // Replaced by volunteer_application_role. Kept for older applications.
            $table->string('preferred_role')->nullable()->change();
        });

        Schema::create('volunteer_application_role', function (Blueprint $table) {
            $table->foreignUuid('volunteer_application_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('volunteer_role_id')->constrained()->restrictOnDelete();
            $table->primary(['volunteer_application_id', 'volunteer_role_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('volunteer_application_role');

        // preferred_role stays nullable: newer applications have no value to put back.
        Schema::table('volunteer_applications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropIndex(['status']);
            $table->dropColumn(['status', 'motivation', 'contribution', 'heard_from', 'placement_notes']);
        });
    }
};
