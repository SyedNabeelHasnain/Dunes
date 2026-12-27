<?php

namespace Tests\Feature;

use App\Http\Controllers\StagingPreviewController;
use App\Models\Addon;
use App\Models\BlogPost;
use App\Models\Booking;
use App\Models\ContentRevision;
use App\Models\Driver;
use App\Models\MediaAsset;
use App\Models\Tier;
use App\Models\Tour;
use App\Models\TourAvailabilityRule;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Platform\ApiKeyService;
use App\Services\Platform\OutboundWebhookService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Tests\TestCase;

class EnterpriseTomsWaves3And4Test extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private User $viewer;

    private Tour $safariTour;

    private Tier $premiumTier;

    private Addon $quadAddon;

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
            'name' => 'Auditor Viewer',
            'role' => User::ROLE_VIEWER,
            'is_active' => true,
        ]);

        $this->safariTour = Tour::create([
            'name' => 'Red Dunes Evening Safari',
            'slug' => 'red-dunes-safari-w3w4',
            'status' => 'active',
            'priority' => 1,
            'requires_waiver' => true,
            'daily_guest_capacity' => 24,
        ]);

        $this->premiumTier = Tier::create([
            'name' => 'Premium Camp Experience',
            'slug' => 'premium-camp-w3w4',
            'status' => 'active',
            'priority' => 1,
        ]);

        $this->safariTour->tiers()->attach($this->premiumTier->id, [
            'price' => 120.00,
            'child_price' => 85.00,
            'price_type' => 'per person',
        ]);

        $this->quadAddon = Addon::create([
            'slug' => 'quad-bike-250cc-w3',
            'name' => '250cc Quad Bike Session',
            'icon' => 'bicycle',
            'default_price' => 150.00,
            'price_type' => 'per_person',
            'status' => 'active',
            'priority' => 1,
        ]);

        $this->safariTour->addons()->attach($this->quadAddon->id, ['price' => 150.00]);
    }

    public function test_wave3_manage_my_booking_upsells_reschedule_waivers_driver_qr_pwa_and_reminders(): void
    {
        $vehicle = Vehicle::create([
            'model_name' => 'Toyota Land Cruiser 300',
            'plate_code' => 'M',
            'plate_number' => '48291',
            'emirate' => 'Dubai',
            'passenger_capacity' => 6,
            'status' => 'active',
        ]);

        $driver = Driver::create([
            'name' => 'Captain Tariq',
            'phone' => '+971506612233',
            'license_number' => 'DXB-LC-9912',
            'default_vehicle_id' => $vehicle->id,
            'access_token' => 'driver-token-secret-w3-test-12345',
            'status' => 'active',
        ]);

        $futureDate = now('Asia/Dubai')->addDays(4)->toDateString();
        $rescheduleTarget = now('Asia/Dubai')->addDays(7)->toDateString();
        $blackoutDate = now('Asia/Dubai')->addDays(8)->toDateString();

        TourAvailabilityRule::create([
            'tour_id' => $this->safariTour->id,
            'start_date' => $blackoutDate,
            'end_date' => $blackoutDate,
            'is_closed' => true,
            'reason' => 'Sandstorm Safety Closure',
        ]);

        $booking = Booking::create([
            'reference' => 'DDT261227MNG1',
            'tour_id' => $this->safariTour->id,
            'tier_id' => $this->premiumTier->id,
            'tour_name' => $this->safariTour->name,
            'tier_name' => $this->premiumTier->name,
            'tour_date' => $futureDate,
            'adults' => 2,
            'children' => 0,
            'name' => 'Lucas Meyer',
            'email' => 'lucas.meyer@berlin-mail.de',
            'phone' => '+4915123456789',
            'pickup_location' => 'Address Dubai Marina',
            'subtotal' => 240.00,
            'addons_total' => 0.00,
            'total' => 240.00,
            'status' => 'confirmed',
            'payment_method' => 'cash',
            'payment_status' => 'unpaid',
            'balance_due' => 240.00,
            'boarding_token' => 'board-secret-token-lucas-001',
        ]);

        // 1. Lookup security: wrong verifier blocked, trailing 6+ phone digits OR email succeeds
        $this->get(route('booking.manage.lookup'))
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $this->post(route('booking.manage.verify'), [
            'reference' => 'DDT261227MNG1',
            'verifier' => 'wrong@attacker.com',
        ])->assertSessionHasErrors('lookup');

        $manageToken = $booking->generateSelfServiceToken('manage');
        $this->post(route('booking.manage.verify'), [
            'reference' => '#ddt261227mng1',
            'verifier' => '456789',
        ])->assertRedirect(route('booking.manage.show', ['reference' => $booking->reference, 'token' => $manageToken]));

        // Tampered token -> 403
        $this->get(route('booking.manage.show', ['reference' => $booking->reference, 'token' => 'tampered']))
            ->assertForbidden();

        // 2. Update hotel room number & dietary notes + add last-minute Quad Bike upgrade + download VAT Invoice PDF
        $this->post(route('booking.manage.update-pickup', [$booking->reference, $manageToken]), [
            'pickup_location' => 'Address Dubai Marina',
            'room_number' => '1804',
            'dietary_notes' => '1 Vegetarian BBQ platter',
        ])->assertRedirect();

        $this->assertStringContainsString('Room: 1804', (string) $booking->fresh()->pickup_location);

        $this->post(route('booking.manage.add-addons', [$booking->reference, $manageToken]), [
            'addon_ids' => [$this->quadAddon->id],
        ])->assertRedirect();

        $booking->refresh();
        // 2 adults x 150 AED Quad Bike = +300 AED -> total 540 AED
        $this->assertEquals(300.00, (float) $booking->addons_total);
        $this->assertEquals(540.00, (float) $booking->total);
        $this->assertEquals(540.00, (float) $booking->balance_due);

        $invPdf = $this->get(route('booking.manage.invoice', [$booking->reference, $manageToken]));
        $invPdf->assertOk();
        $this->assertStringStartsWith('%PDF-', $invPdf->getContent());

        // 3. Reschedule blocked onto blackout date, succeeds onto open date
        $this->post(route('booking.manage.reschedule', [$booking->reference, $manageToken]), [
            'new_date' => $blackoutDate,
        ])->assertSessionHasErrors('new_date');

        $this->post(route('booking.manage.reschedule', [$booking->reference, $manageToken]), [
            'new_date' => $rescheduleTarget,
        ])->assertRedirect();

        $this->assertSame($rescheduleTarget, $booking->fresh()->tour_date->format('Y-m-d'));

        // 4. Digital Safety e-Waiver (minor requires guardian_name, SVG signature sanitized)
        $waiverToken = $booking->generateSelfServiceToken('waiver');
        $this->get(route('booking.waiver.show', [$booking->reference, $waiverToken]))->assertOk();

        $this->post(route('booking.waiver.store', [$booking->reference, $waiverToken]), [
            'participant_name' => 'Leo Meyer',
            'is_minor' => 1,
            'guardian_name' => '',
            'emergency_phone' => '+491519876543',
            'medical_fitness_confirmed' => 1,
            'liability_accepted' => 1,
            'signature_name' => 'Lucas Meyer',
        ])->assertSessionHasErrors('guardian_name');

        $this->post(route('booking.waiver.store', [$booking->reference, $waiverToken]), [
            'participant_name' => 'Leo Meyer',
            'is_minor' => 1,
            'guardian_name' => 'Lucas Meyer',
            'emergency_phone' => '+491519876543',
            'medical_fitness_confirmed' => 1,
            'liability_accepted' => 1,
            'signature_name' => 'Lucas Meyer',
            'signature_svg' => '<svg onclick="alert(1)"><script>evil()</script><path d="M 10 10 L 90 40"/></svg>',
        ])->assertRedirect();

        $this->assertDatabaseCount('booking_waivers', 1);
        $savedWaiver = $booking->waivers()->firstOrFail();
        $this->assertStringNotContainsString('<script', (string) $savedWaiver->signature_svg);
        $this->assertStringNotContainsString('onclick', (string) $savedWaiver->signature_svg);
        $this->assertStringContainsString('M 10 10 L 90 40', (string) $savedWaiver->signature_svg);

        // 5. Smart Zone Auto-Dispatch + Driver Run Sheet Scoped Camera Permission + QR Check-In + Offline SW
        $this->actingAs($this->superAdmin)
            ->post(route('admin.operations.auto-dispatch'), ['date' => $rescheduleTarget])
            ->assertRedirect();

        $this->assertSame($driver->id, (int) $booking->fresh()->driver_id);

        // Public home keeps camera=(), whereas Driver Run Sheet scopes camera=(self)
        $publicHeaders = $this->get('/');
        $this->assertStringContainsString('camera=()', (string) $publicHeaders->headers->get('Permissions-Policy'));

        $runSheet = $this->get(route('driver.run-sheet', ['token' => $driver->access_token, 'date' => $rescheduleTarget]));
        $runSheet->assertOk();
        $this->assertStringContainsString('camera=(self)', (string) $runSheet->headers->get('Permissions-Policy'));
        $runSheet->assertSee('/driver-sw.js');
        $this->assertFileExists(public_path('driver-sw.js'));

        // Driver QR Check-In using full scanned voucher QR URL
        $scannedQrUrl = url('/booking/'.$booking->reference.'/voucher?boarding=board-secret-token-lucas-001');
        $this->postJson(route('driver.check-in', ['token' => $driver->access_token]), [
            'reference' => $scannedQrUrl,
        ])->assertOk()->assertJson([
            'success' => true,
            'reference' => $booking->reference,
            'pickup_status' => 'picked_up',
            'waivers_signed' => 1,
        ]);

        $this->assertNotNull($booking->fresh()->checked_in_at);

        // 6. 24h Pre-Tour Pickup Reminder Command (idempotent)
        $tomorrowBooking = Booking::create([
            'reference' => 'DDT261227REM1',
            'tour_id' => $this->safariTour->id,
            'tier_id' => $this->premiumTier->id,
            'tour_name' => $this->safariTour->name,
            'tour_date' => now('Asia/Dubai')->addDay()->toDateString(),
            'adults' => 2,
            'name' => 'Elena Rossi',
            'email' => 'elena.rossi@milano-travel.it',
            'phone' => '+393471234589',
            'pickup_location' => 'Downtown Dubai',
            'subtotal' => 240.00,
            'total' => 240.00,
            'status' => 'confirmed',
        ]);

        $this->assertSame(0, Artisan::call('tours:send-pickup-reminders'));
        $this->assertNotNull($tomorrowBooking->fresh()->pickup_reminder_sent_at);
    }

    public function test_wave4_webhooks_ssrf_octo_crs_mcp_server_staging_preview_diff_focal_and_ai_copilot(): void
    {
        // 1. Outbound HMAC Webhooks SSRF Protection & Signed Delivery
        $webhookSvc = app(OutboundWebhookService::class);

        try {
            $webhookSvc->createEndpoint('Insecure HTTP', 'http://hooks.partner.example/test', ['booking.confirmed']);
            $this->fail('Expected HTTP webhook URL to be rejected.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('HTTPS', $e->getMessage());
        }

        try {
            $webhookSvc->createEndpoint('SSRF Localhost', 'https://127.0.0.1/internal', ['booking.confirmed']);
            $this->fail('Expected localhost SSRF webhook URL to be rejected.');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        Http::fake([
            'https://hooks.ota-partner.example/*' => Http::response(['received' => true], 200),
        ]);

        $createdHook = $webhookSvc->createEndpoint(
            'OTA Sync Hook',
            'https://hooks.ota-partner.example/dunes-events',
            ['booking.confirmed', 'booking.cancelled', 'ops.morning_briefing'],
            $this->superAdmin->id,
            'whsec_fixed_test_secret_1234567890'
        );

        $delivered = $webhookSvc->dispatchEvent('booking.confirmed', ['reference' => 'DDT-HOOK-001']);
        $this->assertSame(1, $delivered);
        $this->assertDatabaseHas('webhook_deliveries', [
            'webhook_endpoint_id' => $createdHook['endpoint']->id,
            'event_name' => 'booking.confirmed',
            'status' => 'delivered',
            'response_status' => 200,
        ]);

        Http::assertSent(function ($request) {
            $sigHeader = (string) ($request->header('X-Dunes-Signature-256')[0] ?? '');
            $expected = 'sha256='.hash_hmac('sha256', $request->body(), 'whsec_fixed_test_secret_1234567890');

            return hash_equals($expected, $sigHeader);
        });

        // 2. OCTO v1 Core CRS API (401 unauthenticated, read vs write scope enforcement, full reservation lifecycle)
        $this->getJson('/api/octo/v1/products')->assertStatus(401);

        $keySvc = app(ApiKeyService::class);
        $readOnlyKey = $keySvc->issueKey('Read Only Aggregator', ['octo:read'])['plain_text_key'];
        $writeKey = $keySvc->issueKey('Full Booking OTA', ['octo:read', 'octo:write'])['plain_text_key'];

        $this->withHeader('Authorization', 'Bearer '.$readOnlyKey)
            ->getJson('/api/octo/v1/products')
            ->assertOk()
            ->assertJsonFragment(['id' => $this->safariTour->slug]);

        $availDate = now('Asia/Dubai')->addDays(5)->toDateString();
        $this->withHeader('Authorization', 'Bearer '.$readOnlyKey)
            ->postJson('/api/octo/v1/availability', [
                'productId' => $this->safariTour->slug,
                'optionId' => (string) $this->premiumTier->id,
                'localDateStart' => $availDate,
                'localDateEnd' => $availDate,
            ])
            ->assertOk()
            ->assertJsonFragment(['available' => true]);

        // Read-only key CANNOT create bookings
        $octoBookingPayload = [
            'productId' => $this->safariTour->slug,
            'optionId' => (string) $this->premiumTier->id,
            'localDate' => $availDate,
            'unitItems' => [
                ['unitId' => 'ADULT'],
                ['unitId' => 'ADULT'],
            ],
            'contact' => [
                'fullName' => 'Hannah Abbott',
                'emailAddress' => 'hannah.abbott@london-guest.co.uk',
                'phoneNumber' => '+447700900811',
            ],
            'pickupPoint' => 'Atlantis The Royal',
        ];

        $this->withHeader('Authorization', 'Bearer '.$readOnlyKey)
            ->postJson('/api/octo/v1/bookings', $octoBookingPayload)
            ->assertStatus(401);

        // Write key creates, fetches, and cancels OCTO booking cleanly
        $createdOcto = $this->withHeader('Authorization', 'Bearer '.$writeKey)
            ->postJson('/api/octo/v1/bookings', $octoBookingPayload)
            ->assertStatus(201)
            ->assertJson(['status' => 'CONFIRMED']);

        $octoUuid = (string) $createdOcto->json('uuid');
        $this->assertNotEmpty($octoUuid);

        $this->withHeader('Authorization', 'Bearer '.$writeKey)
            ->getJson('/api/octo/v1/bookings/'.$octoUuid)
            ->assertOk()
            ->assertJson(['uuid' => $octoUuid, 'status' => 'CONFIRMED']);

        $this->withHeader('Authorization', 'Bearer '.$writeKey)
            ->deleteJson('/api/octo/v1/bookings/'.$octoUuid)
            ->assertOk()
            ->assertJson(['uuid' => $octoUuid, 'status' => 'CANCELLED']);

        // 3. Direct Booking MCP Server (JSON-RPC 2.0)
        $this->getJson('/api/v1/mcp')->assertOk()->assertJsonFragment(['protocolVersion' => '2025-03-26']);

        $this->postJson('/api/v1/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
        ])->assertOk()->assertJsonPath('result.protocolVersion', '2025-03-26');

        $toolsList = $this->postJson('/api/v1/mcp', [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/list',
        ])->assertOk();
        $this->assertCount(5, $toolsList->json('result.tools'));

        $directCheckoutCall = $this->postJson('/api/v1/mcp', [
            'jsonrpc' => '2.0',
            'id' => 3,
            'method' => 'tools/call',
            'params' => [
                'name' => 'create_direct_checkout_link',
                'arguments' => [
                    'tour_slug_or_id' => $this->safariTour->slug,
                    'tier_slug_or_id' => $this->premiumTier->slug,
                    'date' => $availDate,
                    'adults' => 2,
                    'children' => 1,
                    'pickup_area' => 'Dubai Marina',
                ],
            ],
        ])->assertOk();

        $this->assertFalse((bool) $directCheckoutCall->json('result.isError'));
        $this->assertStringContainsString('utm_source=ai_mcp', (string) $directCheckoutCall->json('result.content.0.text'));

        // 4. Signed Staging Preview, Side-by-Side Revision Diff & DAM Focal Point
        $draftPost = BlogPost::create([
            'title' => 'Unpublished Winter Glamping Guide',
            'slug' => 'unpublished-winter-glamping-guide-w4',
            'excerpt' => 'Private editorial draft excerpt',
            'content' => '<p>Draft desert glamping body content.</p>',
            'status' => 'draft',
        ]);

        // Public blog route does not expose draft post, whereas HMAC-signed preview renders 200 with noindex
        $signedPreviewUrl = StagingPreviewController::generateSignedUrl('blog_post', $draftPost->id, 60);
        $previewResp = $this->get($signedPreviewUrl);
        $previewResp->assertOk()
            ->assertSee('STAGING PREVIEW')
            ->assertSee('Unpublished Winter Glamping Guide');
        $this->assertStringContainsString('noindex', (string) $previewResp->headers->get('X-Robots-Tag'));

        $this->get(url("/preview/blog_post/{$draftPost->id}?expires=".(time() + 600).'&sig=forged'))->assertForbidden();

        $revision = ContentRevision::create([
            'entity_type' => BlogPost::class,
            'entity_id' => $draftPost->id,
            'version_number' => 1,
            'title' => 'Old Draft Title v1',
            'snapshot' => [
                'attributes' => ['title' => 'Old Draft Title v1', 'slug' => $draftPost->slug],
                'seo_meta' => ['focus_keyword' => 'old desert keyword'],
            ],
            'change_summary' => 'Initial draft',
            'editorial_status' => 'draft',
            'created_at' => now(),
        ]);

        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.editorial.revisions.diff', $revision->id))
            ->assertOk()
            ->assertJson(['success' => true, 'revision_id' => $revision->id]);

        $asset = MediaAsset::create([
            'filename' => 'can-am-focal-test.webp',
            'original_name' => 'can-am-focal-test.webp',
            'disk' => 'public',
            'file_path' => 'images/can-am-focal-test.webp',
            'public_url' => '/images/can-am-focal-test.webp',
            'media_type' => 'image',
            'mime_type' => 'image/webp',
            'extension' => 'webp',
            'file_size_bytes' => 42000,
        ]);

        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.media.update', $asset->id), [
                'title' => 'Can-Am Maverick Red Dunes',
                'focal_x' => 32.5,
                'focal_y' => 68.0,
            ])
            ->assertOk()
            ->assertJsonFragment(['object_position' => '32.5% 68%']);

        // 5. Embedded CMS AI Operations Copilot (Domain RBAC) & Morning Executive Briefing
        $this->actingAs($this->superAdmin)->get(route('admin.copilot.index'))->assertOk();

        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.copilot.ask'), ['question' => 'Summarize revenue and net profit P&L'])
            ->assertOk()
            ->assertJson(['authorized' => true, 'intent' => 'revenue']);

        // Viewer CAN query technical_health (`system_health.view`/`audit.view`), CANNOT query revenue (`bookings.view`)!
        $this->actingAs($this->viewer)
            ->postJson(route('admin.copilot.ask'), ['question' => 'Check system and audit health'])
            ->assertOk()
            ->assertJson(['authorized' => true, 'intent' => 'technical_health']);

        $this->actingAs($this->viewer)
            ->postJson(route('admin.copilot.ask'), ['question' => 'Show revenue and net profit margin'])
            ->assertForbidden()
            ->assertJson(['authorized' => false]);

        $this->assertSame(0, Artisan::call('ops:morning-briefing'));
    }
}
