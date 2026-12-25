<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('customer_match_suppressions')) {
            Schema::create('customer_match_suppressions', function (Blueprint $table) {
                $table->id();
                $table->string('identifier_type', 16)->index(); // email | phone
                $table->char('identifier_hash', 64)->unique();
                $table->string('identifier_masked', 120);
                $table->string('reason', 255)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('customer_match_exports')) {
            Schema::create('customer_match_exports', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('exported_by')->nullable();
                $table->string('exported_by_name', 120)->nullable();
                $table->string('export_format', 16)->default('plain'); // plain | sha256
                $table->string('column_template', 32)->default('email_phone'); // email_phone | full_6col | email_only | phone_only
                $table->json('filters_json')->nullable();
                $table->unsignedInteger('raw_records_scanned')->default(0);
                $table->unsignedInteger('duplicates_merged')->default(0);
                $table->unsignedInteger('excluded_count')->default(0);
                $table->unsignedInteger('exported_count')->default(0);
                $table->unsignedInteger('email_count')->default(0);
                $table->unsignedInteger('phone_count')->default(0);
                $table->unsignedInteger('both_count')->default(0);
                $table->string('filename', 255);
                $table->timestamp('created_at')->useCurrent()->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_match_exports');
        Schema::dropIfExists('customer_match_suppressions');
    }
};
