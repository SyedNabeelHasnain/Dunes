<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL and MariaDB commit DDL separately. Check each step so the
        // migration can resume if a previous run stopped partway through.
        if (! Schema::hasColumn('privacy_consents', 'marketing_receipt_hash')) {
            Schema::table('privacy_consents', function (Blueprint $table) {
                $table->string('marketing_receipt_hash', 64)->nullable();
            });
        }

        if (! Schema::hasIndex('privacy_consents', 'privacy_marketing_receipt_lookup')) {
            Schema::table('privacy_consents', function (Blueprint $table) {
                $table->index(['marketing_receipt_hash', 'id'], 'privacy_marketing_receipt_lookup');
            });
        }

        if (! Schema::hasColumn('booking_payments', 'marketing_consent_record_id')) {
            Schema::table('booking_payments', function (Blueprint $table) {
                $table->foreignId('marketing_consent_record_id')->nullable();
            });
        }

        if (! Schema::hasForeignKey('booking_payments', ['marketing_consent_record_id'])) {
            Schema::table('booking_payments', function (Blueprint $table) {
                $table->foreign('marketing_consent_record_id')->references('id')->on('privacy_consents')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('booking_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('marketing_consent_record_id');
        });

        Schema::table('privacy_consents', function (Blueprint $table) {
            $table->dropIndex('privacy_marketing_receipt_lookup');
            $table->dropColumn('marketing_receipt_hash');
        });
    }
};
