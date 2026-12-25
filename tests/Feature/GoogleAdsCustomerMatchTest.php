<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ConfigAuditLog;
use App\Models\Contact;
use App\Models\CustomerMatchExport;
use App\Models\CustomerMatchSuppression;
use App\Models\IpRule;
use App\Models\RequestLog;
use App\Models\Setting;
use App\Models\Subscriber;
use App\Models\Tour;
use App\Models\User;
use App\Models\WhatsappInquiry;
use App\Services\GoogleAdsCustomerMatchService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class GoogleAdsCustomerMatchTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private Tour $safariTour;

    private Tour $cityTour;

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
        IpRule::create([
            'ip_address' => '198.51.100.77',
            'mode' => 'ignore_analytics',
            'label' => 'Internal Office QA',
            'status' => 'active',
        ]);
        Cache::forget(IpRule::CACHE_KEY);

        $this->safariTour = Tour::create([
            'name' => 'Evening Desert Safari Dubai',
            'slug' => 'evening-desert-safari-cm-test',
            'status' => 'active',
            'priority' => 1,
        ]);

        $this->cityTour = Tour::create([
            'name' => 'Abu Dhabi City Tour',
            'slug' => 'abu-dhabi-city-tour-cm-test',
            'status' => 'active',
            'priority' => 2,
        ]);
    }

    /**
     * Seed a realistic cross-source dataset covering:
     *  - Transitive 3-record person cluster across WhatsApp Lead + Draft + Confirmed Booking
     *  - Unique cancelled booking (valid email only -> phone invalid)
     *  - Unique EEA/UK WhatsApp lead (GCLID attributed, valid E.164 GB phone)
     *  - Unique incomplete draft (valid UAE local phone, placeholder email)
     *  - Optional clean contact + quarantined spam contact + active/unsubscribed subscribers
     *  - Junk/inadequate rows (empty draft, N/A WhatsApp click, synthetic QA, own WhatsApp, staff IP)
     */
    private function seedMixedCmsAudience(): void
    {
        $gbReqLog = RequestLog::create([
            'entity_type' => 'whatsapp',
            'form_name' => 'WhatsApp Widget',
            'request_timestamp' => now(),
            'client_ip' => '203.0.113.55',
            'country' => 'United Kingdom',
        ]);

        // --- PERSON A: Transitive 3-record duplicate across WhatsApp + Incomplete Draft + Confirmed Booking ---
        // 1. WhatsApp lead with phone ONLY (no email)
        WhatsappInquiry::create([
            'ref_code' => 'WA-CLUSTER-1',
            'name' => 'Ahmed',
            'phone' => '+971 50 482 9134',
            'tour_name' => 'Evening Desert Safari Dubai',
            'status' => 'converted',
            'gclid' => 'GCLID-AHMED-001',
            'created_at' => now()->subDays(3),
        ]);

        // 2. Incomplete Booking Draft with UAE local phone + Gmail dot/plus variant
        Booking::create([
            'reference' => 'DRAFT-CLUSTER-2',
            'tour_id' => $this->safariTour->id,
            'tour_name' => 'Evening Desert Safari Dubai',
            'tour_date' => now()->addDays(4)->toDateString(),
            'name' => 'Prospective Guest',
            'email' => 'Ahmed.Khan+safari@googlemail.com',
            'phone' => '0504829134',
            'subtotal' => 198,
            'total' => 198,
            'status' => 'draft',
            'created_at' => now()->subDays(2),
        ]);

        // 3. Confirmed Booking with canonical Gmail + 00971 formatted phone + full name + ip_location
        Booking::create([
            'reference' => 'DDT-CLUSTER-3',
            'tour_id' => $this->safariTour->id,
            'tour_name' => 'Evening Desert Safari Dubai',
            'tour_date' => now()->addDays(4)->toDateString(),
            'name' => 'Mr. Ahmed Khan',
            'email' => 'ahmedkhan@gmail.com',
            'phone' => '00971 50 482 9134',
            'subtotal' => 297,
            'total' => 297,
            'status' => 'confirmed',
            'ip_location' => 'Dubai, United Arab Emirates',
            'is_verified' => true,
            'created_at' => now()->subDay(),
        ]);

        // --- PERSON B: Cancelled Booking with valid corporate email only (invalid short phone) ---
        Booking::create([
            'reference' => 'DDT-CANCEL-1',
            'tour_id' => $this->cityTour->id,
            'tour_name' => 'Abu Dhabi City Tour',
            'tour_date' => now()->addDays(5)->toDateString(),
            'name' => 'Fatima Al Suwaidi',
            'email' => 'fatima.suwaidi@adnoc-guest.ae',
            'phone' => '12345',
            'subtotal' => 750,
            'total' => 750,
            'status' => 'cancelled',
            'ip_location' => 'Abu Dhabi, United Arab Emirates',
            'created_at' => now()->subDays(2),
        ]);

        // --- PERSON C: EEA/UK WhatsApp Lead (Phone-only, GB country from request_logs, GCLID) ---
        WhatsappInquiry::create([
            'request_log_id' => $gbReqLog->id,
            'ref_code' => 'WA-UK-1',
            'name' => 'Oliver Bennett',
            'phone' => '+44 07700 900412', // trunk 0 repaired -> +447700900412
            'tour_name' => 'Evening Desert Safari Dubai',
            'status' => 'new',
            'gclid' => 'GCLID-UK-999',
            'created_at' => now()->subHours(6),
        ]);

        // --- PERSON D: Incomplete Draft with real UAE phone + abandoned@guest.local placeholder email ---
        Booking::create([
            'reference' => 'DRAFT-PHONE-1',
            'tour_id' => $this->safariTour->id,
            'tour_name' => 'Evening Desert Safari Dubai',
            'tour_date' => now()->addDays(6)->toDateString(),
            'name' => 'Prospective Guest',
            'email' => 'abandoned@guest.local',
            'phone' => '+971558812349',
            'subtotal' => 158,
            'total' => 158,
            'status' => 'draft',
            'created_at' => now()->subHours(4),
        ]);

        // --- OPTIONAL SOURCES: Clean Contact, Spam Contact, Active Subscriber, Unsubscribed Subscriber ---
        Contact::create([
            'name' => 'Nadia Mansour',
            'email' => 'nadia.mansour@corporate.ae',
            'phone' => '+971524498123',
            'message' => 'Group desert safari inquiry for 12 guests',
            'status' => 'new',
            'is_spam' => false,
        ]);

        Contact::create([
            'name' => 'Spammer Bot',
            'email' => 'spammer.bot@seo-agency.io',
            'phone' => '+14155552671',
            'message' => 'Buy cheap backlinks now',
            'status' => 'spam',
            'is_spam' => true,
        ]);

        Subscriber::create([
            'email' => 'newsletter.fan@outlook.com',
            'first_name' => 'Layla',
            'last_name' => 'Haddad',
            'country' => 'US',
            'status' => 'subscribed',
        ]);

        Subscriber::create([
            'email' => 'opted.out@outlook.com',
            'first_name' => 'Unsub',
            'last_name' => 'User',
            'country' => 'US',
            'status' => 'unsubscribed',
        ]);

        // --- INADEQUATE / EXCLUDED RECORDS (MUST NEVER REACH GOOGLE ADS CSV) ---
        // 1. Draft with placeholder email AND empty phone
        Booking::create([
            'reference' => 'DRAFT-EMPTY-1',
            'tour_id' => $this->safariTour->id,
            'tour_name' => 'Evening Desert Safari Dubai',
            'tour_date' => now()->addDays(7)->toDateString(),
            'name' => 'Prospective Guest',
            'email' => 'abandoned@guest.local',
            'phone' => '',
            'subtotal' => 79,
            'total' => 79,
            'status' => 'draft',
        ]);

        // 2. Direct WhatsApp click with N/A phone
        WhatsappInquiry::create([
            'ref_code' => 'WA-NA-1',
            'name' => 'N/A',
            'phone' => 'N/A',
            'tour_name' => 'Evening Desert Safari Dubai',
            'status' => 'new',
        ]);

        // 3. Synthetic QA record
        Booking::create([
            'reference' => 'DDT-QA-1',
            'tour_id' => $this->safariTour->id,
            'tour_name' => 'Evening Desert Safari Dubai',
            'tour_date' => now()->addDays(2)->toDateString(),
            'name' => 'Dunes Test Parity Probe',
            'email' => 'qa.booking.abc@dunesdiscoverytourism.com',
            'phone' => '+971500000101',
            'subtotal' => 99,
            'total' => 99,
            'status' => 'confirmed',
        ]);

        // 4. Own business WhatsApp number logged by mistake
        WhatsappInquiry::create([
            'ref_code' => 'WA-OWN-1',
            'name' => 'Test Staff',
            'phone' => '+971502456056',
            'tour_name' => 'Evening Desert Safari Dubai',
            'status' => 'new',
        ]);

        // 5. Truncated invalid phone without email
        WhatsappInquiry::create([
            'ref_code' => 'WA-TRUNC-1',
            'name' => 'Truncated Guest',
            'phone' => '+97150123',
            'tour_name' => 'Evening Desert Safari Dubai',
            'status' => 'new',
        ]);

        // 6. Staff / ignored IP booking
        Booking::create([
            'reference' => 'DDT-STAFF-IP',
            'tour_id' => $this->safariTour->id,
            'tour_name' => 'Evening Desert Safari Dubai',
            'tour_date' => now()->addDays(2)->toDateString(),
            'name' => 'Internal Ops Staff',
            'email' => 'real.staff.gmail@gmail.com',
            'phone' => '+971507778899',
            'subtotal' => 99,
            'total' => 99,
            'status' => 'confirmed',
            'ip_address' => '198.51.100.77',
        ]);
    }

    public function test_transitive_deduplication_and_strict_exclusion_across_bookings_drafts_and_whatsapp(): void
    {
        $this->seedMixedCmsAudience();

        $service = app(GoogleAdsCustomerMatchService::class);
        $audience = $service->buildAudience();

        // Default sources = booking, incomplete_booking, whatsapp_lead
        // Raw scanned = 3 (Person A) + 1 (Person B) + 1 (Person C) + 1 (Person D) + 6 (Excluded) = 12
        $this->assertSame(12, $audience['stats']['raw_records_scanned']);
        // 4 unique eligible people (A, B, C, D)
        $this->assertSame(4, $audience['stats']['eligible_unique_count']);
        // Person A merged 3 records into 1 -> 2 duplicates merged!
        $this->assertSame(2, $audience['stats']['duplicates_merged']);
        // 6 inadequate/synthetic/staff-IP rows strictly excluded
        $this->assertSame(6, $audience['stats']['excluded_count']);
        $this->assertSame(
            $audience['stats']['excluded_count'],
            array_sum($audience['stats']['exclusion_breakdown']),
            'Exclusion breakdown counts must equal total excluded records.'
        );

        // Verify Person A cluster merged all 3 sources and resolved best metadata
        $personA = collect($audience['contacts'])->firstWhere('email', 'ahmedkhan@gmail.com');
        $this->assertNotNull($personA);
        $this->assertSame('+971504829134', $personA['phone']);
        $this->assertSame('Ahmed', $personA['first_name']);
        $this->assertSame('Khan', $personA['last_name']);
        $this->assertSame('AE', $personA['country']);
        $this->assertSame(3, $personA['merged_count']);
        $this->assertSame('high', $personA['match_tier']);
        $this->assertTrue($personA['has_gclid']);
        $this->assertEqualsCanonicalizing(
            ['booking', 'incomplete_booking', 'whatsapp_lead'],
            $personA['sources']
        );

        // Verify Person C (UK WhatsApp lead) repaired trunk zero & tagged EEA
        $personC = collect($audience['contacts'])->firstWhere('phone', '+447700900412');
        $this->assertNotNull($personC);
        $this->assertSame('GB', $personC['country']);
        $this->assertTrue($personC['is_eea']);

        // Verify Person D (Draft with real phone + abandoned@guest.local) kept real phone and dropped fake email
        $personD = collect($audience['contacts'])->firstWhere('phone', '+971558812349');
        $this->assertNotNull($personD);
        $this->assertNull($personD['email']);
        $this->assertNull($personD['first_name']);

        // Verify zero duplicate emails AND zero duplicate phones across entire eligible list
        $emails = array_values(array_filter(array_column($audience['contacts'], 'email')));
        $phones = array_values(array_filter(array_column($audience['contacts'], 'phone')));
        $this->assertCount(count(array_unique($emails)), $emails);
        $this->assertCount(count(array_unique($phones)), $phones);
    }

    public function test_plain_and_sha256_csv_exports_preview_and_audit_trail(): void
    {
        $this->seedMixedCmsAudience();

        // 1. Admin Hub page renders cleanly across all tabs
        $this->actingAs($this->superAdmin)
            ->get(route('admin.customer-match.index'))
            ->assertOk()
            ->assertSee('Google Ads Customer Match Hub')
            ->assertSee('ahmedkhan@gmail.com')
            ->assertSee('+971504829134')
            ->assertDontSee('abandoned@guest.local')
            ->assertDontSee('+971500000101');

        $this->actingAs($this->superAdmin)
            ->get(route('admin.customer-match.index', ['tab' => 'excluded']))
            ->assertOk()
            ->assertSee('abandoned@guest.local')
            ->assertSee('Dunes Test Parity Probe');

        // 2. Live CSV Preview JSON endpoint
        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.customer-match.preview', ['template' => 'email_phone', 'format' => 'plain']))
            ->assertOk()
            ->assertJson([
                'success' => true,
                'template' => 'email_phone',
                'format' => 'plain',
                'headers' => ['Email', 'Phone'],
                'exported_count' => 4,
                'duplicates_merged' => 2,
                'excluded_count' => 6,
            ]);

        // 3. Plain Text CSV Export (Email,Phone default)
        $plainResp = $this->actingAs($this->superAdmin)
            ->get(route('admin.customer-match.export', ['template' => 'email_phone', 'format' => 'plain']));

        $plainResp->assertOk();
        $this->assertStringContainsString('text/csv', strtolower((string) $plainResp->headers->get('Content-Type')));
        $plainCsv = $plainResp->getContent();
        $this->assertStringStartsNotWith("\xEF\xBB\xBF", $plainCsv, 'Exported CSV MUST NOT include UTF-8 BOM.');

        $lines = array_values(array_filter(preg_split('/\r\n|\r|\n/', trim($plainCsv))));
        $this->assertSame('Email,Phone', $lines[0]);
        $this->assertCount(5, $lines, 'Expected 1 header row + 4 unique deduplicated contacts.');
        $this->assertSame(1, substr_count($plainCsv, 'ahmedkhan@gmail.com'));
        $this->assertSame(1, substr_count($plainCsv, '+971504829134'));
        $this->assertStringNotContainsString('abandoned@guest.local', $plainCsv);
        $this->assertStringNotContainsString('+971500000101', $plainCsv);

        // Export history + governance audit log persisted
        $this->assertDatabaseCount('customer_match_exports', 1);
        $exportLog = CustomerMatchExport::firstOrFail();
        $this->assertSame(4, $exportLog->exported_count);
        $this->assertSame(2, $exportLog->duplicates_merged);
        $this->assertSame('email_phone', $exportLog->column_template);
        $this->assertSame('plain', $exportLog->export_format);
        $this->assertTrue(
            ConfigAuditLog::where('section', 'marketing')->where('action', 'customer_match_exported')->exists()
        );

        // 4. Pre-Hashed SHA-256 6-Column CSV Export
        $shaResp = $this->actingAs($this->superAdmin)
            ->get(route('admin.customer-match.export', ['template' => 'full_6col', 'format' => 'sha256']));

        $shaResp->assertOk();
        $shaCsv = $shaResp->getContent();
        $this->assertStringStartsNotWith("\xEF\xBB\xBF", $shaCsv);

        $shaLines = array_values(array_filter(preg_split('/\r\n|\r|\n/', trim($shaCsv))));
        $headerCols = str_getcsv($shaLines[0]);
        $this->assertSame(['Email', 'Phone', 'First Name', 'Last Name', 'Country', 'Zip'], $headerCols);

        // Find Ahmed Khan's hashed row and assert Country stays UNHASHED ('AE') while PII is 64-char SHA-256 hex
        $expectedEmailHash = hash('sha256', 'ahmedkhan@gmail.com');
        $expectedPhoneHash = hash('sha256', '+971504829134');
        $ahmedRow = null;
        foreach (array_slice($shaLines, 1) as $line) {
            $cols = str_getcsv($line);
            if (($cols[0] ?? '') === $expectedEmailHash) {
                $ahmedRow = $cols;
                break;
            }
        }
        $this->assertNotNull($ahmedRow, 'Hashed Ahmed Khan row must exist in SHA-256 export.');
        $this->assertSame($expectedPhoneHash, $ahmedRow[1]);
        $this->assertSame(hash('sha256', 'ahmed'), $ahmedRow[2]);
        $this->assertSame(hash('sha256', 'khan'), $ahmedRow[3]);
        $this->assertSame('AE', $ahmedRow[4], 'Country ISO-2 must remain UNHASHED in SHA-256 export.');
        $this->assertSame('', $ahmedRow[5]);
        $this->assertStringNotContainsString('ahmedkhan@gmail.com', $shaCsv);
        $this->assertStringNotContainsString('+971504829134', $shaCsv);
    }

    public function test_manual_suppression_transitively_excludes_entire_identity_cluster_and_restores_cleanly(): void
    {
        $this->seedMixedCmsAudience();

        // Suppress ONLY Ahmed's email variant (with dots & +tag!).
        // Even though his WhatsApp Lead row only had his phone (+971504829134), Union-Find must exclude the ENTIRE cluster!
        $this->actingAs($this->superAdmin)
            ->post(route('admin.customer-match.suppressions.store'), [
                'email' => 'Ahmed.Khan+optout@gmail.com',
                'reason' => 'Customer requested marketing opt-out',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $suppression = CustomerMatchSuppression::firstOrFail();
        $this->assertSame('email', $suppression->identifier_type);
        $this->assertSame(hash('sha256', 'ahmedkhan@gmail.com'), $suppression->identifier_hash);

        $audience = app(GoogleAdsCustomerMatchService::class)->buildAudience();
        $this->assertSame(3, $audience['stats']['eligible_unique_count']);
        $this->assertNull(collect($audience['contacts'])->firstWhere('email', 'ahmedkhan@gmail.com'));
        $this->assertNull(
            collect($audience['contacts'])->firstWhere('phone', '+971504829134'),
            'Suppressing email MUST transitively exclude the linked WhatsApp phone-only row!'
        );
        $this->assertSame(1, $audience['stats']['exclusion_breakdown']['manually_suppressed'] ?? 0);

        // Restore suppression -> Ahmed returns immediately
        $this->actingAs($this->superAdmin)
            ->delete(route('admin.customer-match.suppressions.destroy', $suppression->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $restored = app(GoogleAdsCustomerMatchService::class)->buildAudience();
        $this->assertSame(4, $restored['stats']['eligible_unique_count']);
        $this->assertNotNull(collect($restored['contacts'])->firstWhere('email', 'ahmedkhan@gmail.com'));
    }

    public function test_audience_segmentation_filters_work_accurately(): void
    {
        $this->seedMixedCmsAudience();
        $service = app(GoogleAdsCustomerMatchService::class);

        // 1. Exclude EEA/UK removes Oliver Bennett (GB)
        $nonEea = $service->buildAudience(['exclude_eea' => true]);
        $this->assertSame(3, $nonEea['stats']['eligible_unique_count']);
        $this->assertNull(collect($nonEea['contacts'])->firstWhere('phone', '+447700900412'));
        $this->assertSame(1, $nonEea['stats']['exclusion_breakdown']['eea_excluded'] ?? 0);

        // 2. Dual-key only (Email AND Phone) leaves only Ahmed Khan
        $dualOnly = $service->buildAudience(['identifier_mode' => 'both']);
        $this->assertSame(1, $dualOnly['stats']['eligible_unique_count']);
        $this->assertSame('ahmedkhan@gmail.com', $dualOnly['contacts'][0]['email']);
        $this->assertSame(
            $dualOnly['stats']['excluded_count'],
            array_sum($dualOnly['stats']['exclusion_breakdown'])
        );

        // 3. Email-only filter excludes phone-only contacts AND logs them cleanly in excluded diagnostics
        $emailOnly = $service->buildAudience(['identifier_mode' => 'email_only']);
        $this->assertSame(2, $emailOnly['stats']['eligible_unique_count']);
        $this->assertSame(
            $emailOnly['stats']['excluded_count'],
            array_sum($emailOnly['stats']['exclusion_breakdown'])
        );

        // 4. Only GCLID keeps Ahmed Khan + Oliver Bennett
        $gclidOnly = $service->buildAudience(['only_gclid' => true]);
        $this->assertSame(2, $gclidOnly['stats']['eligible_unique_count']);

        // 5. Optional Contacts + Subscribers included (spam contact & unsubscribed subscriber remain excluded!)
        $allSources = $service->buildAudience([
            'sources' => ['booking', 'incomplete_booking', 'whatsapp_lead', 'contact_inquiry', 'subscriber'],
        ]);
        $this->assertSame(6, $allSources['stats']['eligible_unique_count']);
        $this->assertNotNull(collect($allSources['contacts'])->firstWhere('email', 'nadia.mansour@corporate.ae'));
        $this->assertNotNull(collect($allSources['contacts'])->firstWhere('email', 'newsletter.fan@outlook.com'));
        $this->assertNull(collect($allSources['contacts'])->firstWhere('email', 'spammer.bot@seo-agency.io'));
        $this->assertNull(collect($allSources['contacts'])->firstWhere('email', 'opted.out@outlook.com'));

        // 6. Tour filter (Abu Dhabi City Tour) returns only Fatima Al Suwaidi
        $cityOnly = $service->buildAudience(['tour_id' => $this->cityTour->id]);
        $this->assertSame(1, $cityOnly['stats']['eligible_unique_count']);
        $this->assertSame('fatima.suwaidi@adnoc-guest.ae', $cityOnly['contacts'][0]['email']);
    }

    public function test_rbac_blocks_unauthorized_roles_and_enforces_suppression_mutation_rights(): void
    {
        $this->seedMixedCmsAudience();

        // Roles without bookings.* or crm.* MUST receive 403 across index, preview, export, and suppressions
        foreach ([User::ROLE_VIEWER, User::ROLE_EDITOR, User::ROLE_SEO_MANAGER, User::ROLE_DEVELOPER] as $role) {
            $user = User::factory()->create(['role' => $role, 'is_active' => true]);

            $this->actingAs($user)->get(route('admin.customer-match.index'))->assertForbidden();
            $this->actingAs($user)->getJson(route('admin.customer-match.preview'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.customer-match.export'))->assertForbidden();
            $this->actingAs($user)->post(route('admin.customer-match.suppressions.store'), [
                'email' => 'ahmedkhan@gmail.com',
            ])->assertForbidden();
        }

        // Staff user explicitly granted read-only crm.view can view/preview/export,
        // but CANNOT mutate suppressions without crm.manage/bookings.manage/privacy.manage
        $crmViewer = User::factory()->create([
            'role' => User::ROLE_EDITOR,
            'permissions' => ['crm.view'],
            'is_active' => true,
        ]);

        $this->actingAs($crmViewer)->get(route('admin.customer-match.index'))->assertOk();
        $this->actingAs($crmViewer)->getJson(route('admin.customer-match.preview'))->assertOk();
        $this->actingAs($crmViewer)->get(route('admin.customer-match.export'))->assertOk();
        $this->actingAs($crmViewer)->post(route('admin.customer-match.suppressions.store'), [
            'email' => 'ahmedkhan@gmail.com',
        ])->assertForbidden();
    }
}
