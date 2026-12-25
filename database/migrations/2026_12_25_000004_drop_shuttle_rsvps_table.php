<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/** The shuttle RSVP feature was removed. Its rows can't be restored by a rollback. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('shuttle_rsvps');
    }

    public function down(): void
    {
        (require __DIR__ . '/2026_09_26_000001_create_shuttle_rsvps_table.php')->up();
    }
};
