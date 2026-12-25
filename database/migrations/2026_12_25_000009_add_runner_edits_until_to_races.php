<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The last day runners can edit their own details. Null means Race::RUNNER_EDIT_DAYS before the start.
        Schema::table('races', fn (Blueprint $table) => $table->date('runner_edits_until')->nullable());
    }

    public function down(): void
    {
        Schema::table('races', fn (Blueprint $table) => $table->dropColumn('runner_edits_until'));
    }
};
