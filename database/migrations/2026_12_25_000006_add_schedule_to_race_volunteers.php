<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('race_volunteers', function (Blueprint $table) {
            // The times an admin confirmed, out of the availability they gave. Text, not json, so the two can be compared.
            $table->text('schedule')->nullable();
            $table->text('emailed_schedule')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('race_volunteers', fn (Blueprint $table) => $table->dropColumn(['schedule', 'emailed_schedule']));
    }
};
