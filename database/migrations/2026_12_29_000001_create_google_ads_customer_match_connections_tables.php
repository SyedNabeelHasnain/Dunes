<?php

use App\Support\SchemaCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('google_ads_customer_match_connections')) {
            Schema::create('google_ads_customer_match_connections', function (Blueprint $table) {
                $table->id();
                $table->string('name', 140);
                $table->string('google_ads_customer_id', 32);
                $table->string('google_ads_account_name', 140)->nullable();
                $table->string('login_customer_id', 32)->nullable();
                $table->string('audience_list_name', 160)->nullable();
                $table->string('product_destination_id', 64)->nullable();
                $table->string('sync_mode', 24)->default('https_pull'); // https_pull | api_push | hybrid
                $table->string('feed_slug', 80);
                $table->string('basic_auth_username', 80);
                $table->text('basic_auth_password_encrypted')->nullable();
                $table->boolean('restrict_to_google_cidrs')->default(false);
                $table->string('csv_template', 40)->default('full_6col');
                $table->string('csv_format', 16)->default('plain'); // plain | sha256
                $table->json('filters_json')->nullable();
                $table->string('default_ad_user_data_consent', 32)->default('CONSENT_GRANTED');
                $table->string('default_ad_personalization_consent', 32)->default('CONSENT_GRANTED');
                $table->unsignedSmallInteger('membership_lifespan_days')->default(540);
                $table->string('api_auth_type', 24)->default('none'); // none | oauth_refresh | service_account
                $table->string('oauth_client_id', 255)->nullable();
                $table->text('oauth_client_secret_encrypted')->nullable();
                $table->text('oauth_refresh_token_encrypted')->nullable();
                $table->longText('service_account_json_encrypted')->nullable();
                $table->boolean('auto_sync_enabled')->default(true);
                $table->string('sync_frequency', 24)->default('daily'); // hourly | every_6_hours | daily | weekly | manual
                $table->boolean('auto_push_removals')->default(true);
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_pulled_at')->nullable();
                $table->string('last_pulled_ip', 64)->nullable();
                $table->boolean('last_pulled_from_google_cidr')->default(false);
                $table->timestamp('last_pushed_at')->nullable();
                $table->string('last_request_id', 140)->nullable();
                $table->string('last_sync_status', 32)->default('ready');
                $table->string('last_sync_message', 500)->nullable();
                $table->unsignedInteger('last_synced_count')->default(0);
                $table->unsignedInteger('last_email_count')->default(0);
                $table->unsignedInteger('last_phone_count')->default(0);
                $table->unsignedInteger('last_both_count')->default(0);
                $table->char('last_payload_hash', 64)->nullable();
                $table->unsignedInteger('total_pull_count')->default(0);
                $table->unsignedInteger('total_push_count')->default(0);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();

                $table->index('google_ads_customer_id', 'gads_cm_conn_cust_id_idx');
                $table->index('sync_mode', 'gads_cm_conn_sync_mode_idx');
                $table->unique('feed_slug', 'gads_cm_conn_feed_slug_uq');
                $table->index('is_active', 'gads_cm_conn_active_idx');
            });
        }

        if (! Schema::hasTable('google_ads_customer_match_sync_logs')) {
            Schema::create('google_ads_customer_match_sync_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('connection_id')->nullable();
                $table->string('direction', 24);
                $table->string('status', 24);
                $table->unsignedSmallInteger('http_status')->default(200);
                $table->unsignedInteger('records_total')->default(0);
                $table->unsignedInteger('email_count')->default(0);
                $table->unsignedInteger('phone_count')->default(0);
                $table->unsignedInteger('both_count')->default(0);
                $table->unsignedInteger('duplicates_merged')->default(0);
                $table->unsignedInteger('excluded_count')->default(0);
                $table->unsignedSmallInteger('batches_sent')->default(0);
                $table->string('google_request_id', 140)->nullable();
                $table->char('payload_sha256', 64)->nullable();
                $table->string('client_ip', 64)->nullable();
                $table->boolean('matched_google_cidr')->default(false);
                $table->string('user_agent', 255)->nullable();
                $table->unsignedInteger('duration_ms')->default(0);
                $table->string('message', 500)->nullable();
                $table->json('diagnostics_json')->nullable();
                $table->unsignedBigInteger('triggered_by')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index('connection_id', 'gads_cm_logs_conn_id_idx');
                $table->index('direction', 'gads_cm_logs_dir_idx');
                $table->index('status', 'gads_cm_logs_status_idx');
                $table->index('created_at', 'gads_cm_logs_created_idx');
            });
        }

        if (method_exists(SchemaCache::class, 'flush')) {
            SchemaCache::flush();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('google_ads_customer_match_sync_logs');
        Schema::dropIfExists('google_ads_customer_match_connections');

        if (method_exists(SchemaCache::class, 'flush')) {
            SchemaCache::flush();
        }
    }
};
