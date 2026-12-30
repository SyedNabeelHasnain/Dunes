<?php

use App\Support\SchemaCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('whatsapp_business_accounts')) {
            Schema::create('whatsapp_business_accounts', function (Blueprint $table) {
                $table->id();
                $table->string('name', 140);
                $table->string('company_label', 120)->nullable();
                $table->string('slug', 80);
                $table->string('meta_app_id', 64)->nullable();
                $table->text('meta_app_secret_encrypted')->nullable();
                $table->string('waba_id', 64);
                $table->string('phone_number_id', 64);
                $table->string('display_phone_number', 32)->nullable();
                $table->string('verified_name', 140)->nullable();
                $table->string('quality_rating', 32)->nullable();
                $table->string('messaging_limit_tier', 48)->nullable();
                $table->text('access_token_encrypted')->nullable();
                $table->text('webhook_verify_token_encrypted')->nullable();
                $table->string('graph_api_version', 12)->default('v25.0');
                $table->string('timezone', 64)->default('Asia/Dubai');
                $table->json('business_hours_json')->nullable();
                $table->string('admin_alert_phones', 500)->nullable();
                $table->boolean('is_default')->default(false);
                $table->boolean('is_active')->default(true);
                $table->boolean('is_sandbox')->default(false);
                $table->boolean('auto_mark_read')->default(true);
                $table->string('last_health_status', 32)->default('pending');
                $table->string('last_health_message', 500)->nullable();
                $table->timestamp('last_health_checked_at')->nullable();
                $table->timestamp('last_webhook_received_at')->nullable();
                $table->unsignedInteger('total_messages_sent')->default(0);
                $table->unsignedInteger('total_messages_received')->default(0);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();

                $table->unique('slug', 'wa_acct_slug_uq');
                $table->index('phone_number_id', 'wa_acct_phone_id_idx');
                $table->index('waba_id', 'wa_acct_waba_id_idx');
                $table->index('is_default', 'wa_acct_default_idx');
                $table->index('is_active', 'wa_acct_active_idx');
            });
        }

        if (! Schema::hasTable('whatsapp_cloud_templates')) {
            Schema::create('whatsapp_cloud_templates', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('account_id');
                $table->string('meta_template_id', 80)->nullable();
                $table->string('name', 140);
                $table->string('language', 16)->default('en_US');
                $table->string('category', 32)->default('UTILITY');
                $table->string('status', 32)->default('DRAFT');
                $table->string('header_format', 24)->default('NONE');
                $table->string('header_text', 255)->nullable();
                $table->text('body_text');
                $table->string('footer_text', 160)->nullable();
                $table->json('buttons_json')->nullable();
                $table->json('components_json')->nullable();
                $table->json('variable_examples_json')->nullable();
                $table->string('rejected_reason', 255)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_synced_at')->nullable();
                $table->timestamps();

                $table->index('account_id', 'wa_tpl_acct_idx');
                $table->index('meta_template_id', 'wa_tpl_meta_id_idx');
                $table->index('status', 'wa_tpl_status_idx');
                $table->unique(['account_id', 'name', 'language'], 'wa_tpl_acct_name_lang_uq');
            });
        }

        if (! Schema::hasTable('whatsapp_automation_rules')) {
            Schema::create('whatsapp_automation_rules', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('account_id')->nullable();
                $table->string('name', 140);
                $table->string('slug', 80);
                $table->string('direction', 16)->default('inbound');
                $table->string('trigger_event', 48);
                $table->unsignedSmallInteger('priority')->default(100);
                $table->text('match_keywords')->nullable();
                $table->string('match_type', 16)->default('contains');
                $table->string('response_mode', 24)->default('text');
                $table->unsignedBigInteger('template_id')->nullable();
                $table->json('template_variable_map_json')->nullable();
                $table->boolean('attach_booking_voucher_pdf')->default(false);
                $table->text('message_body')->nullable();
                $table->json('quick_reply_buttons_json')->nullable();
                $table->string('recipient_scope', 24)->default('customer');
                $table->string('custom_recipient_phones', 500)->nullable();
                $table->unsignedSmallInteger('cooldown_minutes')->default(60);
                $table->boolean('is_active')->default(false);
                $table->unsignedInteger('execution_count')->default(0);
                $table->timestamp('last_triggered_at')->nullable();
                $table->timestamps();

                $table->unique('slug', 'wa_rule_slug_uq');
                $table->index('account_id', 'wa_rule_acct_idx');
                $table->index('trigger_event', 'wa_rule_trigger_idx');
                $table->index('template_id', 'wa_rule_tpl_idx');
                $table->index('is_active', 'wa_rule_active_idx');
            });
        }

        if (! Schema::hasTable('whatsapp_conversations')) {
            Schema::create('whatsapp_conversations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('account_id');
                $table->string('wa_id', 32);
                $table->string('customer_phone', 32);
                $table->string('customer_name', 160)->nullable();
                $table->unsignedBigInteger('whatsapp_inquiry_id')->nullable();
                $table->unsignedBigInteger('booking_id')->nullable();
                $table->unsignedBigInteger('assigned_to')->nullable();
                $table->string('status', 24)->default('open');
                $table->unsignedSmallInteger('unread_count')->default(0);
                $table->string('last_message_preview', 255)->nullable();
                $table->string('last_message_direction', 16)->nullable();
                $table->timestamp('last_message_at')->nullable();
                $table->timestamp('last_inbound_at')->nullable();
                $table->timestamp('service_window_expires_at')->nullable();
                $table->timestamp('free_entry_expires_at')->nullable();
                $table->json('ad_referral_json')->nullable();
                $table->boolean('opted_out')->default(false);
                $table->timestamp('opted_out_at')->nullable();
                $table->timestamp('last_auto_reply_at')->nullable();
                $table->unsignedBigInteger('last_auto_reply_rule_id')->nullable();
                $table->timestamps();

                $table->unique(['account_id', 'wa_id'], 'wa_conv_acct_waid_uq');
                $table->index('account_id', 'wa_conv_acct_idx');
                $table->index('customer_phone', 'wa_conv_phone_idx');
                $table->index('whatsapp_inquiry_id', 'wa_conv_inq_idx');
                $table->index('booking_id', 'wa_conv_bk_idx');
                $table->index('assigned_to', 'wa_conv_assign_idx');
                $table->index('status', 'wa_conv_status_idx');
                $table->index('last_message_at', 'wa_conv_last_msg_idx');
                $table->index('opted_out', 'wa_conv_optout_idx');
            });
        }

        if (! Schema::hasTable('whatsapp_messages')) {
            Schema::create('whatsapp_messages', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('account_id');
                $table->unsignedBigInteger('conversation_id');
                $table->string('meta_message_id', 140)->nullable();
                $table->string('direction', 16);
                $table->string('message_type', 32)->default('text');
                $table->string('template_name', 140)->nullable();
                $table->string('template_language', 16)->nullable();
                $table->text('body_text')->nullable();
                $table->string('media_id', 140)->nullable();
                $table->string('media_url', 500)->nullable();
                $table->string('media_filename', 190)->nullable();
                $table->json('payload_json')->nullable();
                $table->string('status', 24)->default('queued');
                $table->string('error_code', 32)->nullable();
                $table->string('error_message', 500)->nullable();
                $table->unsignedBigInteger('automation_rule_id')->nullable();
                $table->unsignedBigInteger('sent_by')->nullable();
                $table->boolean('is_automated')->default(false);
                $table->string('related_type', 48)->nullable();
                $table->unsignedBigInteger('related_id')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('delivered_at')->nullable();
                $table->timestamp('read_at')->nullable();
                $table->timestamp('failed_at')->nullable();
                $table->timestamps();

                $table->unique('meta_message_id', 'wa_msg_wamid_uq');
                $table->index('account_id', 'wa_msg_acct_idx');
                $table->index('conversation_id', 'wa_msg_conv_idx');
                $table->index('direction', 'wa_msg_dir_idx');
                $table->index('status', 'wa_msg_status_idx');
                $table->index(['related_type', 'related_id'], 'wa_msg_related_idx');
                $table->index('created_at', 'wa_msg_created_idx');
            });
        }

        if (method_exists(SchemaCache::class, 'flush')) {
            SchemaCache::flush();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_messages');
        Schema::dropIfExists('whatsapp_conversations');
        Schema::dropIfExists('whatsapp_automation_rules');
        Schema::dropIfExists('whatsapp_cloud_templates');
        Schema::dropIfExists('whatsapp_business_accounts');

        if (method_exists(SchemaCache::class, 'flush')) {
            SchemaCache::flush();
        }
    }
};
