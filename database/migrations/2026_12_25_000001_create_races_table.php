<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Adds races above race categories. Everything registered before this belongs to
 * The Great Cordillera 100 of 2026, so existing categories are attached to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('races', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('slug')->unique();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('location')->nullable();
            $table->string('contact_email');
            $table->string('logo')->nullable();
            $table->string('status')->default('draft');
            $table->timestamp('registration_opens_at')->nullable();
            $table->timestamp('registration_closes_at')->nullable();
            $table->string('payment_bank')->nullable();
            $table->string('payment_account_name')->nullable();
            $table->string('payment_account_number')->nullable();
            $table->string('payment_qr')->nullable();
            $table->text('waiver')->nullable();
            $table->text('rules')->nullable();
            $table->timestamps();
        });

        Schema::table('race_categories', function (Blueprint $table) {
            $table->foreignUuid('race_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('early_bird_price', 10, 2)->nullable();
            $table->timestamp('early_bird_ends_at')->nullable();
            $table->dropUnique(['slug']);
        });

        if (DB::table('race_categories')->exists()) {
            $id = (string) Str::uuid7();

            DB::table('races')->insert([
                'id'                     => $id,
                'name'                   => 'The Great Cordillera 100 Ultra Trail',
                'slug'                   => 'tgc-100-2026',
                'starts_on'              => '2026-11-13',
                'ends_on'                => '2026-11-15',
                'location'               => 'Baguio City',
                'contact_email'          => 'riconph1@gmail.com',
                'logo'                   => '/tgc-100-reg-logo.png',
                'status'                 => 'closed',
                'payment_bank'           => 'GoTyme Bank',
                'payment_account_name'   => 'Don Antonio Marcelo T. Santillan',
                'payment_account_number' => '0107 7375 4218',
                'payment_qr'             => '/images/payment/gotyme-qr.png',
                'waiver'                 => file_get_contents(database_path('data/tgc-100-2026-waiver.md')),
                'rules'                  => 'Read the full [Rules and Conditions](/rules) of The Great Cordillera 100, including race rules, cutoff times, and disqualification policies.',
                'created_at'             => now(),
                'updated_at'             => now(),
            ]);

            DB::table('race_categories')->update(['race_id' => $id]);
        }

        Schema::table('race_categories', function (Blueprint $table) {
            $table->uuid('race_id')->nullable(false)->change();
            $table->unique(['race_id', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::table('race_categories', function (Blueprint $table) {
            $table->dropUnique(['race_id', 'slug']);
            $table->dropConstrainedForeignId('race_id');
            $table->dropColumn(['early_bird_price', 'early_bird_ends_at']);
            $table->unique('slug');
        });

        Schema::dropIfExists('races');
    }
};
