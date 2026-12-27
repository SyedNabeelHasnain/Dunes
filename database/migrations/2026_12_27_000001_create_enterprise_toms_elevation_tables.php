<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Additive Tour Inventory, Cut-Off & Waiver Flags
        if (Schema::hasTable('tours')) {
            Schema::table('tours', function (Blueprint $table) {
                if (! Schema::hasColumn('tours', 'daily_guest_capacity')) {
                    $table->unsignedInteger('daily_guest_capacity')->nullable()->after('group_size');
                }
                if (! Schema::hasColumn('tours', 'daily_vehicle_capacity')) {
                    $table->unsignedInteger('daily_vehicle_capacity')->nullable()->after('daily_guest_capacity');
                }
                if (! Schema::hasColumn('tours', 'cutoff_time_dubai')) {
                    $table->string('cutoff_time_dubai', 8)->nullable()->after('daily_vehicle_capacity');
                }
                if (! Schema::hasColumn('tours', 'cutoff_hours_before')) {
                    $table->unsignedSmallInteger('cutoff_hours_before')->default(0)->after('cutoff_time_dubai');
                }
                if (! Schema::hasColumn('tours', 'requires_waiver')) {
                    $table->boolean('requires_waiver')->default(false)->after('cutoff_hours_before');
                }
            });
        }

        // 2. Tour Availability & Blackout Rules
        if (! Schema::hasTable('tour_availability_rules')) {
            Schema::create('tour_availability_rules', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('tour_id')->index();
                $table->date('start_date')->index();
                $table->date('end_date')->index();
                $table->boolean('is_closed')->default(false);
                $table->unsignedInteger('capacity_override')->nullable();
                $table->string('reason', 255)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        // 3. Dynamic Seasonal & Yield Pricing Rules
        if (! Schema::hasTable('tour_pricing_rules')) {
            Schema::create('tour_pricing_rules', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('tour_id')->nullable()->index();
                $table->unsignedInteger('tier_id')->nullable()->index();
                $table->string('name', 160);
                $table->string('rule_type', 32)->default('seasonal')->index(); // seasonal | day_of_week | early_bird | occupancy_surge
                $table->date('start_date')->nullable();
                $table->date('end_date')->nullable();
                $table->json('days_of_week')->nullable();
                $table->unsignedSmallInteger('min_days_ahead')->nullable();
                $table->unsignedTinyInteger('min_occupancy_pct')->nullable();
                $table->string('adjustment_type', 20)->default('percent'); // percent | fixed_aed
                $table->decimal('adjustment_value', 10, 2)->default(0.00);
                $table->integer('priority')->default(0);
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }

        // 4. Unit Cost Rules for Net-Profit P&L Ledger
        if (! Schema::hasTable('tour_cost_rules')) {
            Schema::create('tour_cost_rules', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('tour_id')->index();
                $table->unsignedInteger('tier_id')->nullable()->index();
                $table->decimal('adult_unit_cost', 10, 2)->default(0.00);
                $table->decimal('child_unit_cost', 10, 2)->default(0.00);
                $table->decimal('vehicle_dispatch_cost', 10, 2)->default(0.00);
                $table->decimal('gateway_fee_pct', 5, 2)->default(2.90);
                $table->decimal('gateway_fixed_aed', 8, 2)->default(1.00);
                $table->string('notes', 255)->nullable();
                $table->timestamps();
            });
        }

        // 5. Sequential UAE 5% VAT Tax Invoices
        if (! Schema::hasTable('tax_invoices')) {
            Schema::create('tax_invoices', function (Blueprint $table) {
                $table->id();
                $table->string('invoice_number', 40)->unique();
                $table->unsignedInteger('booking_id')->unique();
                $table->string('trn_number', 40)->nullable();
                $table->string('customer_name', 255);
                $table->string('customer_email', 255)->nullable();
                $table->string('customer_phone', 50)->nullable();
                $table->string('currency', 10)->default('AED');
                $table->decimal('vat_rate', 5, 2)->default(5.00);
                $table->boolean('vat_inclusive')->default(true);
                $table->decimal('net_taxable_amount', 10, 2)->default(0.00);
                $table->decimal('vat_amount', 10, 2)->default(0.00);
                $table->decimal('gross_total', 10, 2)->default(0.00);
                $table->decimal('paid_amount', 10, 2)->default(0.00);
                $table->decimal('balance_due', 10, 2)->default(0.00);
                $table->timestamp('issued_at')->useCurrent();
                $table->timestamps();
            });
        }

        // 6. Smart WhatsApp Closing & Dispatch Templates + WhatsApp Lead Pipeline Fields
        if (! Schema::hasTable('whatsapp_message_templates')) {
            Schema::create('whatsapp_message_templates', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 64)->unique();
                $table->string('name', 140);
                $table->string('category', 40)->default('lead_closing')->index();
                $table->text('body_template');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });

            $now = now();
            DB::table('whatsapp_message_templates')->insert([
                [
                    'slug' => 'lead-instant-quote',
                    'name' => 'Instant Safari Quote & Availability',
                    'category' => 'lead_closing',
                    'body_template' => 'Hello {guest_name}, thank you for contacting Dunes Discovery Tourism! Your {tour_name} for {tour_date} is available. Total: AED {total_aed} including hotel pickup & drop-off. Reply YES to confirm Cash on Pickup or secure online here: {manage_url}',
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'slug' => 'abandoned-draft-recovery',
                    'name' => 'Incomplete Booking Concierge Assist',
                    'category' => 'abandoned_draft',
                    'body_template' => "Hi {guest_name}, our reservations desk noticed your {tour_name} booking for {tour_date} wasn't completed. Let us know if you need help with hotel pickup timings or wish to reserve with Zero Advance (Cash on Pickup)!",
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'slug' => 'dispatch-driver-details',
                    'name' => 'Driver & 4x4 Pickup Confirmation',
                    'category' => 'dispatch_pickup',
                    'body_template' => 'Hello {guest_name}, your Dunes Discovery 4x4 pickup for {tour_name} ({tour_date}) is scheduled at {pickup_time}. Driver: {driver_name} (Vehicle: {vehicle_plate}). Live status & boarding pass: {manage_url}',
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'slug' => 'waiver-and-voucher-reminder',
                    'name' => 'Digital Safety Waiver & Boarding Pass',
                    'category' => 'dispatch_pickup',
                    'body_template' => 'Hi {guest_name}, ahead of your {tour_name} (#{reference}), please complete your 30-second mobile safety waiver and save your QR boarding voucher here: {waiver_url}',
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'slug' => 'payment-link-followup',
                    'name' => 'Online Payment / Deposit Link',
                    'category' => 'payment_link',
                    'body_template' => 'Hello {guest_name}, here is your official Dunes Discovery Tourism payment & booking confirmation link for #{reference} (AED {total_aed}): {payment_url}',
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }

        if (Schema::hasTable('whatsapp_inquiries')) {
            Schema::table('whatsapp_inquiries', function (Blueprint $table) {
                if (! Schema::hasColumn('whatsapp_inquiries', 'assigned_to')) {
                    $table->unsignedBigInteger('assigned_to')->nullable()->index();
                }
                if (! Schema::hasColumn('whatsapp_inquiries', 'converted_booking_id')) {
                    $table->unsignedInteger('converted_booking_id')->nullable()->index();
                }
                if (! Schema::hasColumn('whatsapp_inquiries', 'first_responded_at')) {
                    $table->timestamp('first_responded_at')->nullable();
                }
                if (! Schema::hasColumn('whatsapp_inquiries', 'follow_up_at')) {
                    $table->timestamp('follow_up_at')->nullable();
                }
                if (! Schema::hasColumn('whatsapp_inquiries', 'internal_notes')) {
                    $table->text('internal_notes')->nullable();
                }
            });
        }

        // 7. B2B Hotel Concierge & Travel Agent Partners + Booking Attribution/Boarding Columns
        if (! Schema::hasTable('b2b_partners')) {
            Schema::create('b2b_partners', function (Blueprint $table) {
                $table->id();
                $table->string('name', 160);
                $table->string('company_name', 190)->nullable();
                $table->string('partner_type', 40)->default('hotel_concierge')->index(); // hotel_concierge | travel_agent | holiday_home | affiliate
                $table->string('code', 32)->unique();
                $table->string('portal_token', 64)->unique();
                $table->string('contact_email', 190)->nullable();
                $table->string('contact_phone', 50)->nullable();
                $table->string('commission_type', 24)->default('percent'); // percent | fixed_per_guest
                $table->decimal('commission_rate', 8, 2)->default(10.00);
                $table->decimal('guest_discount_pct', 5, 2)->default(0.00);
                $table->string('status', 24)->default('active')->index();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table) {
                if (! Schema::hasColumn('bookings', 'partner_id')) {
                    $table->unsignedBigInteger('partner_id')->nullable()->index();
                }
                if (! Schema::hasColumn('bookings', 'partner_commission')) {
                    $table->decimal('partner_commission', 10, 2)->default(0.00);
                }
                if (! Schema::hasColumn('bookings', 'partner_settled_at')) {
                    $table->timestamp('partner_settled_at')->nullable();
                }
                if (! Schema::hasColumn('bookings', 'boarding_token')) {
                    $table->string('boarding_token', 40)->nullable()->index();
                }
                if (! Schema::hasColumn('bookings', 'checked_in_at')) {
                    $table->timestamp('checked_in_at')->nullable();
                }
                if (! Schema::hasColumn('bookings', 'checked_in_by_driver_id')) {
                    $table->unsignedBigInteger('checked_in_by_driver_id')->nullable();
                }
                if (! Schema::hasColumn('bookings', 'pickup_reminder_sent_at')) {
                    $table->timestamp('pickup_reminder_sent_at')->nullable();
                }
            });
        }

        // 8. Digital Liability & Off-Road Safety e-Waivers
        if (! Schema::hasTable('booking_waivers')) {
            Schema::create('booking_waivers', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('booking_id')->index();
                $table->string('participant_name', 190);
                $table->boolean('is_minor')->default(false);
                $table->string('guardian_name', 190)->nullable();
                $table->string('emergency_phone', 50)->nullable();
                $table->boolean('medical_fitness_confirmed')->default(true);
                $table->boolean('liability_accepted')->default(true);
                $table->string('signature_name', 190);
                $table->mediumText('signature_svg')->nullable();
                $table->char('waiver_hash', 64)->index();
                $table->string('ip_address', 45)->nullable();
                $table->string('user_agent', 500)->nullable();
                $table->timestamp('signed_at')->useCurrent();
                $table->timestamps();
            });
        }

        // 9. Scoped API Keys, Outbound HMAC Webhooks & Delivery Logs
        if (! Schema::hasTable('api_keys')) {
            Schema::create('api_keys', function (Blueprint $table) {
                $table->id();
                $table->string('name', 140);
                $table->string('key_prefix', 16)->index();
                $table->char('key_hash', 64)->unique();
                $table->json('scopes')->nullable();
                $table->unsignedSmallInteger('rate_limit_per_minute')->default(60);
                $table->unsignedBigInteger('partner_id')->nullable()->index();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('webhook_endpoints')) {
            Schema::create('webhook_endpoints', function (Blueprint $table) {
                $table->id();
                $table->string('name', 140);
                $table->string('target_url', 500);
                $table->text('signing_secret');
                $table->json('events');
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedInteger('failure_count')->default(0);
                $table->timestamp('last_triggered_at')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('webhook_deliveries')) {
            Schema::create('webhook_deliveries', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('webhook_endpoint_id')->index();
                $table->string('event_name', 80)->index();
                $table->string('payload_id', 64)->index();
                $table->json('payload');
                $table->unsignedSmallInteger('response_status')->nullable();
                $table->text('response_body')->nullable();
                $table->unsignedInteger('duration_ms')->nullable();
                $table->unsignedTinyInteger('attempt')->default(1);
                $table->string('status', 24)->default('pending')->index();
                $table->timestamp('delivered_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('webhook_endpoints');
        Schema::dropIfExists('api_keys');
        Schema::dropIfExists('booking_waivers');
        Schema::dropIfExists('b2b_partners');
        Schema::dropIfExists('whatsapp_message_templates');
        Schema::dropIfExists('tax_invoices');
        Schema::dropIfExists('tour_cost_rules');
        Schema::dropIfExists('tour_pricing_rules');
        Schema::dropIfExists('tour_availability_rules');
    }
};
