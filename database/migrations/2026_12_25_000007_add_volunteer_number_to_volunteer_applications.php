<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('volunteer_applications', function (Blueprint $table) {
            // Shown as RV-0001. Given on approval and kept for good.
            $table->unsignedInteger('volunteer_number')->nullable()->unique();
        });

        // Everyone already approved, first approved first.
        DB::table('volunteer_applications')->where('status', 'approved')
            ->orderByRaw('coalesce(reviewed_at, created_at)')->orderBy('created_at')->orderBy('id')->pluck('id')
            ->each(fn ($id, $index) => DB::table('volunteer_applications')->where('id', $id)->update(['volunteer_number' => $index + 1]));
    }

    public function down(): void
    {
        Schema::table('volunteer_applications', function (Blueprint $table) {
            $table->dropUnique(['volunteer_number']);
            $table->dropColumn('volunteer_number');
        });
    }
};
