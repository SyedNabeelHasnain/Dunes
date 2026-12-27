<?php

namespace Tests\Feature;

use App\Models\B2bPartner;
use App\Models\Booking;
use App\Models\Setting;
use App\Models\Tier;
use App\Models\Tour;
use App\Models\TourAvailabilityRule;
use App\Models\TourCostRule;
use App\Models\TourPricingRule;
use App\Models\User;
use App\Models\WhatsappInquiry;
use App\Services\BookingPricingService;
use App\Services\CrmCustomer360Service;
use App\Services\FinancialLedgerService;
use App\Services\SettingsService;
use App\Services\TaxInvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EnterpriseTomsWaves1And2Test extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private User $viewer;

    private Tour $safariTour;

    private Tier $vipTier;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->superAdmin = User::factory()->create([
            'name' => 'Super Admin',
            'role' => User::ROLE_SUPER_ADMIN,
            'is_active' => true,
        ]);

        $this->viewer = User::factory()->create([
            'name' => 'Read Only Viewer',
            'role' => User::ROLE_VIEWER,
            'is_active' => true,
        ]);

        Setting::updateOrCreate(['setting_key' => 'email_verification_required'], ['setting_value' => '0']);
        Setting::updateOrCreate(['setting_key' => 'company_trn_number'], ['setting_value' => '100492817300003']);
        app(SettingsService::class)->clearCache();

        $this->safariTour = Tour::create([
            'name' => 'Evening Desert Safari Dubai',
            'slug' => 'evening-safari-toms-w1',
            'status' => 'active',
            'priority' => 1,
            'daily_guest_capacity' => 5,
            'requires_waiver' => true,
        ]);

        $this->vipTier = Tier::create([
            'name' => 'VIP Majlis Service',
            'slug' => 'vip-majlis-toms-w1',
            'status' => 'active',
            'priority' => 1,
        ]);

        $this->safariTour->tiers()->attach($this->vipTier->id, [
            'price' => 100.00,
            'child_price' => 70.00,
            'price_type' => 'per person',
        ]);
    }

    public function test_wave1_availability_blackouts_capacity_and_dynamic_yield_pricing(): void
    {
        $openDate = now('Asia/Dubai')->addDays(5)->toDateString();
        $blackoutDate = now('Asia/Dubai')->addDays(6)->toDateString();
        $peakDate = now('Asia/Dubai')->addDays(10)->toDateString();

        // 1. Blackout date rule blocks public API and checkout with 422
        TourAvailabilityRule::create([
            'tour_id' => $this->safariTour->id,
            'start_date' => $blackoutDate,
            'end_date' => $blackoutDate,
            'is_closed' => true,
            'reason' => 'Private Corporate Camp Buyout',
        ]);

        // 2. Peak seasonal rule (+25%) applies ONLY on peak dates; null date remains backward-compatible
        TourPricingRule::create([
            'tour_id' => $this->safariTour->id,
            'tier_id' => $this->vipTier->id,
            'name' => 'Festive Peak Surge',
            'rule_type' => 'seasonal',
            'start_date' => $peakDate,
            'end_date' => $peakDate,
            'adjustment_type' => 'percent',
            'adjustment_value' => 25.00,
            'priority' => 10,
            'is_active' => true,
        ]);

        $pricingSvc = app(BookingPricingService::class);
        $baseQuote = $pricingSvc->calculateStandardQuote($this->safariTour, $this->vipTier, 2, 0, []);
        $this->assertEquals(200.00, $baseQuote['subtotal']);

        $peakQuote = $pricingSvc->calculateStandardQuote($this->safariTour, $this->vipTier, 2, 0, [], $peakDate);
        $this->assertEquals(250.00, $peakQuote['subtotal']);

        // Public availability endpoint reflects blackout vs peak pricing
        $this->getJson("/api/v1/tours/{$this->safariTour->id}/availability?date={$blackoutDate}&guests=2")
            ->assertOk()
            ->assertJson(['available' => false, 'reason_code' => 'blackout_closed']);

        $this->getJson("/api/v1/tours/{$this->safariTour->id}/availability?date={$peakDate}&guests=2")
            ->assertOk()
            ->assertJson(['available' => true, 'remaining_seats' => 5]);

        // Checkout on blackout date rejected with 422
        $basePayload = [
            'tour_id' => $this->safariTour->id,
            'tier_id' => $this->vipTier->id,
            'date' => $blackoutDate,
            'adults' => 3,
            'children' => 0,
            'location' => 'Marina Walk Hotel',
            'name' => 'Khalid Al Ameri',
            'email' => 'khalid.ameri@gmail.com',
            'phone' => '+971504829134',
            'payment_method' => 'cash',
        ];

        $this->postJson('/api/v1/booking/checkout', $basePayload)
            ->assertStatus(422)
            ->assertJson(['success' => false, 'reason_code' => 'blackout_closed']);

        // Checkout 3 adults on openDate (capacity = 5) succeeds -> 2 seats left
        $this->postJson('/api/v1/booking/checkout', array_merge($basePayload, ['date' => $openDate]))
            ->assertOk()
            ->assertJson(['success' => true]);

        // Second checkout for 3 adults on openDate exceeds capacity (3 + 3 > 5) -> 422 capacity_exceeded
        $this->postJson('/api/v1/booking/checkout', array_merge($basePayload, [
            'date' => $openDate,
            'email' => 'second.guest@gmail.com',
        ]))
            ->assertStatus(422)
            ->assertJson(['success' => false, 'reason_code' => 'capacity_exceeded']);

        // Checkout on peakDate applies +25% seasonal yield pricing (2 adults x 125 = 250 AED)
        $peakCheckout = $this->postJson('/api/v1/booking/checkout', array_merge($basePayload, [
            'date' => $peakDate,
            'adults' => 2,
            'email' => 'peak.buyer@gmail.com',
        ]))->assertOk();

        $peakBooking = Booking::where('reference', $peakCheckout->json('reference'))->firstOrFail();
        $this->assertEquals(250.00, (float) $peakBooking->total);
        $this->assertNotEmpty($peakBooking->boarding_token);

        // Admin Inventory UI & RBAC
        $this->actingAs($this->superAdmin)->get(route('admin.inventory.index'))->assertOk();
        $this->actingAs($this->viewer)->get(route('admin.inventory.index'))->assertForbidden();
    }

    public function test_wave1_financial_pnl_ledger_and_sequential_uae_vat_tax_invoices(): void
    {
        TourCostRule::create([
            'tour_id' => $this->safariTour->id,
            'tier_id' => $this->vipTier->id,
            'adult_unit_cost' => 45.00,
            'child_unit_cost' => 30.00,
            'vehicle_dispatch_cost' => 20.00,
            'gateway_fee_pct' => 3.00,
            'gateway_fixed_aed' => 1.00,
        ]);

        $tourDate = now('Asia/Dubai')->addDays(3)->toDateString();
        $booking = Booking::create([
            'reference' => 'DDT261227FIN1',
            'tour_id' => $this->safariTour->id,
            'tier_id' => $this->vipTier->id,
            'tour_name' => $this->safariTour->name,
            'tier_name' => $this->vipTier->name,
            'tour_date' => $tourDate,
            'adults' => 2,
            'children' => 0,
            'name' => 'Corporate Guest LLC',
            'email' => 'accounts@corp-guest.ae',
            'phone' => '+971504829134',
            'pickup_location' => 'DIFC Gate Village',
            'subtotal' => 210.00,
            'total' => 210.00,
            'status' => 'confirmed',
            'payment_method' => 'full',
            'payment_status' => 'paid',
            'payment_amount' => 210.00,
            'balance_due' => 0.00,
            'partner_commission' => 15.00,
            'traffic_channel' => 'Google Ads',
        ]);

        // 1. Sequential idempotent UAE 5% VAT-inclusive Tax Invoice
        $invoiceSvc = app(TaxInvoiceService::class);
        $inv1 = $invoiceSvc->issueOrGetForBooking($booking);
        $inv2 = $invoiceSvc->issueOrGetForBooking($booking);

        $this->assertSame($inv1->id, $inv2->id);
        $this->assertStringStartsWith('DDT-INV-', $inv1->invoice_number);
        $this->assertSame('100492817300003', $inv1->trn_number);
        $this->assertEquals(200.00, (float) $inv1->net_taxable_amount);
        $this->assertEquals(10.00, (float) $inv1->vat_amount);
        $this->assertEquals(210.00, (float) $inv1->gross_total);
        $this->assertDatabaseCount('tax_invoices', 1);

        // 2. PDF Tax Invoice download via Admin Finance
        $pdfResp = $this->actingAs($this->superAdmin)
            ->get(route('admin.finance.invoices.download', $booking->id));
        $pdfResp->assertOk();
        $this->assertStringContainsString('application/pdf', strtolower((string) $pdfResp->headers->get('Content-Type')));
        $this->assertStringStartsWith('%PDF-', $pdfResp->getContent());

        // 3. True Net-Profit P&L Summary
        $summary = app(FinancialLedgerService::class)->computePeriodSummary($tourDate, $tourDate);
        $this->assertEquals(210.00, (float) $summary['gross_revenue']);
        $this->assertEquals(200.00, (float) $summary['net_ex_vat_revenue']);
        $this->assertEquals(10.00, (float) $summary['vat_collected_5pct']);
        // COGS = (2 * 45) + (1 vehicle * 20) = 110.00
        $this->assertEquals(110.00, (float) $summary['supplier_and_camp_cogs']);
        // Gateway fee = 210 * 3% + 1.00 = 7.30
        $this->assertEquals(7.30, (float) $summary['gateway_fees_estimated']);
        $this->assertEquals(15.00, (float) $summary['partner_commissions_total']);
        // True Net Profit = 200.00 (ex-VAT) - 110.00 - 7.30 - 15.00 = 67.70
        $this->assertEquals(67.70, (float) $summary['true_net_profit']);

        $this->actingAs($this->superAdmin)->get(route('admin.finance.index'))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('admin.finance.export-csv'))->assertOk();
        $this->actingAs($this->viewer)->get(route('admin.finance.export-csv'))->assertForbidden();
    }

    public function test_wave2_customer360_whatsapp_conversion_google_oci_retractions_meta_and_b2b_partners(): void
    {
        // 1. Seed a GCLID WhatsApp lead breaching the 15-minute SLA
        $waLead = WhatsappInquiry::create([
            'ref_code' => 'WA-OCI-777',
            'name' => 'Rami Haddad',
            'phone' => '+971 50 491 8823',
            'email' => 'rami.haddad@gmail.com',
            'tour_name' => $this->safariTour->name,
            'gclid' => 'EAIaIQobChMI_WA_TO_BOOKING_777',
            'utm_source' => 'google',
            'utm_medium' => 'cpc',
            'utm_campaign' => 'Dubai_Evening_Safari',
            'status' => 'new',
        ]);
        $waLead->forceFill(['created_at' => now()->subMinutes(40)])->saveQuietly();

        $pipeline = app(CrmCustomer360Service::class)->getSalesPipelineAndSlas(15);
        $this->assertGreaterThanOrEqual(1, $pipeline['stats']['sla_breached_count']);

        // 2. 1-Click Convert WhatsApp Lead -> Confirmed Booking (preserves GCLID!)
        $tourDate = now('Asia/Dubai')->addDays(4)->toDateString();
        $this->actingAs($this->superAdmin)
            ->post(route('admin.crm.whatsapp.convert', $waLead->id), [
                'tour_id' => $this->safariTour->id,
                'tier_id' => $this->vipTier->id,
                'tour_date' => $tourDate,
                'adults' => 3,
                'children' => 0,
                'status' => 'confirmed',
                'pickup_location' => 'JW Marriott Marquis Business Bay',
            ])
            ->assertRedirect();

        $waLead->refresh();
        $this->assertSame('converted', $waLead->status);
        $this->assertNotNull($waLead->converted_booking_id);

        $convertedBooking = Booking::findOrFail($waLead->converted_booking_id);
        $this->assertSame('EAIaIQobChMI_WA_TO_BOOKING_777', $convertedBooking->gclid);
        $this->assertEquals(300.00, (float) $convertedBooking->total);

        // 3. Export Google Ads Offline Click Conversions (OCI) CSV -> includes converted WhatsApp GCLID!
        $ociResp = $this->actingAs($this->superAdmin)->get(route('admin.customer-match.export-oci'));
        $ociResp->assertOk();
        $ociCsv = $ociResp->getContent();
        $this->assertStringStartsNotWith("\xEF\xBB\xBF", $ociCsv);
        $this->assertStringContainsString('Parameters:TimeZone=Asia/Dubai', $ociCsv);
        $this->assertStringContainsString('Google Click ID,Conversion Name,Conversion Time,Conversion Value,Conversion Currency', $ociCsv);
        $this->assertStringContainsString('EAIaIQobChMI_WA_TO_BOOKING_777', $ociCsv);
        $this->assertStringContainsString('300.00,AED', $ociCsv);

        // 4. Cancelled GCLID booking surfaces in Google Ads Conversion Retractions CSV
        Booking::create([
            'reference' => 'DDT261227CNL1',
            'tour_id' => $this->safariTour->id,
            'tier_id' => $this->vipTier->id,
            'tour_name' => $this->safariTour->name,
            'tour_date' => $tourDate,
            'adults' => 2,
            'name' => 'Cancelled Ad Clicker',
            'email' => 'cancelled.clicker@gmail.com',
            'phone' => '+971553391827',
            'subtotal' => 200.00,
            'total' => 200.00,
            'status' => 'cancelled',
            'gclid' => 'EAIaIQobChMI_CANCELLED_GCLID_999',
        ]);

        $retractResp = $this->actingAs($this->superAdmin)->get(route('admin.customer-match.export-retractions'));
        $retractResp->assertOk();
        $retractCsv = $retractResp->getContent();
        $this->assertStringContainsString('Google Click ID,Conversion Name,Adjustment Time,Adjustment Type', $retractCsv);
        $this->assertStringContainsString('EAIaIQobChMI_CANCELLED_GCLID_999', $retractCsv);
        $this->assertStringContainsString('RETRACTION', $retractCsv);

        // 5. Meta Custom Audience SHA-256 CSV Export
        $metaResp = $this->actingAs($this->superAdmin)->get(route('admin.customer-match.export-meta', ['format' => 'sha256']));
        $metaResp->assertOk();
        $metaCsv = $metaResp->getContent();
        $this->assertStringStartsWith("email,phone,fn,ln,country,value\n", $metaCsv);
        $this->assertStringContainsString(hash('sha256', 'ramihaddad@gmail.com'), $metaCsv);

        // 6. Customer 360 Directory & Unified Profile Page
        $this->actingAs($this->superAdmin)->get(route('admin.crm.customers.index'))->assertOk()->assertSee('ramihaddad@gmail.com');
        $directory = app(CrmCustomer360Service::class)->listCustomers(['search' => 'ramihaddad@gmail.com']);
        $this->assertNotEmpty($directory['customers']);
        $clusterKey = $directory['customers'][0]['cluster_key'];
        $this->actingAs($this->superAdmin)->get(route('admin.crm.customers.show', $clusterKey))->assertOk()->assertSee($convertedBooking->reference);

        // 7. B2B Partner & Hotel Concierge Portal + Referral Attribution
        $this->actingAs($this->superAdmin)->post(route('admin.partners.store'), [
            'name' => 'Atlantis Concierge Desk',
            'company_name' => 'Atlantis The Palm',
            'partner_type' => 'hotel_concierge',
            'code' => 'ATLANTIS10',
            'contact_email' => 'concierge@atlantis-partner.ae',
            'contact_phone' => '+97144262000',
            'commission_type' => 'percent',
            'commission_rate' => 10.00,
            'guest_discount_pct' => 5.00,
        ])->assertRedirect();

        $partner = B2bPartner::where('code', 'ATLANTIS10')->firstOrFail();

        $this->get(route('partner.portal.show', $partner->portal_token))
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $this->post(route('partner.portal.book', $partner->portal_token), [
            'tour_id' => $this->safariTour->id,
            'tier_id' => $this->vipTier->id,
            'date' => $tourDate,
            'adults' => 2,
            'children' => 0,
            'infants' => 0,
            'name' => 'Suite Guest VIP',
            'email' => 'suite.guest@atlantis-stay.com',
            'phone' => '+447700900512',
            'pickup_location' => 'Atlantis The Palm Main Lobby',
        ])->assertRedirect();

        $partnerBooking = Booking::where('partner_id', $partner->id)->firstOrFail();
        // 2 adults x 100 = 200; 5% guest discount = 190 total; 10% partner commission = 19.00
        $this->assertEquals(190.00, (float) $partnerBooking->total);
        $this->assertEquals(19.00, (float) $partnerBooking->partner_commission);
        $this->assertNull($partnerBooking->partner_settled_at);

        // Settle partner commissions
        $this->actingAs($this->superAdmin)
            ->post(route('admin.partners.settle', $partner->id))
            ->assertRedirect();

        $this->assertNotNull($partnerBooking->fresh()->partner_settled_at);
    }
}
