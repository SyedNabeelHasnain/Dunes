<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Staff TOTP 2FA / MFA columns on users
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (! Schema::hasColumn('users', 'two_factor_secret')) {
                    $table->text('two_factor_secret')->nullable()->after('password');
                }
                if (! Schema::hasColumn('users', 'two_factor_recovery_codes')) {
                    $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
                }
                if (! Schema::hasColumn('users', 'two_factor_confirmed_at')) {
                    $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_recovery_codes');
                }
            });
        }

        // 2. Field vs Lab RUM separation + performance indexes on web_vitals_metrics
        if (Schema::hasTable('web_vitals_metrics')) {
            Schema::table('web_vitals_metrics', function (Blueprint $table) {
                if (! Schema::hasColumn('web_vitals_metrics', 'source')) {
                    $table->string('source', 16)->default('field')->after('metric_name')->index();
                }
            });
            try {
                Schema::table('web_vitals_metrics', function (Blueprint $table) {
                    $table->index(['metric_name', 'recorded_at', 'metric_value'], 'wvm_metric_recorded_val_idx');
                    $table->index(['rating', 'recorded_at'], 'wvm_rating_recorded_idx');
                });
            } catch (\Throwable) {
                // Index may already exist
            }
        }

        // 3. Enterprise Audit Engine upgrades: subcategories, fingerprints, verification lifecycle & checks summary
        if (Schema::hasTable('audit_runs')) {
            Schema::table('audit_runs', function (Blueprint $table) {
                if (! Schema::hasColumn('audit_runs', 'checks_summary')) {
                    $table->json('checks_summary')->nullable()->after('category_scores');
                }
            });
        }

        if (Schema::hasTable('audit_issues')) {
            Schema::table('audit_issues', function (Blueprint $table) {
                if (! Schema::hasColumn('audit_issues', 'subcategory')) {
                    $table->string('subcategory', 64)->nullable()->after('category')->index();
                }
                if (! Schema::hasColumn('audit_issues', 'issue_fingerprint')) {
                    $table->string('issue_fingerprint', 64)->nullable()->after('check_key')->index();
                }
                if (! Schema::hasColumn('audit_issues', 'verified_at')) {
                    $table->timestamp('verified_at')->nullable()->after('resolved_at');
                }
                if (! Schema::hasColumn('audit_issues', 'verified_by')) {
                    $table->unsignedBigInteger('verified_by')->nullable()->after('verified_at');
                }
                if (! Schema::hasColumn('audit_issues', 'verification_status')) {
                    $table->string('verification_status', 24)->nullable()->after('verified_by');
                }
            });
            try {
                Schema::table('audit_issues', function (Blueprint $table) {
                    $table->index(['audit_run_id', 'severity', 'status'], 'ai_run_sev_status_idx');
                    $table->index(['audit_run_id', 'category'], 'ai_run_cat_idx');
                    $table->index('assigned_to', 'ai_assigned_to_idx');
                });
            } catch (\Throwable) {
            }
        }

        if (! Schema::hasTable('audit_issue_events')) {
            Schema::create('audit_issue_events', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('audit_issue_id')->nullable()->index();
                $table->unsignedBigInteger('audit_run_id')->nullable()->index();
                $table->string('issue_fingerprint', 64)->nullable()->index();
                $table->string('event_type', 40)->index(); // detected, reopened, resolved_in_scan, status_changed, updated, verified, carried_over
                $table->string('old_status', 32)->nullable();
                $table->string('new_status', 32)->nullable();
                $table->unsignedBigInteger('actor_id')->nullable()->index();
                $table->string('actor_name', 120)->nullable();
                $table->text('notes')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();
            });
        }

        // 4. Search Analytics & Zero-Result Tracking
        if (! Schema::hasTable('search_logs')) {
            Schema::create('search_logs', function (Blueprint $table) {
                $table->id();
                $table->string('query_normalized', 160)->index();
                $table->string('raw_query', 160);
                $table->string('scope', 24)->default('tours')->index(); // tours, live, wiki
                $table->string('locale', 12)->default('en')->index();
                $table->unsignedInteger('results_count')->default(0);
                $table->boolean('is_zero_result')->default(false)->index();
                $table->string('client_ip_hash', 64)->nullable();
                $table->timestamp('searched_at')->useCurrent()->index();
                $table->timestamps();
            });
        }

        // 5. Configurable Conversion Goals & SEO-Safe A/B Experiments
        if (! Schema::hasTable('conversion_goals')) {
            Schema::create('conversion_goals', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('slug', 120)->unique();
                $table->string('event_name', 80)->index();
                $table->string('target_route', 160)->nullable();
                $table->decimal('value_aed', 10, 2)->default(0);
                $table->boolean('is_primary')->default(false)->index();
                $table->boolean('is_active')->default(true)->index();
                $table->text('description')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ab_experiments')) {
            Schema::create('ab_experiments', function (Blueprint $table) {
                $table->id();
                $table->string('name', 160);
                $table->string('key', 100)->unique();
                $table->string('status', 24)->default('draft')->index(); // draft, running, paused, completed
                $table->string('target_path', 255)->default('/');
                $table->json('variants'); // [{"key":"control","label":"Control","weight":50,"payload":[]},...]
                $table->unsignedTinyInteger('traffic_allocation')->default(100);
                $table->string('primary_goal_slug', 120)->nullable();
                $table->boolean('bot_safe_control')->default(true);
                $table->timestamp('started_at')->nullable();
                $table->timestamp('ended_at')->nullable();
                $table->timestamps();
            });
        }

        // 6. Staged Machine-Translation Review Queue (prevents unreviewed MT auto-publish)
        if (! Schema::hasTable('content_translation_drafts')) {
            Schema::create('content_translation_drafts', function (Blueprint $table) {
                $table->id();
                $table->string('entity_type', 128)->index();
                $table->unsignedBigInteger('entity_id')->index();
                $table->string('attribute', 64);
                $table->string('locale', 12)->index();
                $table->longText('source_text')->nullable();
                $table->longText('translated_text');
                $table->string('provider', 40)->default('deepl');
                $table->string('status', 24)->default('pending_review')->index(); // pending_review, approved, rejected
                $table->unsignedBigInteger('reviewed_by')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();
                $table->unique(['entity_type', 'entity_id', 'locale', 'attribute'], 'ctd_entity_locale_attr_uniq');
            });
        }

        // 7. Persisted Search Console & Bing Webmaster Snapshots
        if (! Schema::hasTable('gsc_analytics_snapshots')) {
            Schema::create('gsc_analytics_snapshots', function (Blueprint $table) {
                $table->id();
                $table->string('provider', 40)->index(); // google_search_console, bing_webmaster
                $table->string('property_url', 255)->nullable();
                $table->date('snapshot_date')->index();
                $table->unsignedBigInteger('clicks')->default(0);
                $table->unsignedBigInteger('impressions')->default(0);
                $table->decimal('ctr', 8, 3)->nullable();
                $table->decimal('avg_position', 8, 2)->nullable();
                $table->json('top_rows_json')->nullable();
                $table->timestamps();
                $table->index(['provider', 'snapshot_date'], 'gsc_snap_provider_date_idx');
            });
        }

        // 8. Composite performance indexes on request_logs for crawler & retention analytics
        if (Schema::hasTable('request_logs')) {
            try {
                Schema::table('request_logs', function (Blueprint $table) {
                    $table->index(['bot_indicator', 'request_timestamp'], 'rl_bot_ts_idx');
                    $table->index(['entity_type', 'request_timestamp'], 'rl_entity_ts_idx');
                });
            } catch (\Throwable) {
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gsc_analytics_snapshots');
        Schema::dropIfExists('content_translation_drafts');
        Schema::dropIfExists('ab_experiments');
        Schema::dropIfExists('conversion_goals');
        Schema::dropIfExists('search_logs');
        Schema::dropIfExists('audit_issue_events');

        if (Schema::hasTable('audit_issues')) {
            Schema::table('audit_issues', function (Blueprint $table) {
                foreach (['subcategory', 'issue_fingerprint', 'verified_at', 'verified_by', 'verification_status'] as $col) {
                    if (Schema::hasColumn('audit_issues', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('audit_runs') && Schema::hasColumn('audit_runs', 'checks_summary')) {
            Schema::table('audit_runs', fn (Blueprint $table) => $table->dropColumn('checks_summary'));
        }

        if (Schema::hasTable('web_vitals_metrics') && Schema::hasColumn('web_vitals_metrics', 'source')) {
            Schema::table('web_vitals_metrics', fn (Blueprint $table) => $table->dropColumn('source'));
        }

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                foreach (['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at'] as $col) {
                    if (Schema::hasColumn('users', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
