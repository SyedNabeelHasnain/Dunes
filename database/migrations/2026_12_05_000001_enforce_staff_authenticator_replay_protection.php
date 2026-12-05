<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'two_factor_last_used_step')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unsignedBigInteger('two_factor_last_used_step')->nullable();
            });
        }

        // Existing remember cookies were issued before the second factor was enforced.
        DB::table('users')
            ->whereNotNull('two_factor_secret')
            ->where('two_factor_secret', '!=', '')
            ->whereNotNull('two_factor_confirmed_at')
            ->update(['remember_token' => null]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'two_factor_last_used_step')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('two_factor_last_used_step');
            });
        }
    }
};
