<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Several early bird prices instead of one, plus a late registration fee. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('race_categories', function (Blueprint $table) {
            $table->json('early_birds')->nullable();
            $table->decimal('late_price', 10, 2)->nullable();
            $table->timestamp('late_starts_at')->nullable();
        });

        DB::table('race_categories')->whereNotNull('early_bird_price')->whereNotNull('early_bird_ends_at')->get()
            ->each(fn ($category) => DB::table('race_categories')->where('id', $category->id)->update([
                'early_birds' => json_encode([[
                    'price'   => (float) $category->early_bird_price,
                    'ends_at' => Carbon::parse($category->early_bird_ends_at, 'UTC')->toIso8601String(),
                ]]),
            ]));

        Schema::table('race_categories', function (Blueprint $table) {
            $table->dropColumn(['early_bird_price', 'early_bird_ends_at']);
        });
    }

    /** The old columns hold one early bird, so only the first is kept. */
    public function down(): void
    {
        Schema::table('race_categories', function (Blueprint $table) {
            $table->decimal('early_bird_price', 10, 2)->nullable();
            $table->timestamp('early_bird_ends_at')->nullable();
        });

        DB::table('race_categories')->whereNotNull('early_birds')->get()->each(function ($category) {
            if ($first = json_decode($category->early_birds, true)[0] ?? null) {
                DB::table('race_categories')->where('id', $category->id)->update([
                    'early_bird_price'   => $first['price'],
                    'early_bird_ends_at' => Carbon::parse($first['ends_at'])->utc()->toDateTimeString(),
                ]);
            }
        });

        Schema::table('race_categories', function (Blueprint $table) {
            $table->dropColumn(['early_birds', 'late_price', 'late_starts_at']);
        });
    }
};
