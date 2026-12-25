<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('addons') && ! Schema::hasColumn('addons', 'image')) {
            Schema::table('addons', function (Blueprint $table) {
                $table->string('image', 255)->nullable()->after('icon');
            });

            $canonicalImages = [
                'camel-ride' => 'addon-camel-ride-dubai-desert-running-caravan-sunset.webp',
                'falcon-photo' => 'addon-falcon-photo-dubai-desert-safari-camp-falconer.webp',
                'sandboarding' => 'addon-sandboarding-dubai-desert-boards-on-red-dune.webp',
                'dubai-frame' => 'addon-dubai-frame-entry-zabeel-park-panoramic-view.webp',
                'burj-khalifa-124' => 'addon-burj-khalifa-observation-deck-night-view-fountains.webp',
                'burj-khalifa-148' => 'addon-burj-khalifa-observation-deck-fountain-lake-promenade.webp',
                'louvre-abu-dhabi' => 'abu-dhabi-city-tour-louvre-abu-dhabi-floating-dome.webp',
                'quad-biking' => 'desert-safari-quad-biking-dubai-atv-rider-safety-flag.webp',
                'dune-buggy' => 'dune-buggy-rental-dubai-polaris-rzr-convoy-red-dunes.webp',
            ];

            foreach ($canonicalImages as $slug => $image) {
                DB::table('addons')
                    ->where('slug', $slug)
                    ->whereNull('image')
                    ->update(['image' => $image]);
            }
        }

        if (Schema::hasTable('bookings') && ! Schema::hasColumn('bookings', 'idempotency_key')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->string('idempotency_key', 64)->nullable()->after('reference')->index('bookings_idempotency_key_idx');
            });
        }

        if (Schema::hasTable('audit_issue_events')) {
            try {
                Schema::table('audit_issue_events', function (Blueprint $table) {
                    $table->index('created_at', 'audit_issue_events_created_at_idx');
                });
            } catch (Throwable) {
                // Index already exists
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('audit_issue_events')) {
            try {
                Schema::table('audit_issue_events', function (Blueprint $table) {
                    $table->dropIndex('audit_issue_events_created_at_idx');
                });
            } catch (Throwable) {
            }
        }

        if (Schema::hasTable('bookings') && Schema::hasColumn('bookings', 'idempotency_key')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->dropIndex('bookings_idempotency_key_idx');
                $table->dropColumn('idempotency_key');
            });
        }

        if (Schema::hasTable('addons') && Schema::hasColumn('addons', 'image')) {
            Schema::table('addons', function (Blueprint $table) {
                $table->dropColumn('image');
            });
        }
    }
};
