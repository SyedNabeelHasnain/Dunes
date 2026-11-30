<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('auto_blog_keywords')) {
            Schema::create('auto_blog_keywords', function (Blueprint $table) {
                $table->id();
                $table->string('keyword', 180)->unique();
                $table->string('cluster', 60)->default('desert_safari')->index();
                $table->string('target_tour_slug', 160)->nullable();
                $table->unsignedTinyInteger('priority_weight')->default(5);
                $table->unsignedInteger('usage_count')->default(0);
                $table->timestamp('last_used_at')->nullable()->index();
                $table->boolean('is_active')->default(true)->index();
                $table->string('notes', 255)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('auto_blog_trend_snapshots')) {
            Schema::create('auto_blog_trend_snapshots', function (Blueprint $table) {
                $table->id();
                $table->date('trend_date')->index();
                $table->string('geo', 10)->default('AE');
                $table->string('source_feed', 40)->default('google_trends_ae')->index();
                $table->unsignedSmallInteger('rank_position')->default(1);
                $table->string('keyword', 200);
                $table->string('normalized_key', 150)->index();
                $table->string('approx_traffic', 40)->nullable();
                $table->unsignedInteger('traffic_numeric')->default(0);
                $table->json('news_context_json')->nullable();
                $table->string('safety_status', 25)->default('safe')->index();
                $table->unsignedTinyInteger('bridge_score')->nullable();
                $table->string('bridge_angle', 300)->nullable();
                $table->boolean('is_pinned')->default(false)->index();
                $table->unsignedBigInteger('used_in_run_id')->nullable()->index();
                $table->timestamp('used_at')->nullable()->index();
                $table->timestamps();

                $table->unique(['trend_date', 'source_feed', 'normalized_key'], 'ab_trend_unique_day_feed_key');
            });
        }

        if (! Schema::hasTable('auto_blog_runs')) {
            Schema::create('auto_blog_runs', function (Blueprint $table) {
                $table->id();
                $table->string('run_uuid', 40)->unique();
                $table->string('trigger_type', 20)->default('manual')->index(); // manual, scheduled, dry_run
                $table->unsignedBigInteger('triggered_by')->nullable();
                $table->string('status', 30)->default('queued')->index(); // queued, running, awaiting_approval, published, dry_run_completed, failed, aborted
                $table->string('current_stage', 40)->default('fetching_trends')->index();
                $table->unsignedTinyInteger('attempts_count')->default(0);
                $table->unsignedTinyInteger('max_attempts')->default(4);
                $table->json('selected_trends_json')->nullable();
                $table->json('selected_niche_keywords_json')->nullable();
                $table->json('chosen_topic_json')->nullable();
                $table->longText('draft_payload_json')->nullable();
                $table->json('quality_report_json')->nullable();
                $table->json('uniqueness_report_json')->nullable();
                $table->json('media_report_json')->nullable();
                $table->json('translation_report_json')->nullable();
                $table->json('verification_report_json')->nullable();
                $table->unsignedBigInteger('blog_post_id')->nullable()->index();
                $table->string('llm_provider', 40)->nullable();
                $table->string('llm_model', 80)->nullable();
                $table->unsignedInteger('prompt_tokens')->default(0);
                $table->unsignedInteger('completion_tokens')->default(0);
                $table->decimal('estimated_cost_usd', 9, 5)->default(0);
                $table->text('error_message')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('auto_blog_run_steps')) {
            Schema::create('auto_blog_run_steps', function (Blueprint $table) {
                $table->id();
                $table->foreignId('run_id')->constrained('auto_blog_runs')->cascadeOnDelete();
                $table->string('stage_key', 40)->index();
                $table->unsignedTinyInteger('attempt_number')->default(1);
                $table->string('status', 20)->default('passed'); // passed, failed, retried, skipped
                $table->unsignedInteger('duration_ms')->default(0);
                $table->unsignedTinyInteger('score')->nullable();
                $table->string('summary', 320)->nullable();
                $table->json('details_json')->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }

        $this->seedInitialNicheKeywords();
    }

    protected function seedInitialNicheKeywords(): void
    {
        if (! Schema::hasTable('auto_blog_keywords') || DB::table('auto_blog_keywords')->count() > 0) {
            return;
        }

        $now = now();
        $rows = [
            // Desert Safari
            ['keyword' => 'Lahbab Red Dunes desert safari Dubai', 'cluster' => 'desert_safari', 'target_tour_slug' => 'evening-desert-safari-dubai', 'priority_weight' => 9],
            ['keyword' => 'evening desert safari Dubai BBQ dinner', 'cluster' => 'desert_safari', 'target_tour_slug' => 'evening-desert-safari-dubai', 'priority_weight' => 9],
            ['keyword' => 'private 4x4 desert safari Dubai for families', 'cluster' => 'desert_safari', 'target_tour_slug' => 'evening-desert-safari-dubai', 'priority_weight' => 8],
            ['keyword' => 'VIP majlis desert camp experience Dubai', 'cluster' => 'desert_safari', 'target_tour_slug' => 'evening-desert-safari-dubai', 'priority_weight' => 8],
            ['keyword' => 'sunrise morning desert safari Dubai', 'cluster' => 'desert_safari', 'target_tour_slug' => 'morning-desert-safari-dubai', 'priority_weight' => 8],
            ['keyword' => 'camel trekking and falcon photography Dubai', 'cluster' => 'desert_safari', 'target_tour_slug' => 'evening-desert-safari-dubai', 'priority_weight' => 7],
            ['keyword' => 'sandboarding in Dubai red sand dunes', 'cluster' => 'desert_safari', 'target_tour_slug' => 'morning-desert-safari-dubai', 'priority_weight' => 7],
            ['keyword' => 'desert safari Dubai without dune bashing', 'cluster' => 'desert_safari', 'target_tour_slug' => 'evening-desert-safari-dubai', 'priority_weight' => 8],
            ['keyword' => 'overnight Bedouin desert camping stargazing Dubai', 'cluster' => 'desert_safari', 'target_tour_slug' => 'overnight-desert-safari-dubai', 'priority_weight' => 8],
            ['keyword' => 'winter desert safari packing guide Dubai', 'cluster' => 'desert_safari', 'target_tour_slug' => 'evening-desert-safari-dubai', 'priority_weight' => 7],
            ['keyword' => 'Bedouin hospitality Arabic coffee and dates Dubai', 'cluster' => 'desert_safari', 'target_tour_slug' => 'evening-desert-safari-dubai', 'priority_weight' => 6],
            ['keyword' => 'Tanoura dance and fire show desert camp Dubai', 'cluster' => 'desert_safari', 'target_tour_slug' => 'evening-desert-safari-dubai', 'priority_weight' => 6],

            // Quad Bike & Dune Buggy
            ['keyword' => 'Can-Am Maverick X3 dune buggy rental Dubai', 'cluster' => 'quad_buggy', 'target_tour_slug' => 'dune-buggy-rental-dubai', 'priority_weight' => 9],
            ['keyword' => 'self-drive quad biking Lahbab dunes Dubai', 'cluster' => 'quad_buggy', 'target_tour_slug' => 'desert-safari-quad-biking-dubai', 'priority_weight' => 9],
            ['keyword' => '4-seater family dune buggy tour Dubai', 'cluster' => 'quad_buggy', 'target_tour_slug' => 'dune-buggy-rental-dubai', 'priority_weight' => 8],
            ['keyword' => 'Polaris RZR off-road desert adventure Dubai', 'cluster' => 'quad_buggy', 'target_tour_slug' => 'dune-buggy-rental-dubai', 'priority_weight' => 7],
            ['keyword' => 'quad bike safety gear and age rules Dubai', 'cluster' => 'quad_buggy', 'target_tour_slug' => 'desert-safari-quad-biking-dubai', 'priority_weight' => 7],
            ['keyword' => 'sunrise dune buggy ride Dubai', 'cluster' => 'quad_buggy', 'target_tour_slug' => 'dune-buggy-rental-dubai', 'priority_weight' => 8],

            // City Tours & Sightseeing
            ['keyword' => 'Old Dubai Al Fahidi and Gold Souk guided tour', 'cluster' => 'city_tours', 'target_tour_slug' => 'dubai-city-tour', 'priority_weight' => 8],
            ['keyword' => 'Dubai Creek traditional Abra boat crossing', 'cluster' => 'city_tours', 'target_tour_slug' => 'dubai-city-tour', 'priority_weight' => 7],
            ['keyword' => 'half-day Dubai city sightseeing itinerary', 'cluster' => 'city_tours', 'target_tour_slug' => 'dubai-city-tour', 'priority_weight' => 8],
            ['keyword' => 'Palm Jumeirah and Burj Al Arab photo stops', 'cluster' => 'city_tours', 'target_tour_slug' => 'dubai-city-tour', 'priority_weight' => 7],
            ['keyword' => 'private chauffeur city tour Dubai layover', 'cluster' => 'city_tours', 'target_tour_slug' => 'dubai-city-tour', 'priority_weight' => 8],
            ['keyword' => 'Dubai Frame and Museum of the Future route', 'cluster' => 'city_tours', 'target_tour_slug' => 'dubai-city-tour', 'priority_weight' => 7],

            // Abu Dhabi Day Trips
            ['keyword' => 'Abu Dhabi full-day trip from Dubai', 'cluster' => 'abu_dhabi', 'target_tour_slug' => 'abu-dhabi-city-tour', 'priority_weight' => 9],
            ['keyword' => 'Sheikh Zayed Grand Mosque visitor tips', 'cluster' => 'abu_dhabi', 'target_tour_slug' => 'abu-dhabi-city-tour', 'priority_weight' => 9],
            ['keyword' => 'Louvre Abu Dhabi and Saadiyat Island excursion', 'cluster' => 'abu_dhabi', 'target_tour_slug' => 'abu-dhabi-city-tour', 'priority_weight' => 7],
            ['keyword' => 'Qasr Al Watan and Emirates Palace Abu Dhabi tour', 'cluster' => 'abu_dhabi', 'target_tour_slug' => 'abu-dhabi-city-tour', 'priority_weight' => 7],
            ['keyword' => 'Yas Island Ferrari World day trip from Dubai', 'cluster' => 'abu_dhabi', 'target_tour_slug' => 'abu-dhabi-city-tour', 'priority_weight' => 7],
            ['keyword' => 'Abu Dhabi Corniche and Heritage Village guide', 'cluster' => 'abu_dhabi', 'target_tour_slug' => 'abu-dhabi-city-tour', 'priority_weight' => 6],

            // Dhow & Catamaran Cruises
            ['keyword' => 'Dubai Marina luxury catamaran dinner cruise', 'cluster' => 'dhow_cruise', 'target_tour_slug' => 'dhow-cruise-catamaran-cruise-dinner-dubai', 'priority_weight' => 9],
            ['keyword' => 'sunset yacht and dhow cruise views Ain Dubai', 'cluster' => 'dhow_cruise', 'target_tour_slug' => 'dhow-cruise-catamaran-cruise-dinner-dubai', 'priority_weight' => 8],
            ['keyword' => 'traditional wooden dhow dinner cruise Dubai Creek', 'cluster' => 'dhow_cruise', 'target_tour_slug' => 'dhow-cruise-catamaran-cruise-dinner-dubai', 'priority_weight' => 7],
            ['keyword' => 'romantic anniversary dinner cruise Dubai Marina', 'cluster' => 'dhow_cruise', 'target_tour_slug' => 'dhow-cruise-catamaran-cruise-dinner-dubai', 'priority_weight' => 8],
            ['keyword' => 'Dubai Marina cruise upper deck skyline dining', 'cluster' => 'dhow_cruise', 'target_tour_slug' => 'dhow-cruise-catamaran-cruise-dinner-dubai', 'priority_weight' => 7],

            // Cruise Port, Stopover, Families & GCC Travelers
            ['keyword' => 'Port Rashid and Dubai Harbour shore excursions', 'cluster' => 'family_vip', 'target_tour_slug' => 'dubai-city-tour', 'priority_weight' => 8],
            ['keyword' => 'Dubai weekend itinerary for GCC and Saudi families', 'cluster' => 'family_vip', 'target_tour_slug' => 'evening-desert-safari-dubai', 'priority_weight' => 9],
            ['keyword' => 'kid-friendly desert activities in Dubai', 'cluster' => 'family_vip', 'target_tour_slug' => 'morning-desert-safari-dubai', 'priority_weight' => 8],
            ['keyword' => 'honeymoon romantic experiences in Dubai desert', 'cluster' => 'family_vip', 'target_tour_slug' => 'overnight-desert-safari-dubai', 'priority_weight' => 8],
            ['keyword' => 'senior-friendly comfortable UAE guided tours', 'cluster' => 'family_vip', 'target_tour_slug' => 'dubai-city-tour', 'priority_weight' => 7],
            ['keyword' => 'Dubai Airport DXB long layover tour ideas', 'cluster' => 'family_vip', 'target_tour_slug' => 'morning-desert-safari-dubai', 'priority_weight' => 8],
            ['keyword' => 'corporate team building desert safari Dubai', 'cluster' => 'family_vip', 'target_tour_slug' => 'evening-desert-safari-dubai', 'priority_weight' => 7],

            // Seasonal & Dubai Events
            ['keyword' => 'best things to do in Dubai winter season', 'cluster' => 'seasonal_dubai', 'target_tour_slug' => 'evening-desert-safari-dubai', 'priority_weight' => 8],
            ['keyword' => 'Dubai Shopping Festival outdoor excursions', 'cluster' => 'seasonal_dubai', 'target_tour_slug' => 'dubai-city-tour', 'priority_weight' => 7],
            ['keyword' => 'UAE National Day holiday desert getaway', 'cluster' => 'seasonal_dubai', 'target_tour_slug' => 'overnight-desert-safari-dubai', 'priority_weight' => 8],
            ['keyword' => 'Ramadan and Eid desert safari etiquette Dubai', 'cluster' => 'seasonal_dubai', 'target_tour_slug' => 'evening-desert-safari-dubai', 'priority_weight' => 7],
            ['keyword' => 'Dubai hotel pickup locations Marina Downtown Deira', 'cluster' => 'seasonal_dubai', 'target_tour_slug' => 'evening-desert-safari-dubai', 'priority_weight' => 7],
            ['keyword' => 'licensed DET Dubai tour operator booking tips', 'cluster' => 'seasonal_dubai', 'target_tour_slug' => 'evening-desert-safari-dubai', 'priority_weight' => 8],
        ];

        $insert = array_map(static fn (array $r) => array_merge($r, [
            'usage_count' => 0,
            'last_used_at' => null,
            'is_active' => true,
            'notes' => 'Seeded default UAE tourism niche keyword',
            'created_at' => $now,
            'updated_at' => $now,
        ]), $rows);

        DB::table('auto_blog_keywords')->insert($insert);
    }

    public function down(): void
    {
        Schema::dropIfExists('auto_blog_run_steps');
        Schema::dropIfExists('auto_blog_runs');
        Schema::dropIfExists('auto_blog_trend_snapshots');
        Schema::dropIfExists('auto_blog_keywords');
    }
};
