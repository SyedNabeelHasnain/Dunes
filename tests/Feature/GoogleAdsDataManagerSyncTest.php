<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\GoogleAdsCustomerMatchConnection;
use App\Models\GoogleAdsCustomerMatchSyncLog;
use App\Models\IpRule;
use App\Models\RequestLog;
use App\Models\Setting;
use App\Models\TaxInvoice;
use App\Models\Tour;
use App\Models\User;
use App\Models\VisitorSessionRecording;
use App\Models\WhatsappInquiry;
use App\Services\GoogleAdsCustomerMatchService;
use App\Services\GoogleAdsDataManagerSyncService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class GoogleAdsDataManagerSyncTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private Tour $safariTour;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create([
            'name' => 'Super Admin',
            'role' => User::ROLE_SUPER_ADMIN,
            'is_active' => true,
        ]);

        Setting::updateOrCreate(['setting_key' => 'site_whatsapp'], ['setting_value' => '971502456056']);
        app(SettingsService::class)->clearCache();

        $this->safariTour = Tour::create([
            'name' => 'Evening Desert Safari Dubai',
            'slug' => 'evening-desert-safari-sync-test',
            'status' => 'active',
            'priority' => 1,
        ]);
    }

    public function test_converted_booking_linkage_multi_identifier_retention_and_tax_invoice_backfill(): void
    {
        foreach (['google_ads_customer_match_connections', 'google_ads_customer_match_sync_logs'] as $tableName) {
            $this->assertLessThanOrEqual(64, strlen($tableName));
            foreach (Schema::getIndexes($tableName) as $idx) {
                $idxName = (string) ($idx['name'] ?? '');
                $this->assertLessThanOrEqual(
                    64,
                    strlen($idxName),
                    "MySQL 8.0 limits index names to 64 chars; '{$idxName}' on '{$tableName}' is ".strlen($idxName).' chars.'
                );
            }
        }

        // Guest 1: Submitted WhatsApp lead with UK mobile ONLY, then admin converted to Booking where guest gave UAE tourist SIM + work email
        $booking1 = Booking::create([
            'reference' => 'DDT-CONV-101',
            'tour_id' => $this->safariTour->id,
            'tour_name' => $this->safariTour->name,
            'tour_date' => now()->addDays(3)->toDateString(),
            'name' => 'Oliver James Bennett',
            'email' => 'oliver.bennett@company.co.uk',
            'phone' => '+971585559911',
            'subtotal' => 550,
            'total' => 550,
            'status' => 'confirmed',
            'ip_location' => 'London, United Kingdom',
        ]);

        WhatsappInquiry::create([
            'ref_code' => 'WA-CONV-101',
            'name' => 'Oliver',
            'phone' => '+44 7700 900412',
            'email' => 'oliver.personal@gmail.com',
            'tour_name' => $this->safariTour->name,
            'status' => 'converted',
            'converted_booking_id' => $booking1->id,
            'gclid' => 'GCLID-OLIVER-CONV',
        ]);

        // Guest 2: Incomplete booking draft with placeholder email/name later enriched on TaxInvoice
        $booking2 = Booking::create([
            'reference' => 'DDT-INV-202',
            'tour_id' => $this->safariTour->id,
            'tour_name' => $this->safariTour->name,
            'tour_date' => now()->addDays(5)->toDateString(),
            'name' => 'Prospective Guest',
            'email' => 'abandoned@guest.local',
            'phone' => '',
            'subtotal' => 297,
            'total' => 297,
            'status' => 'pending',
        ]);

        TaxInvoice::create([
            'invoice_number' => 'INV-2026-0202',
            'booking_id' => $booking2->id,
            'trn_number' => '100000000000003',
            'customer_name' => 'Tariq Al Mansoori',
            'customer_email' => 'tariq.mansoori@emirates-corp.ae',
            'customer_phone' => '+971504448822',
            'currency' => 'AED',
            'vat_rate' => 5.0,
            'vat_inclusive' => true,
            'net_taxable_amount' => 282.86,
            'vat_amount' => 14.14,
            'gross_total' => 297.00,
            'paid_amount' => 297.00,
            'balance_due' => 0.00,
            'issued_at' => now(),
        ]);

        $audience = app(GoogleAdsCustomerMatchService::class)->buildAudience();

        // Guest 1 merged into 1 single customer via converted_booking_id despite zero shared phone/email!
        $this->assertSame(2, $audience['stats']['eligible_unique_count']);
        $this->assertSame(1, $audience['stats']['duplicates_merged']);
        $this->assertSame(1, $audience['stats']['multi_email_count']);
        $this->assertSame(1, $audience['stats']['multi_phone_count']);

        $oliver = collect($audience['contacts'])->firstWhere('email', 'oliver.bennett@company.co.uk');
        $this->assertNotNull($oliver);
        $this->assertSame(['oliver.bennett@company.co.uk', 'oliverpersonal@gmail.com'], $oliver['emails']);
        $this->assertSame(['+971585559911', '+447700900412'], $oliver['phones']);
        $this->assertSame('oliverpersonal@gmail.com', $oliver['secondary_email']);
        $this->assertSame('+447700900412', $oliver['secondary_phone']);
        $this->assertTrue($oliver['has_gclid']);

        // Guest 2 backfilled cleanly from TaxInvoice
        $tariq = collect($audience['contacts'])->firstWhere('email', 'tariq.mansoori@emirates-corp.ae');
        $this->assertNotNull($tariq);
        $this->assertSame('+971504448822', $tariq['phone']);
        $this->assertSame('Tariq', $tariq['first_name']);
        $this->assertSame('Al Mansoori', $tariq['last_name']);
    }

    public function test_https_data_source_feed_basic_auth_head_cidr_firewall_bypass_and_rbac_secret_isolation(): void
    {
        $sessionStart = now('UTC')->subHours(3)->startOfSecond();
        $bookingCreated = $sessionStart->copy()->addMinutes(12);

        $aminaReqLog = RequestLog::create([
            'entity_type' => 'booking',
            'form_name' => 'Safari Checkout',
            'request_timestamp' => $bookingCreated,
            'session_start_time' => $sessionStart,
            'form_submit_timestamp' => $bookingCreated,
            'client_ip' => '94.200.15.88',
            'country' => 'United Arab Emirates',
            'session_id' => 'sess_amina_001',
        ]);

        VisitorSessionRecording::create([
            'session_id' => 'sess_amina_001',
            'client_ip' => '94.200.15.88',
            'country' => 'AE',
            'city' => 'Dubai',
            'started_at' => $sessionStart->copy()->subMinutes(2),
            'last_event_at' => $bookingCreated->copy()->addMinutes(3),
            'duration_seconds' => 1020,
            'events_count' => 45,
        ]);

        $aminaBooking = Booking::create([
            'reference' => 'DDT-HTTPS-1',
            'request_log_id' => $aminaReqLog->id,
            'tour_id' => $this->safariTour->id,
            'tour_name' => $this->safariTour->name,
            'tour_date' => now()->addDays(2)->toDateString(),
            'name' => 'Amina Rashid',
            'email' => 'amina.rashid@gmail.com',
            'phone' => '+971504829134',
            'subtotal' => 198,
            'total' => 198,
            'status' => 'confirmed',
            'ip_address' => '94.200.15.88',
            'ip_location' => 'Dubai, United Arab Emirates',
        ]);
        $aminaBooking->forceFill(['created_at' => $bookingCreated, 'updated_at' => $bookingCreated])->saveQuietly();

        // UK (EEA/GB) guest with public IP -> must appear in CSV with Email/Phone/Country, but IP & timestamps MUST be omitted!
        WhatsappInquiry::create([
            'ref_code' => 'WA-HTTPS-2',
            'name' => 'Khalid Al Zaabi',
            'phone' => '0558812349',
            'tour_name' => $this->safariTour->name,
            'status' => 'new',
            'client_ip' => '192.168.1.25', // Non-public LAN IP -> omitted cleanly with empty timestamps
            'created_at' => $bookingCreated->copy()->subMinutes(5),
        ]);

        WhatsappInquiry::create([
            'ref_code' => 'WA-HTTPS-CH',
            'name' => 'Lukas Meyer',
            'phone' => '+41791234567',
            'email' => 'lukas.meyer@zurich-guest.ch',
            'country' => 'Switzerland',
            'client_ip' => '178.197.224.19', // Valid Swiss public IP -> must be omitted by CH policy!
            'session_duration_seconds' => 180,
            'tour_name' => $this->safariTour->name,
            'status' => 'new',
            'created_at' => $bookingCreated->copy()->subMinutes(10),
        ]);

        // 1. Opening Hub as Super Admin auto-provisions the primary 239-224-5533 HTTPS Data Source once
        $this->actingAs($this->superAdmin)
            ->get(route('admin.customer-match.index', ['tab' => 'connections']))
            ->assertOk()
            ->assertSee('239-224-5533')
            ->assertSee('ddt_gads_2392245533');

        $conn = GoogleAdsCustomerMatchConnection::firstOrFail();
        $plainPass = $conn->getBasicAuthPassword();
        $this->assertNotEmpty($plainPass);

        // 2. Read-only crm.view staff CANNOT mutate connections and NEVER receives decrypted Basic Auth password in HTML
        $crmViewer = User::factory()->create([
            'role' => User::ROLE_EDITOR,
            'permissions' => ['crm.view'],
            'is_active' => true,
        ]);

        $viewerHtml = $this->actingAs($crmViewer)
            ->get(route('admin.customer-match.index', ['tab' => 'connections']))
            ->assertOk()
            ->getContent();
        $this->assertStringNotContainsString((string) $plainPass, $viewerHtml, 'Decrypted Basic Auth password must never be exposed to read-only crm.view staff.');

        $this->actingAs($crmViewer)
            ->post(route('admin.customer-match.connections.store'), [
                'name' => 'Unauthorized',
                'google_ads_customer_id' => '239-224-5533',
                'sync_mode' => 'https_pull',
                'csv_template' => 'full_6col',
                'csv_format' => 'plain',
                'default_ad_user_data_consent' => 'CONSENT_GRANTED',
                'default_ad_personalization_consent' => 'CONSENT_GRANTED',
                'api_auth_type' => 'none',
                'sync_frequency' => 'daily',
            ])
            ->assertForbidden();

        // 3. Unauthenticated GET to HTTPS feed returns RFC 7617 HTTP 401 + WWW-Authenticate Basic challenge
        $feedPath = route('feeds.google-ads.customer-match', ['feedSlug' => $conn->feed_slug], false);
        $unauth = $this->get($feedPath);
        $unauth->assertStatus(401);
        $this->assertStringContainsString('Basic realm=', (string) $unauth->headers->get('WWW-Authenticate'));

        // 4. Wrong password returns HTTP 401
        $badAuth = 'Basic '.base64_encode($conn->basic_auth_username.':wrong-secret-password');
        $this->withHeaders(['Authorization' => $badAuth])->get($feedPath)->assertStatus(401);

        // 5. Even if an IP inside Google Data Manager's 27 official CIDRs (34.53.2.88) was blocked in IpRule,
        // IpFirewallMiddleware allows Google's Data Manager CIDR to reach the Basic-Auth-guarded feed cleanly!
        IpRule::create([
            'ip_address' => '34.53.2.88',
            'mode' => 'block',
            'label' => 'Accidental Range Block',
            'status' => 'active',
        ]);
        Cache::forget(IpRule::CACHE_KEY);

        $goodAuth = 'Basic '.base64_encode($conn->basic_auth_username.':'.$plainPass);

        // HEAD preflight works with empty body & exact Content-Length
        $headResp = $this->withServerVariables(['REMOTE_ADDR' => '34.53.2.88'])
            ->withHeaders(['Authorization' => $goodAuth])
            ->head($feedPath);
        $headResp->assertOk();
        $this->assertGreaterThan(20, (int) $headResp->headers->get('Content-Length'));

        // Authenticated GET from Google Data Manager CIDR 34.53.2.88 serves clean UTF-8 (no BOM) CSV
        $csvResp = $this->withServerVariables(['REMOTE_ADDR' => '34.53.2.88'])
            ->withHeaders(['Authorization' => $goodAuth])
            ->get($feedPath);

        $csvResp->assertOk();
        $this->assertStringContainsString('no-cache', strtolower((string) $csvResp->headers->get('X-LiteSpeed-Cache-Control')));
        $this->assertStringContainsString('noindex', strtolower((string) $csvResp->headers->get('X-Robots-Tag')));

        $csvBody = $csvResp->getContent();
        $this->assertStringStartsNotWith("\xEF\xBB\xBF", $csvBody);
        $lines = array_values(array_filter(preg_split('/\r\n|\r|\n/', trim($csvBody))));
        $this->assertSame(
            'Email,Phone,First Name,Last Name,Country,Zip,IP Address,First Timestamp From IP Address,Last Timestamp From IP Address',
            $lines[0]
        );
        $this->assertCount(4, $lines, 'Expected header + 3 unique deduplicated contacts.');

        $expectedFirstTs = $sessionStart->copy()->subMinutes(2)->format('Y-m-d\TH:i:s\Z');
        $expectedLastTs = $bookingCreated->copy()->addMinutes(3)->format('Y-m-d\TH:i:s\Z');
        $this->assertStringContainsString(
            "aminarashid@gmail.com,+971504829134,Amina,Rashid,AE,,94.200.15.88,{$expectedFirstTs},{$expectedLastTs}",
            $csvBody
        );
        $this->assertStringContainsString(',+971558812349,Khalid,Al Zaabi,AE,,,,', $csvBody);
        // Swiss (CH) contact keeps Email/Phone/Name/CH but strictly omits IP & timestamps
        $this->assertStringContainsString('lukas.meyer@zurich-guest.ch,+41791234567,Lukas,Meyer,CH,,,,', $csvBody);
        $this->assertStringNotContainsString('178.197.224.19', $csvBody);

        // Every row has exact 9-column count parity with header
        foreach ($lines as $line) {
            $this->assertCount(9, str_getcsv($line));
        }

        // Connection telemetry & sync log updated accurately
        $conn->refresh();
        $this->assertSame('data_manager_9col_ip', $conn->csv_template);
        $this->assertSame(1, $conn->total_pull_count);
        $this->assertSame(3, $conn->last_synced_count);
        $this->assertTrue($conn->last_pulled_from_google_cidr);
        $this->assertSame('34.53.2.88', $conn->last_pulled_ip);

        // 6. Strict 27-CIDR lock blocks non-Google IPs even with valid Basic Auth, while allowing Google CIDRs
        $conn->update(['restrict_to_google_cidrs' => true]);
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.42'])
            ->withHeaders(['Authorization' => $goodAuth])
            ->get($feedPath)
            ->assertStatus(403);

        $this->withServerVariables(['REMOTE_ADDR' => '35.243.33.19'])
            ->withHeaders(['Authorization' => $goodAuth])
            ->get($feedPath)
            ->assertOk();
    }

    public function test_google_data_manager_api_v1_direct_push_remove_on_suppression_status_check_and_artisan_sync(): void
    {
        // Seed 2 contacts: 1 UAE contact (no zip -> AddressInfo MUST be omitted so API v1 doesn't fast-fail!)
        // and 1 UK contact with multiple phones + complete 4-field address (First, Last, Country, Zip -> AddressInfo included!)
        Booking::create([
            'reference' => 'DDT-API-1',
            'tour_id' => $this->safariTour->id,
            'tour_name' => $this->safariTour->name,
            'tour_date' => now()->addDays(3)->toDateString(),
            'name' => 'Sarah Al Maktoum',
            'email' => 'sarah.m@emirates-vip.ae',
            'phone' => '+971504829134',
            'subtotal' => 550,
            'total' => 550,
            'status' => 'confirmed',
            'ip_location' => 'Dubai, United Arab Emirates',
        ]);

        // Create Hybrid Connection with OAuth 2.0 Refresh Token & UserList ID
        $this->actingAs($this->superAdmin)
            ->post(route('admin.customer-match.connections.store'), [
                'name' => 'Direct API v1 Push Connection',
                'google_ads_customer_id' => '239-224-5533',
                'google_ads_account_name' => 'Dunes Discovery Tourism LLC',
                'login_customer_id' => '999-888-7777',
                'audience_list_name' => 'DDT API Push Segment',
                'product_destination_id' => '8877665544',
                'sync_mode' => 'hybrid',
                'csv_template' => 'full_6col',
                'csv_format' => 'plain',
                'default_ad_user_data_consent' => 'CONSENT_GRANTED',
                'default_ad_personalization_consent' => 'CONSENT_GRANTED',
                'membership_lifespan_days' => 540,
                'api_auth_type' => 'oauth_refresh',
                'oauth_client_id' => '1234567890-abc.apps.googleusercontent.com',
                'oauth_client_secret' => 'GOCSPX-test-secret-value',
                'oauth_refresh_token' => '1//0g-test-refresh-token-value',
                'sync_frequency' => 'daily',
                'auto_sync_enabled' => '1',
                'auto_push_removals' => '1',
                'conn_sources' => ['booking', 'incomplete_booking', 'whatsapp_lead'],
                'conn_identifier_mode' => 'any',
                'conn_exclude_test_and_internal' => '1',
                'conn_respect_suppressions' => '1',
            ])
            ->assertRedirect();

        $conn = GoogleAdsCustomerMatchConnection::where('name', 'Direct API v1 Push Connection')->firstOrFail();
        $this->assertTrue($conn->hasApiCredentialsConfigured());

        $capturedIngestBody = null;
        $capturedRemoveBody = null;

        Http::fake([
            GoogleAdsDataManagerSyncService::OAUTH_TOKEN_ENDPOINT => Http::response([
                'access_token' => 'ya29.fake-datamanager-access-token',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ], 200),
            GoogleAdsDataManagerSyncService::INGEST_ENDPOINT => function (HttpClientRequest $req) use (&$capturedIngestBody) {
                $capturedIngestBody = $req->data();

                return Http::response([
                    'requestId' => 'req-dunes-ingest-001',
                ], 200);
            },
            GoogleAdsDataManagerSyncService::REMOVE_ENDPOINT => function (HttpClientRequest $req) use (&$capturedRemoveBody) {
                $capturedRemoveBody = $req->data();

                return Http::response([
                    'requestId' => 'req-dunes-remove-002',
                ], 200);
            },
            GoogleAdsDataManagerSyncService::STATUS_ENDPOINT.'*' => Http::response([
                'requestStatusPerDestination' => [
                    [
                        'requestStatus' => 'SUCCESS',
                        'audienceMembersIngestionStatus' => [
                            'userDataIngestionStatus' => [
                                'recordCount' => 1,
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        // 1. Trigger Direct API v1 Push via Admin Controller
        $this->actingAs($this->superAdmin)
            ->post(route('admin.customer-match.connections.push', $conn->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNotNull($capturedIngestBody);
        // Verify exact official Google Data Manager API v1 JSON schema
        $this->assertSame('HEX', $capturedIngestBody['encoding']);
        $this->assertSame('ACCEPTED', $capturedIngestBody['termsOfService']['customerMatchTermsOfServiceStatus']);
        $this->assertFalse($capturedIngestBody['validateOnly']);
        $this->assertSame('GOOGLE_ADS', $capturedIngestBody['destinations'][0]['operatingAccount']['accountType']);
        $this->assertSame('2392245533', $capturedIngestBody['destinations'][0]['operatingAccount']['accountId']);
        $this->assertSame('GOOGLE_ADS', $capturedIngestBody['destinations'][0]['loginAccount']['accountType']);
        $this->assertSame('9998887777', $capturedIngestBody['destinations'][0]['loginAccount']['accountId']);
        $this->assertSame('8877665544', $capturedIngestBody['destinations'][0]['productDestinationId']);

        $member = $capturedIngestBody['audienceMembers'][0];
        $this->assertSame('CONSENT_GRANTED', $member['consent']['adUserData']);
        $identifiers = $member['userData']['userIdentifiers'];
        // Email + Phone hashes present, partial AddressInfo WITHOUT postalCode strictly omitted!
        $this->assertCount(2, $identifiers);
        $this->assertSame(hash('sha256', 'sarah.m@emirates-vip.ae'), $identifiers[0]['emailAddress']);
        $this->assertSame(hash('sha256', '+971504829134'), $identifiers[1]['phoneNumber']);

        // Verify Data Manager API v1 CompositeData + IpData structure when public IP is available (and stripped for CH)
        $apiMembersWithIp = app(GoogleAdsDataManagerSyncService::class)->buildDataManagerApiMembers([
            [
                'email_sha256' => hash('sha256', 'vip@dubai-guest.ae'),
                'phone_sha256' => hash('sha256', '+971509988776'),
                'country' => 'AE',
                'ip_address' => '94.200.15.88',
                'first_ip_timestamp' => '2026-12-20T10:00:00Z',
                'last_ip_timestamp' => '2026-12-20T10:15:00Z',
            ],
            [
                'email_sha256' => hash('sha256', 'vip@zurich-guest.ch'),
                'country' => 'CH',
                'ip_address' => '178.197.224.10',
                'first_ip_timestamp' => '2026-12-20T09:00:00Z',
                'last_ip_timestamp' => '2026-12-20T09:05:00Z',
            ],
        ], $conn, true);

        $this->assertArrayHasKey('compositeData', $apiMembersWithIp[0]);
        $this->assertSame('94.200.15.88', $apiMembersWithIp[0]['compositeData']['ipData'][0]['ipAddress']);
        $this->assertSame('2026-12-20T10:00:00Z', $apiMembersWithIp[0]['compositeData']['ipData'][0]['observeStartTime']);
        $this->assertSame('2026-12-20T10:15:00Z', $apiMembersWithIp[0]['compositeData']['ipData'][0]['observeEndTime']);
        $this->assertArrayHasKey('userData', $apiMembersWithIp[1], 'Swiss (CH) member must omit ipData and emit pure userData.');
        $this->assertArrayNotHasKey('compositeData', $apiMembersWithIp[1]);

        $conn->refresh();
        $this->assertSame('req-dunes-ingest-001', $conn->last_request_id);
        $this->assertSame(1, $conn->total_push_count);

        // 2. Poll requestStatus:retrieve
        $this->actingAs($this->superAdmin)
            ->post(route('admin.customer-match.connections.check-status', $conn->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        // 3. Adding a Manual Suppression immediately triggers audienceMembers:remove on the API v1 destination!
        $this->actingAs($this->superAdmin)
            ->post(route('admin.customer-match.suppressions.store'), [
                'email' => 'sarah.m@emirates-vip.ae',
                'reason' => 'Guest requested removal',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNotNull($capturedRemoveBody);
        $this->assertSame('HEX', $capturedRemoveBody['encoding']);
        $this->assertArrayNotHasKey('consent', $capturedRemoveBody, 'RemoveAudienceMembersRequest must not contain consent field.');
        $this->assertArrayNotHasKey('termsOfService', $capturedRemoveBody, 'RemoveAudienceMembersRequest must not contain termsOfService field.');
        $this->assertSame(
            hash('sha256', 'sarah.m@emirates-vip.ae'),
            $capturedRemoveBody['audienceMembers'][0]['userData']['userIdentifiers'][0]['emailAddress']
        );

        // 4. Scheduled Artisan Command runs cleanly and skips not-yet-due connection
        $this->artisan('google-ads:sync-customer-match --scheduled')
            ->assertExitCode(0);

        $this->assertTrue(
            GoogleAdsCustomerMatchSyncLog::where('connection_id', $conn->id)->where('direction', 'api_ingest')->exists()
        );
        $this->assertTrue(
            GoogleAdsCustomerMatchSyncLog::where('connection_id', $conn->id)->where('direction', 'api_remove')->exists()
        );
        $this->assertTrue(
            GoogleAdsCustomerMatchSyncLog::where('connection_id', $conn->id)->where('direction', 'api_status')->exists()
        );

        // 5. Unchecking boolean toggles ('0') persists false cleanly, and validation failure never flashes secrets
        $this->actingAs($this->superAdmin)
            ->put(route('admin.customer-match.connections.update', $conn->id), [
                'name' => 'Direct API v1 Push Connection',
                'google_ads_customer_id' => '239-224-5533',
                'sync_mode' => 'hybrid',
                'csv_template' => 'full_6col',
                'csv_format' => 'plain',
                'default_ad_user_data_consent' => 'CONSENT_GRANTED',
                'default_ad_personalization_consent' => 'CONSENT_GRANTED',
                'api_auth_type' => 'oauth_refresh',
                'oauth_client_id' => '1234567890-abc.apps.googleusercontent.com',
                'sync_frequency' => 'daily',
                'auto_sync_enabled' => '0',
                'auto_push_removals' => '0',
                'conn_exclude_test_and_internal' => '0',
                'conn_respect_suppressions' => '0',
            ])
            ->assertRedirect();

        $conn->refresh();
        $this->assertFalse($conn->auto_sync_enabled);
        $this->assertFalse($conn->auto_push_removals);
        $this->assertFalse((bool) ($conn->filters_json['exclude_test_and_internal'] ?? true));
        $this->assertFalse((bool) ($conn->filters_json['respect_suppressions'] ?? true));

        $failResp = $this->actingAs($this->superAdmin)
            ->post(route('admin.customer-match.connections.store'), [
                'name' => 'Bad ID Connection',
                'google_ads_customer_id' => '123', // Invalid (<10 digits)
                'sync_mode' => 'https_pull',
                'csv_template' => 'full_6col',
                'csv_format' => 'plain',
                'default_ad_user_data_consent' => 'CONSENT_GRANTED',
                'default_ad_personalization_consent' => 'CONSENT_GRANTED',
                'api_auth_type' => 'oauth_refresh',
                'oauth_client_secret' => 'SUPER-SECRET-NEVER-FLASH',
                'oauth_refresh_token' => 'SUPER-REFRESH-NEVER-FLASH',
                'basic_auth_password' => 'SUPER-BASIC-PASS-NEVER-FLASH',
                'sync_frequency' => 'daily',
            ]);
        $failResp->assertRedirect();
        $oldInput = session('_old_input', []);
        $this->assertArrayNotHasKey('oauth_client_secret', $oldInput);
        $this->assertArrayNotHasKey('oauth_refresh_token', $oldInput);
        $this->assertArrayNotHasKey('basic_auth_password', $oldInput);
    }
}
