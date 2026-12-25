<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Used to fill in race forms. Null for accounts made before this: splitting a full name would only be a guess.
        Schema::table('users', function (Blueprint $table) {
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
        });

        // Login looks for lowercase emails. Skips one whose lowercase version is already another account.
        foreach (DB::table('users')->whereRaw('email <> lower(email)')->orderBy('id')->get(['id', 'email']) as $user) {
            $email = mb_strtolower($user->email);

            if (! DB::table('users')->where('email', $email)->exists()) {
                DB::table('users')->where('id', $user->id)->update(['email' => $email]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['first_name', 'last_name']));
    }
};
