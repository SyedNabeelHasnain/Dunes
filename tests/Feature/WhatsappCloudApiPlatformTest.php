<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Driver;
use App\Models\IpRule;
use App\Models\Setting;
use App\Models\Tier;
use App\Models\Tour;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WhatsappAutomationRule;
use App\Models\WhatsappBusinessAccount;
use App\Models\WhatsappCloudTemplate;
use App\Models\WhatsappConversation;
use App\Models\WhatsappInquiry;
use App\Models\WhatsappMessage;
use App\Services\MetaCapiService;
use App\Services\NotificationManagementService;
use App\Services\SyntheticTesting\SyntheticVisitorSession;
use App\Services\WhatsApp\WhatsappCloudApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WhatsappCloudApiPlatformTest extends TestCase
{
    use RefreshDatabase;

    protected function makeUser(string $role = 'super_admin'): User
    {
        return User::factory()->create([
            'role' => $role,
            'is_active' => true,
        ]);
    }

    protected function createCloudAccount(array $overrides = []): WhatsappBusinessAccount
    {
        $acc = new WhatsappBusinessAccount(array_merge([
            'name' => 'Universal Company WhatsApp',
            'company_label' => 'Universal Travel Brand',
            'slug' => 'universal-waba-'.strtolower(substr(md5((string) microtime(true)), 0, 8)),
            'meta_app_id' => '112233445566778',
            'waba_id' => '998877665544332',
            'phone_number_id' => '554433221100998',
            'display_phone_number' => '+971 50 999 0001',
            'graph_api_version' => 'v25.0',
            'timezone' => 'Asia/Dubai',
            'business_hours_json' => ['enabled' => false, 'start' => '08:00', 'end' => '22:00', 'days' => [0, 1, 2, 3, 4, 5, 6]],
            'admin_alert_phones' => '+971509998877',
            'is_default' => true,
            'is_active' => true,
            'auto_mark_read' => true,
        ], $overrides));

        $acc->setAccessToken($overrides['_access_token'] ?? 'EAAG_TEST_PERMANENT_SYSTEM_TOKEN_987654');
        if (array_key_exists('_app_secret', $overrides)) {
            if ($overrides['_app_secret'] !== null) {
                $acc->setMetaAppSecret((string) $overrides['_app_secret']);
            }
        } else {
            $acc->setMetaAppSecret('meta_app_secret_super_secure_xyz');
        }
        $acc->setWebhookVerifyToken($overrides['_verify_token'] ?? 'wa_verify_token_abc123456789');
        $acc->save();

        return $acc;
    }

    public function test_whatsapp_cloud_migration_tables_exist_and_index_names_are_mysql_safe(): void
    {
        $tables = [
            'whatsapp_business_accounts',
            'whatsapp_cloud_templates',
            'whatsapp_automation_rules',
            'whatsapp_conversations',
            'whatsapp_messages',
        ];

        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Expected table {$table} to exist.");
            foreach (Schema::getIndexes($table) as $idx) {
                $name = (string) ($idx['name'] ?? '');
                $this->assertLessThanOrEqual(64, strlen($name), "MySQL 8.0 index identifier exceeded 64 chars: {$name}");
            }
        }
    }

    public function test_universal_multi_account_crud_encryption_rbac_and_zero_secret_leakage(): void
    {
        $admin = $this->makeUser('super_admin');
        $editor = $this->makeUser('editor');
        $viewer = $this->makeUser('viewer');

        // 1. Viewer & Editor are blocked from creating Cloud API accounts (`security.manage` required)
        $this->actingAs($viewer)->post(route('admin.whatsapp-cloud.accounts.store'), [
            'name' => 'Unauthorized',
            'waba_id' => '1234567890',
            'phone_number_id' => '9876543210',
            'access_token' => 'EAAG_BLOCKED',
        ])->assertForbidden();

        $this->actingAs($editor)->post(route('admin.whatsapp-cloud.accounts.store'), [
            'name' => 'Unauthorized Editor',
            'waba_id' => '1234567890',
            'phone_number_id' => '9876543210',
            'access_token' => 'EAAG_BLOCKED',
        ])->assertForbidden();

        // 2. Super Admin creates two distinct company profiles (proving multi-company universality)
        $this->actingAs($admin)->post(route('admin.whatsapp-cloud.accounts.store'), [
            'name' => 'Brand Alpha Desk',
            'company_label' => 'Alpha Adventures LLC',
            'meta_app_id' => '100200300400',
            'meta_app_secret' => 'SECRET_ALPHA_DO_NOT_LEAK',
            'waba_id' => '111111111111',
            'phone_number_id' => '222222222222',
            'display_phone_number' => '+971 50 111 2222',
            'access_token' => 'EAAG_ALPHA_SECRET_TOKEN_XYZ',
            'webhook_verify_token' => 'verify_alpha_99999',
            'graph_api_version' => 'v25.0',
            'timezone' => 'Asia/Dubai',
            'admin_alert_phones' => '+971501110000',
            'is_default' => '1',
            'is_active' => '1',
        ])->assertRedirect();

        $alpha = WhatsappBusinessAccount::where('name', 'Brand Alpha Desk')->firstOrFail();
        $this->assertNotSame('EAAG_ALPHA_SECRET_TOKEN_XYZ', $alpha->access_token_encrypted);
        $this->assertSame('EAAG_ALPHA_SECRET_TOKEN_XYZ', $alpha->getAccessToken());
        $this->assertSame('SECRET_ALPHA_DO_NOT_LEAK', $alpha->getMetaAppSecret());
        $this->assertSame('verify_alpha_99999', $alpha->getWebhookVerifyToken());
        $this->assertTrue($alpha->is_default);

        // 3. Updating with blank secret fields preserves existing encrypted secrets
        $this->actingAs($admin)->put(route('admin.whatsapp-cloud.accounts.update', $alpha->id), [
            'name' => 'Brand Alpha Concierge',
            'company_label' => 'Alpha Adventures LLC',
            'waba_id' => '111111111111',
            'phone_number_id' => '222222222222',
            'access_token' => '',
            'meta_app_secret' => '',
            'webhook_verify_token' => '',
            'is_active' => '1',
        ])->assertRedirect();

        $alpha->refresh();
        $this->assertSame('Brand Alpha Concierge', $alpha->name);
        $this->assertSame('EAAG_ALPHA_SECRET_TOKEN_XYZ', $alpha->getAccessToken());
        $this->assertSame('SECRET_ALPHA_DO_NOT_LEAK', $alpha->getMetaAppSecret());
        $this->assertSame('verify_alpha_99999', $alpha->getWebhookVerifyToken());

        // 4. Super Admin HTML shows verify token for Meta setup, NEVER raw access token or app secret; all 5 tabs render 200 OK
        foreach (['inbox', 'accounts', 'templates', 'automations', 'logs'] as $tabName) {
            $resp = $this->actingAs($admin)->get(route('admin.whatsapp-cloud.index', ['tab' => $tabName]));
            $resp->assertOk()
                ->assertDontSee('EAAG_ALPHA_SECRET_TOKEN_XYZ')
                ->assertDontSee('SECRET_ALPHA_DO_NOT_LEAK');
            if ($tabName === 'accounts') {
                $resp->assertSee('verify_alpha_99999');
            }
        }

        // 5. Validation error must NOT flash secret fields into session (`dontFlash` verified)
        $badResp = $this->actingAs($admin)->post(route('admin.whatsapp-cloud.accounts.store'), [
            'name' => '',
            'waba_id' => 'not-numeric',
            'phone_number_id' => 'not-numeric',
            'access_token' => 'EAAG_NEVER_FLASH_ME',
            'meta_app_secret' => 'APP_SECRET_NEVER_FLASH_ME',
            'webhook_verify_token' => 'VERIFY_NEVER_FLASH_ME',
        ]);
        $badResp->assertSessionHasErrors(['name', 'waba_id', 'phone_number_id']);
        $oldInput = session('_old_input', []);
        $this->assertArrayNotHasKey('access_token', $oldInput);
        $this->assertArrayNotHasKey('meta_app_secret', $oldInput);
        $this->assertArrayNotHasKey('webhook_verify_token', $oldInput);
    }

    public function test_account_health_verification_and_meta_template_sync_and_submission(): void
    {
        $admin = $this->makeUser('super_admin');
        $account = $this->createCloudAccount();

        Http::fake([
            'https://graph.facebook.com/v25.0/554433221100998*' => Http::response([
                'id' => '554433221100998',
                'display_phone_number' => '+971 50 999 0001',
                'verified_name' => 'Universal Travel Concierge',
                'quality_rating' => 'GREEN',
                'messaging_limit_tier' => 'TIER_1K',
            ], 200),
            'https://graph.facebook.com/v25.0/998877665544332/message_templates*' => Http::sequence()
                ->push([
                    'data' => [
                        [
                            'id' => 'tpl_meta_101',
                            'name' => 'booking_confirmed_voucher',
                            'status' => 'APPROVED',
                            'category' => 'UTILITY',
                            'language' => 'en_US',
                            'components' => [
                                ['type' => 'HEADER', 'format' => 'DOCUMENT'],
                                ['type' => 'BODY', 'text' => 'Hello {{1}}, your booking #{{4}} for {{2}} on {{3}} is confirmed!'],
                                ['type' => 'FOOTER', 'text' => 'Official Ticket Attached'],
                            ],
                        ],
                    ],
                ], 200)
                ->push([
                    'id' => 'tpl_meta_202',
                    'status' => 'PENDING',
                    'category' => 'UTILITY',
                ], 200),
        ]);

        // 1. Live Health Verification
        $this->actingAs($admin)
            ->postJson(route('admin.whatsapp-cloud.accounts.test', $account->id))
            ->assertOk()
            ->assertJsonPath('success', true);

        $account->refresh();
        $this->assertSame('healthy', $account->last_health_status);
        $this->assertSame('GREEN', $account->quality_rating);
        $this->assertSame('Universal Travel Concierge', $account->verified_name);

        // 2. Sync Templates from Meta
        $this->actingAs($admin)
            ->postJson(route('admin.whatsapp-cloud.templates.sync'), ['account_id' => $account->id])
            ->assertOk()
            ->assertJsonPath('synced', 1)
            ->assertJsonPath('approved', 1);

        $syncedTpl = WhatsappCloudTemplate::where('name', 'booking_confirmed_voucher')->firstOrFail();
        $this->assertSame('DOCUMENT', $syncedTpl->header_format);
        $this->assertSame([1, 2, 3, 4], $syncedTpl->bodyVariableIndices());

        // 3. Create & Submit New Template directly to Meta
        $this->actingAs($admin)->post(route('admin.whatsapp-cloud.templates.store'), [
            'account_id' => $account->id,
            'name' => 'pickup_driver_assigned',
            'language' => 'en_US',
            'category' => 'UTILITY',
            'header_format' => 'NONE',
            'body_text' => 'Hello {{1}}, Captain {{2}} ({{3}}) will pick you up at {{4}}.',
            'variable_examples' => "1=Alex\n2=Tariq\n3=DXB-A1234\n4=3:00 PM",
            'submit_to_meta' => '1',
        ])->assertRedirect();

        $createdTpl = WhatsappCloudTemplate::where('name', 'pickup_driver_assigned')->firstOrFail();
        $this->assertSame('tpl_meta_202', $createdTpl->meta_template_id);
        $this->assertSame('PENDING', $createdTpl->status);
    }

    public function test_webhook_verification_hmac_signature_fail_closed_and_firewall_bypass(): void
    {
        $account = $this->createCloudAccount([
            '_app_secret' => 'strict_hmac_secret_2026',
            '_verify_token' => 'verify_me_token_777',
        ]);

        // Block Meta's simulated IP in IpRule to verify IpFirewallMiddleware bypasses Meta webhooks!
        IpRule::create([
            'ip_address' => '203.0.113.55',
            'mode' => 'block',
            'status' => 'active',
            'reason' => 'Test firewall rule',
        ]);
        Cache::forget(IpRule::CACHE_KEY);

        // 1. Valid GET challenge passes even from a blocked IP
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.55'])
            ->get('/api/v1/webhooks/meta/whatsapp/'.$account->slug.'?hub.mode=subscribe&hub.verify_token=verify_me_token_777&hub.challenge=CHALLENGE_998877')
            ->assertOk()
            ->assertSeeText('CHALLENGE_998877');

        // 2. Wrong verify token -> 403
        $this->get('/api/v1/webhooks/meta/whatsapp/'.$account->slug.'?hub.mode=subscribe&hub.verify_token=WRONG&hub.challenge=123')
            ->assertForbidden();

        // 3. POST without signature -> 403
        $payload = json_encode(['object' => 'whatsapp_business_account', 'entry' => []]);
        $this->call('POST', '/api/v1/webhooks/meta/whatsapp/'.$account->slug, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertForbidden();

        // 4. POST with forged signature -> 403
        $this->call('POST', '/api/v1/webhooks/meta/whatsapp/'.$account->slug, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.str_repeat('a', 64),
        ], $payload)->assertForbidden();

        // 5. POST when account has NO Meta App Secret -> fail-closed 403
        $noSecretAcc = $this->createCloudAccount(['_app_secret' => null, 'is_default' => false]);
        $this->call('POST', '/api/v1/webhooks/meta/whatsapp/'.$noSecretAcc->slug, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', (string) $payload, 'anything'),
        ], $payload)->assertForbidden();

        // 6. POST with authentic HMAC-SHA256 signature -> 200 EVENT_RECEIVED
        $validSig = 'sha256='.hash_hmac('sha256', (string) $payload, 'strict_hmac_secret_2026');
        $this->call('POST', '/api/v1/webhooks/meta/whatsapp/'.$account->slug, [], [], [], [
            'REMOTE_ADDR' => '203.0.113.55',
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $validSig,
        ], $payload)->assertOk()->assertSeeText('EVENT_RECEIVED');
    }

    public function test_inbound_webhook_idempotency_auto_responder_windows_delivery_receipts_and_opt_out(): void
    {
        Mail::fake();
        $account = $this->createCloudAccount(['_app_secret' => 'webhook_secret_live']);

        // Seed universal starter rules (includes Welcome Buttons, After-Hours, EN/AR Pricing Keyword)
        $admin = $this->makeUser('super_admin');
        $this->actingAs($admin)->post(route('admin.whatsapp-cloud.automations.seed'))->assertRedirect();
        $this->assertGreaterThanOrEqual(10, WhatsappAutomationRule::count());

        Http::fake([
            'https://graph.facebook.com/v25.0/554433221100998/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.OUTBOUND_AUTO_001']],
            ], 200),
        ]);

        // 1. Incoming Arabic pricing question from Click-to-WhatsApp Ad referral!
        $inboundBody = json_encode([
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => $account->waba_id,
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'messaging_product' => 'whatsapp',
                        'metadata' => ['phone_number_id' => $account->phone_number_id],
                        'contacts' => [['wa_id' => '971504445566', 'profile' => ['name' => 'Fatima Al Mansoori']]],
                        'messages' => [[
                            'from' => '971504445566',
                            'id' => 'wamid.INBOUND_AR_001',
                            'timestamp' => (string) now()->timestamp,
                            'type' => 'text',
                            'text' => ['body' => 'مرحبا كم السعر للسفاري؟'],
                            'referral' => [
                                'source_url' => 'https://fb.me/ad123',
                                'source_type' => 'ad',
                                'ctwa_clid' => 'ctwa_test_999',
                            ],
                        ]],
                    ],
                ]],
            ]],
        ]);
        $sig1 = 'sha256='.hash_hmac('sha256', (string) $inboundBody, 'webhook_secret_live');

        $this->call('POST', '/api/v1/webhooks/meta/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $sig1,
        ], $inboundBody)->assertOk();

        // Verify conversation, 24h & 72h CTWA windows, auto-created WhatsappInquiry, and auto-reply!
        $conv = WhatsappConversation::where('wa_id', '971504445566')->firstOrFail();
        $this->assertSame('Fatima Al Mansoori', $conv->customer_name);
        $this->assertTrue($conv->hasOpenServiceWindow());
        $this->assertTrue($conv->hasOpenFreeEntryWindow());
        $this->assertNotNull($conv->whatsapp_inquiry_id);
        $this->assertDatabaseHas('whatsapp_inquiries', [
            'id' => $conv->whatsapp_inquiry_id,
            'prospect_source' => 'Meta Click-to-WhatsApp Ad',
        ]);
        $this->assertDatabaseHas('whatsapp_messages', [
            'meta_message_id' => 'wamid.INBOUND_AR_001',
            'direction' => 'inbound',
        ]);
        $this->assertDatabaseHas('whatsapp_messages', [
            'meta_message_id' => 'wamid.OUTBOUND_AUTO_001',
            'direction' => 'outbound',
            'is_automated' => 1,
            'status' => 'sent',
        ]);

        // 2. Duplicate webhook retry with identical wamid MUST be idempotent (zero duplicate rows!)
        $countBefore = WhatsappMessage::count();
        $this->call('POST', '/api/v1/webhooks/meta/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $sig1,
        ], $inboundBody)->assertOk();
        $this->assertSame($countBefore, WhatsappMessage::count());

        // 3. Meta Delivery Status Callback (`read`) updates outbound receipt monotonically
        $statusBody = json_encode([
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => $account->waba_id,
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => $account->phone_number_id],
                        'statuses' => [[
                            'id' => 'wamid.OUTBOUND_AUTO_001',
                            'status' => 'read',
                            'timestamp' => (string) now()->timestamp,
                            'recipient_id' => '971504445566',
                        ]],
                    ],
                ]],
            ]],
        ]);
        $this->call('POST', '/api/v1/webhooks/meta/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', (string) $statusBody, 'webhook_secret_live'),
        ], $statusBody)->assertOk();

        $outMsg = WhatsappMessage::where('meta_message_id', 'wamid.OUTBOUND_AUTO_001')->firstOrFail();
        $this->assertSame('read', $outMsg->status);
        $this->assertNotNull($outMsg->read_at);
        $this->assertNotNull($outMsg->delivered_at);

        // 4. Customer sends STOP -> opted_out = true, blocking future automated sends
        $stopBody = json_encode([
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => $account->waba_id,
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => $account->phone_number_id],
                        'messages' => [[
                            'from' => '971504445566',
                            'id' => 'wamid.INBOUND_STOP_002',
                            'timestamp' => (string) now()->timestamp,
                            'type' => 'text',
                            'text' => ['body' => 'STOP'],
                        ]],
                    ],
                ]],
            ]],
        ]);
        $this->call('POST', '/api/v1/webhooks/meta/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', (string) $stopBody, 'webhook_secret_live'),
        ], $stopBody)->assertOk();

        $conv->refresh();
        $this->assertTrue($conv->opted_out);

        // Non-transactional send is cleanly blocked for opted-out user
        $blockedSend = app(WhatsappCloudApiService::class)->sendTextMessage($account, '+971504445566', 'Promo offer');
        $this->assertFalse($blockedSend['success']);
        $this->assertStringContainsString('opted out', strtolower((string) $blockedSend['error']));
    }

    public function test_outbound_24h_window_guard_and_booking_confirmation_with_pdf_voucher_upload(): void
    {
        Mail::fake();
        $account = $this->createCloudAccount();
        $api = app(WhatsappCloudApiService::class);

        Http::fake([
            'https://graph.facebook.com/v25.0/554433221100998/media' => Http::response([
                'id' => 'MEDIA_PDF_VOUCHER_888',
            ], 200),
            'https://graph.facebook.com/v25.0/554433221100998/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.BOOKING_CONF_888']],
            ], 200),
        ]);

        // 1. Free-form text outside 24h window MUST be rejected cleanly before hitting Meta
        $rejected = $api->sendTextMessage($account, '+971507778899', 'Hello cold message');
        $this->assertFalse($rejected['success']);
        $this->assertStringContainsString('24-hour', (string) $rejected['error']);
        Http::assertNothingSent();

        // 2. Setup Approved DOCUMENT Template + Booking Confirmation Rule + Admin Team Alert Rule
        $voucherTpl = WhatsappCloudTemplate::create([
            'account_id' => $account->id,
            'name' => 'booking_confirmed_voucher',
            'language' => 'en_US',
            'category' => 'UTILITY',
            'status' => 'APPROVED',
            'header_format' => 'DOCUMENT',
            'body_text' => 'Hello {{1}}, your booking #{{4}} for {{2}} on {{3}} is confirmed!',
            'is_active' => true,
        ]);

        $adminTpl = WhatsappCloudTemplate::create([
            'account_id' => $account->id,
            'name' => 'admin_new_booking_alert',
            'language' => 'en_US',
            'category' => 'UTILITY',
            'status' => 'APPROVED',
            'header_format' => 'NONE',
            'body_text' => 'New Booking #{{1}} by {{2}} for {{3}} (AED {{4}})',
            'is_active' => true,
        ]);

        WhatsappAutomationRule::create([
            'account_id' => $account->id,
            'name' => 'Booking Confirmation + PDF Voucher',
            'slug' => 'test-booking-voucher',
            'direction' => 'outbound',
            'trigger_event' => 'booking_confirmed',
            'response_mode' => 'template',
            'template_id' => $voucherTpl->id,
            'template_variable_map_json' => ['1' => '{guest_name}', '2' => '{tour_name}', '3' => '{tour_date}', '4' => '{reference}'],
            'attach_booking_voucher_pdf' => true,
            'recipient_scope' => 'customer',
            'is_active' => true,
        ]);

        WhatsappAutomationRule::create([
            'account_id' => $account->id,
            'name' => 'Admin New Booking Alert',
            'slug' => 'test-admin-booking',
            'direction' => 'outbound',
            'trigger_event' => 'admin_alert_new_booking',
            'response_mode' => 'template',
            'template_id' => $adminTpl->id,
            'template_variable_map_json' => ['1' => '{reference}', '2' => '{guest_name}', '3' => '{tour_name}', '4' => '{total_aed}'],
            'recipient_scope' => 'admin_team',
            'is_active' => true,
        ]);

        $tour = Tour::create([
            'name' => 'Evening Desert Safari Dubai',
            'slug' => 'evening-desert-safari-dubai',
            'starting_price' => 150,
            'status' => 'active',
        ]);
        $tier = Tier::create(['name' => 'Premium', 'slug' => 'premium', 'code' => 'premium', 'display_name' => 'Premium Safari']);

        $booking = Booking::create([
            'reference' => 'DDT261230VCH01',
            'tour_id' => $tour->id,
            'tier_id' => $tier->id,
            'tour_name' => $tour->name,
            'tier_name' => 'Premium Safari',
            'name' => 'Sarah Connor',
            'email' => 'sarah@example.com',
            'phone' => '+971507778899',
            'tour_date' => now()->addDays(2)->toDateString(),
            'adults' => 2,
            'children' => 0,
            'subtotal' => 300,
            'total' => 300,
            'payment_method' => 'cash',
            'payment_status' => 'unpaid',
            'balance_due' => 300,
            'status' => 'confirmed',
        ]);

        app(NotificationManagementService::class)->notifyBookingConfirmed($booking);

        // Verify live PDF upload to /media AND DOCUMENT template message AND Admin alert!
        Http::assertSent(fn ($req) => str_contains($req->url(), '/v25.0/554433221100998/media'));
        Http::assertSent(function ($req): bool {
            if (! str_contains($req->url(), '/v25.0/554433221100998/messages')) {
                return false;
            }
            $data = $req->data();

            return ($data['to'] ?? '') === '971507778899'
                && ($data['template']['name'] ?? '') === 'booking_confirmed_voucher'
                && ($data['template']['components'][0]['parameters'][0]['document']['id'] ?? '') === 'MEDIA_PDF_VOUCHER_888';
        });
        Http::assertSent(function ($req): bool {
            if (! str_contains($req->url(), '/v25.0/554433221100998/messages')) {
                return false;
            }
            $data = $req->data();

            return ($data['to'] ?? '') === '971509998877'
                && ($data['template']['name'] ?? '') === 'admin_new_booking_alert';
        });
    }

    public function test_lifecycle_hooks_driver_dispatch_commands_and_synthetic_suppression(): void
    {
        Mail::fake();
        $admin = $this->makeUser('super_admin');
        $account = $this->createCloudAccount();

        $genericTpl = WhatsappCloudTemplate::create([
            'account_id' => $account->id,
            'name' => 'universal_notification',
            'language' => 'en_US',
            'category' => 'UTILITY',
            'status' => 'APPROVED',
            'header_format' => 'NONE',
            'body_text' => 'Update for {{1}}: {{2}}',
            'is_active' => true,
        ]);

        foreach ([
            ['driver_assigned_guest', 'customer'],
            ['driver_assigned_captain', 'driver'],
            ['pickup_reminder_24h', 'customer'],
            ['abandoned_checkout_recovery', 'customer'],
            ['post_tour_review_request', 'customer'],
        ] as [$event, $scope]) {
            WhatsappAutomationRule::create([
                'account_id' => $account->id,
                'name' => 'Rule '.$event,
                'slug' => 'rule-'.$event,
                'direction' => 'outbound',
                'trigger_event' => $event,
                'response_mode' => 'template',
                'template_id' => $genericTpl->id,
                'template_variable_map_json' => ['1' => '{guest_name}', '2' => '{reference}'],
                'recipient_scope' => $scope,
                'is_active' => true,
            ]);
        }

        Http::fake([
            'https://graph.facebook.com/v25.0/554433221100998/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.LIFECYCLE_OK']],
            ], 200),
        ]);

        $tour = Tour::create(['name' => 'Morning Safari', 'slug' => 'morning-safari', 'starting_price' => 140, 'status' => 'active']);
        $vehicle = Vehicle::create(['model_name' => 'Toyota Land Cruiser', 'plate_number' => 'DXB-9001', 'passenger_capacity' => 6, 'status' => 'active']);
        $driver = Driver::create(['name' => 'Captain Tariq', 'phone' => '+971506667788', 'default_vehicle_id' => $vehicle->id, 'status' => 'active']);

        // 1. Driver Assignment triggers BOTH Guest & Captain Cloud API messages
        $pickupBooking = Booking::create([
            'reference' => 'DDT261230DRV01',
            'tour_id' => $tour->id,
            'tour_name' => $tour->name,
            'name' => 'Liam Guest',
            'email' => 'liam@guesttest.org',
            'phone' => '+971501119988',
            'tour_date' => now('Asia/Dubai')->addDay()->toDateString(),
            'adults' => 2,
            'subtotal' => 280,
            'total' => 280,
            'status' => 'confirmed',
            'payment_status' => 'paid',
        ]);

        $this->actingAs($admin)->post(route('admin.operations.assign-driver', $pickupBooking->id), [
            'driver_id' => $driver->id,
            'vehicle_id' => $vehicle->id,
            'pickup_time_slot' => '08:00 AM - 08:30 AM',
        ])->assertRedirect();

        Http::assertSent(fn ($r) => ($r->data()['to'] ?? '') === '971501119988');
        Http::assertSent(fn ($r) => ($r->data()['to'] ?? '') === '971506667788');

        // 2. Pickup Reminder Command triggers pickup_reminder_24h
        Artisan::call('tours:send-pickup-reminders');
        $pickupBooking->refresh();
        $this->assertNotNull($pickupBooking->pickup_reminder_sent_at);

        // 3. Abandoned Checkout Recovery Command triggers abandoned_checkout_recovery
        $draftBooking = Booking::create([
            'reference' => 'DDT261230DRF01',
            'tour_id' => $tour->id,
            'tour_name' => $tour->name,
            'name' => 'Emma Draft',
            'email' => 'emma@guesttest.org',
            'phone' => '+971502223344',
            'tour_date' => now()->addDays(5)->toDateString(),
            'adults' => 2,
            'subtotal' => 280,
            'total' => 280,
            'status' => 'draft',
            'payment_status' => 'unpaid',
            'payment_method' => 'card',
        ]);
        $draftBooking->forceFill(['created_at' => now()->subHours(3)])->saveQuietly();
        Artisan::call('bookings:recover-abandoned');
        Http::assertSent(fn ($r) => ($r->data()['to'] ?? '') === '971502223344');

        // 4. Post-Tour Review Request Command triggers post_tour_review_request
        $completedBooking = Booking::create([
            'reference' => 'DDT261230REV01',
            'tour_id' => $tour->id,
            'tour_name' => $tour->name,
            'name' => 'Noah Completed',
            'email' => 'noah@guesttest.org',
            'phone' => '+971503334455',
            'tour_date' => now('Asia/Dubai')->subDay()->toDateString(),
            'adults' => 2,
            'subtotal' => 280,
            'total' => 280,
            'status' => 'completed',
            'payment_status' => 'paid',
        ]);
        Artisan::call('tours:send-review-requests');
        Http::assertSent(fn ($r) => ($r->data()['to'] ?? '') === '971503334455');

        // 5. Synthetic Visitor Session MUST suppress all outbound WhatsApp Cloud API calls!
        Http::fake(); // fresh spy
        $suppressed = (new SyntheticVisitorSession)->runIsolated(function () use ($account): array {
            return app(WhatsappCloudApiService::class)->sendTemplateMessage($account, '+971505556677', 'universal_notification', 'en_US', ['Sim', 'Test']);
        }, ['mail_mode' => 'suppressed']);
        $this->assertFalse($suppressed['success']);
        Http::assertNothingSent();
    }

    public function test_meta_graph_api_defaults_to_v25_0_while_preserving_v24_override(): void
    {
        Setting::where('setting_key', 'meta_graph_version')->delete();
        $capi = app(MetaCapiService::class);
        $this->assertSame('v25.0', $capi->resolveGraphVersion());

        Setting::setVal('meta_graph_version', 'v24.0');
        $this->assertSame('v24.0', $capi->resolveGraphVersion());
    }

    public function test_manual_send_records_staff_sender_cascade_deletes_cleanly_and_paused_webhook_records_inbound(): void
    {
        Mail::fake();
        $admin = $this->makeUser('super_admin');
        $account = $this->createCloudAccount(['_app_secret' => 'paused_webhook_secret']);

        $tpl = WhatsappCloudTemplate::create([
            'account_id' => $account->id,
            'name' => 'direct_agent_ping',
            'language' => 'en_US',
            'category' => 'UTILITY',
            'status' => 'APPROVED',
            'header_format' => 'NONE',
            'body_text' => 'Hi {{1}}, your advisor is ready!',
            'is_active' => true,
        ]);

        $rule = WhatsappAutomationRule::create([
            'account_id' => $account->id,
            'name' => 'Linked Template Rule',
            'slug' => 'linked-tpl-rule',
            'direction' => 'outbound',
            'trigger_event' => 'website_whatsapp_lead',
            'response_mode' => 'template',
            'template_id' => $tpl->id,
            'is_active' => true,
        ]);

        Http::fake([
            'https://graph.facebook.com/v25.0/554433221100998/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.MANUAL_AGENT_001']],
            ], 200),
        ]);

        // 1. Direct manual template send from Admin CMS records exact staff user `sent_by`!
        $this->actingAs($admin)->postJson(route('admin.whatsapp-cloud.send'), [
            'account_id' => $account->id,
            'recipient_phone' => '+971508889900',
            'customer_name' => 'Nadia Direct',
            'send_mode' => 'template',
            'template_id' => $tpl->id,
            'template_params' => ['Nadia'],
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertDatabaseHas('whatsapp_messages', [
            'meta_message_id' => 'wamid.MANUAL_AGENT_001',
            'sent_by' => $admin->id,
            'is_automated' => 0,
        ]);

        // 2. Pause account: unified webhook still returns 200 & records inbound message without outbound auto-reply
        $account->update(['is_active' => false]);
        $inboundBody = json_encode([
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => $account->waba_id,
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => $account->phone_number_id],
                        'messages' => [[
                            'from' => '971508889900',
                            'id' => 'wamid.PAUSED_INBOUND_001',
                            'timestamp' => (string) now()->timestamp,
                            'type' => 'text',
                            'text' => ['body' => 'Hello while paused'],
                        ]],
                    ],
                ]],
            ]],
        ]);
        $this->call('POST', '/api/v1/webhooks/meta/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', (string) $inboundBody, 'paused_webhook_secret'),
        ], $inboundBody)->assertOk()->assertSeeText('EVENT_RECEIVED');

        $this->assertDatabaseHas('whatsapp_messages', [
            'meta_message_id' => 'wamid.PAUSED_INBOUND_001',
            'direction' => 'inbound',
        ]);

        // 3. Deleting template safely pauses & detaches linked automation rule
        $this->actingAs($admin)->delete(route('admin.whatsapp-cloud.templates.destroy', $tpl->id))->assertRedirect();
        $rule->refresh();
        $this->assertNull($rule->template_id);
        $this->assertFalse($rule->is_active);

        // 4. Deleting account cleans up all child conversations, messages, templates & detaches rules
        $this->actingAs($admin)->delete(route('admin.whatsapp-cloud.accounts.destroy', $account->id))->assertRedirect();
        $this->assertSame(0, WhatsappBusinessAccount::where('id', $account->id)->count());
        $this->assertSame(0, WhatsappConversation::where('account_id', $account->id)->count());
        $this->assertSame(0, WhatsappMessage::where('account_id', $account->id)->count());
        $this->assertSame(0, WhatsappCloudTemplate::where('account_id', $account->id)->count());
        $rule->refresh();
        $this->assertNull($rule->account_id);
        $this->assertFalse($rule->is_active);
    }
}
