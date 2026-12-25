<?php

namespace Tests\Feature;

use App\Models\IpRule;
use App\Models\RequestLog;
use App\Models\Setting;
use App\Models\User;
use App\Models\VisitorHeatmapClick;
use App\Models\VisitorHeatmapScroll;
use App\Models\VisitorSessionRecording;
use App\Models\WhatsappInquiry;
use App\Services\IpSecurityService;
use App\Services\SessionRecordingService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SessionRecordingTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected SessionRecordingService $recordingService;

    protected IpSecurityService $ipSecurity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::first() ?: User::factory()->create();
        $this->recordingService = app(SessionRecordingService::class);
        $this->ipSecurity = app(IpSecurityService::class);
    }

    public function test_human_session_recording_batch_is_ingested_and_compressed_to_disk(): void
    {
        $sessionId = 'test-session-human-'.uniqid();
        $events = [
            ['type' => 0, 'data' => ['href' => 'http://localhost/'], 'timestamp' => 1730600000000],
            ['type' => 2, 'data' => ['node' => ['tag' => 'div']], 'timestamp' => 1730600010000],
            ['type' => 3, 'data' => ['source' => 1, 'positions' => [['x' => 100, 'y' => 200]]], 'timestamp' => 1730600030000],
        ];

        $response = $this->postJson('/api/telemetry/recordings/batch', [
            'session_id' => $sessionId,
            'events' => $events,
            'current_page' => '/tours',
            'is_final' => false,
            'is_webdriver' => false,
        ], [
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
            'REMOTE_ADDR' => '198.51.100.50',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'session_id' => $sessionId,
            'events_count' => 3,
        ]);

        // Assert record created in database
        $this->assertDatabaseHas('visitor_session_recordings', [
            'session_id' => $sessionId,
            'events_count' => 3,
            'landing_page' => '/tours',
        ]);

        $recording = VisitorSessionRecording::where('session_id', $sessionId)->first();
        $this->assertNotNull($recording);
        $this->assertNotEmpty($recording->storage_path);

        // Assert file exists on disk and is gzipped
        $filePath = storage_path('app/'.$recording->storage_path);
        $this->assertTrue(File::exists($filePath));

        // Read and decompress
        $savedEvents = $this->recordingService->getRecordingEvents($recording);
        $this->assertCount(3, $savedEvents);
        $this->assertEquals(1730600000000, $savedEvents[0]['timestamp']);

        // Clean up
        $this->recordingService->deleteRecording($recording);
    }

    public function test_automated_bots_are_strictly_rejected_and_never_recorded(): void
    {
        $sessionId = 'bot-session-'.uniqid();
        $events = [
            ['type' => 0, 'data' => [], 'timestamp' => 1730600000000],
        ];

        // 1. Bot user-agent
        $response = $this->postJson('/api/telemetry/recordings/batch', [
            'session_id' => $sessionId,
            'events' => $events,
            'current_page' => '/',
        ], [
            'User-Agent' => 'Googlebot/2.1 (+http://www.google.com/bot.html)',
        ]);

        $response->assertStatus(200);
        $response->assertJson(['skipped' => 'bot_excluded']);
        $this->assertDatabaseMissing('visitor_session_recordings', ['session_id' => $sessionId]);

        // 2. Webdriver flag
        $response2 = $this->postJson('/api/telemetry/recordings/batch', [
            'session_id' => 'bot-webdriver-'.uniqid(),
            'events' => $events,
            'is_webdriver' => true,
        ]);

        $response2->assertStatus(200);
        $response2->assertJson(['skipped' => 'bot_excluded']);
    }

    public function test_ignored_ip_firewall_rules_strictly_prevent_recording(): void
    {
        $ignoredIp = '198.51.100.88';
        IpRule::create([
            'ip_address' => $ignoredIp,
            'mode' => 'ignore_analytics',
            'status' => 'active',
            'label' => 'Internal QA Office',
        ]);
        $this->ipSecurity->clearRulesCache();

        $sessionId = 'ignored-ip-session-'.uniqid();
        $response = $this->postJson('/api/telemetry/recordings/batch', [
            'session_id' => $sessionId,
            'events' => [['type' => 0, 'timestamp' => 1730600000000]],
        ], [
            'REMOTE_ADDR' => $ignoredIp,
            'X-Forwarded-For' => $ignoredIp,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['skipped' => 'ip_excluded']);
        $this->assertDatabaseMissing('visitor_session_recordings', ['session_id' => $sessionId]);
    }

    public function test_admin_can_retrieve_session_events_for_replay(): void
    {
        $sessionId = 'replay-test-'.uniqid();
        $events = [
            ['type' => 0, 'data' => ['node' => 'html'], 'timestamp' => 1730600000000],
            ['type' => 2, 'data' => ['node' => 'body'], 'timestamp' => 1730600010000],
        ];

        $recording = $this->recordingService->ingestBatch($sessionId, $events, [
            'client_ip' => '198.51.100.99',
            'device_type' => 'desktop',
            'browser_name' => 'Chrome',
            'current_page' => '/contact',
        ]);

        $this->assertNotNull($recording);

        // Guest cannot access admin events
        $guestRes = $this->getJson("/admin/analytics/recordings/{$recording->id}/events");
        $guestRes->assertStatus(401);

        // Authenticated admin can access events
        $authRes = $this->actingAs($this->admin)->getJson("/admin/analytics/recordings/{$recording->id}/events");
        $authRes->assertStatus(200);
        $authRes->assertJson([
            'success' => true,
            'events_count' => 2,
            'recording' => [
                'session_id' => $sessionId,
                'device_type' => 'desktop',
            ],
        ]);

        $this->recordingService->deleteRecording($recording);
    }

    public function test_admin_can_access_recordings_index_page(): void
    {
        VisitorSessionRecording::create([
            'session_id' => 'view-test-'.uniqid(),
            'client_ip' => '198.51.100.11',
            'country' => 'United Arab Emirates',
            'city' => 'Dubai',
            'device_type' => 'desktop',
            'landing_page' => '/tours',
            'duration_seconds' => 45,
            'events_count' => 12,
            'is_starred' => false,
            'has_inquiry' => false,
        ]);

        $response = $this->actingAs($this->admin)->get('/admin/analytics/recordings');
        $response->assertStatus(200);
        $response->assertSee('Session Recordings & Replay');
    }

    public function test_admin_can_toggle_starred_status_on_recording(): void
    {
        $recording = VisitorSessionRecording::create([
            'session_id' => 'star-test-'.uniqid(),
            'client_ip' => '198.51.100.77',
            'is_starred' => false,
            'started_at' => now(),
        ]);

        $response = $this->actingAs($this->admin)->postJson("/admin/analytics/recordings/{$recording->id}/toggle-star");
        $response->assertStatus(200);
        $response->assertJson(['success' => true, 'is_starred' => true]);

        $this->assertTrue($recording->fresh()->is_starred);
    }

    public function test_retention_purge_command_removes_old_recordings_and_preserves_starred(): void
    {
        // 1. Old unstarred recording (20 days old)
        $oldUnstarred = VisitorSessionRecording::create([
            'session_id' => 'old-unstarred-'.uniqid(),
            'client_ip' => '198.51.100.11',
            'is_starred' => false,
        ]);
        DB::table('visitor_session_recordings')
            ->where('id', $oldUnstarred->id)
            ->update(['created_at' => now()->subDays(20)->toDateTimeString()]);

        // 2. Old starred recording (20 days old) - MUST be preserved!
        $oldStarred = VisitorSessionRecording::create([
            'session_id' => 'old-starred-'.uniqid(),
            'client_ip' => '198.51.100.12',
            'is_starred' => true,
        ]);
        DB::table('visitor_session_recordings')
            ->where('id', $oldStarred->id)
            ->update(['created_at' => now()->subDays(20)->toDateTimeString()]);

        // 3. Fresh recording (2 days old)
        $freshRec = VisitorSessionRecording::create([
            'session_id' => 'fresh-rec-'.uniqid(),
            'client_ip' => '198.51.100.13',
            'is_starred' => false,
        ]);

        // Run purge command with 14-day threshold
        $this->artisan('telemetry:purge-recordings', ['--days' => 14])
            ->assertExitCode(0);

        // Assert old unstarred was pruned
        $this->assertDatabaseMissing('visitor_session_recordings', ['id' => $oldUnstarred->id]);

        // Assert old starred was preserved
        $this->assertDatabaseHas('visitor_session_recordings', ['id' => $oldStarred->id]);

        // Assert fresh recording was preserved
        $this->assertDatabaseHas('visitor_session_recordings', ['id' => $freshRec->id]);
    }

    public function test_gzip_base64_payload_and_out_of_order_batches_sort_meta_before_fullsnapshot(): void
    {
        $sessionId = 'gz-multipage-'.uniqid();

        // Batch B (later incremental scroll) arrives BEFORE Batch A (initial Meta + FullSnapshot sharing identical timestamp)
        $batchLater = [
            ['type' => 3, 'data' => ['source' => 3, 'x' => 0, 'y' => 250], 'timestamp' => 1730600005000],
        ];
        $this->postJson('/api/telemetry/recordings/batch', [
            'session_id' => $sessionId,
            'events' => $batchLater,
            'current_page' => '/',
        ], [
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
            'REMOTE_ADDR' => '198.51.100.60',
        ])->assertStatus(200)->assertJson(['success' => true]);

        // Now send compressed gzip+base64 initial batch with FullSnapshot (2) placed BEFORE Meta (4) at same timestamp
        $batchInitial = [
            ['type' => 2, 'data' => ['node' => ['id' => 1, 'type' => 0]], 'timestamp' => 1730600000000],
            ['type' => 4, 'data' => ['href' => 'https://dunesdiscoverytourism.com/', 'width' => 1280, 'height' => 800], 'timestamp' => 1730600000000],
        ];
        $gzB64 = base64_encode(gzencode(json_encode($batchInitial)));

        // Simulate text/plain beacon payload parsing as well as events_gz_b64 decoding
        $rawRes = $this->call('POST', '/api/telemetry/recordings/batch', [], [], [], [
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
            'REMOTE_ADDR' => '198.51.100.60',
            'CONTENT_TYPE' => 'text/plain;charset=UTF-8',
        ], json_encode([
            'session_id' => $sessionId,
            'events_gz_b64' => $gzB64,
            'current_page' => '/tours',
            'is_final' => true,
        ]));
        $rawRes->assertStatus(200)->assertJson(['success' => true, 'session_id' => $sessionId, 'events_count' => 3]);

        $recording = VisitorSessionRecording::where('session_id', $sessionId)->firstOrFail();
        $eventsRes = $this->actingAs($this->admin)->getJson("/admin/analytics/recordings/{$recording->id}/events");
        $eventsRes->assertStatus(200)->assertJson([
            'success' => true,
            'replayable' => true,
            'has_full_snapshot' => true,
            'events_count' => 3,
        ]);

        // Assert Meta (4) strictly precedes FullSnapshot (2), which precedes Incremental (3)
        $returnedTypes = array_column($eventsRes->json('events'), 'type');
        $this->assertSame([4, 2, 3], $returnedTypes);
        $this->assertCount(1, $eventsRes->json('pages'));

        $this->recordingService->deleteRecording($recording);
    }

    public function test_incomplete_stream_without_fullsnapshot_is_flagged_unreplayable_and_missing_meta_is_synthesized(): void
    {
        $orphanId = 'orphan-inc-'.uniqid();
        $orphan = $this->recordingService->ingestBatch($orphanId, [
            ['type' => 3, 'data' => ['source' => 1], 'timestamp' => 1730600001000],
            ['type' => 3, 'data' => ['source' => 1], 'timestamp' => 1730600002000],
        ], ['client_ip' => '198.51.100.61', 'current_page' => '/']);

        $orphanRes = $this->actingAs($this->admin)->getJson("/admin/analytics/recordings/{$orphan->id}/events");
        $orphanRes->assertStatus(200)->assertJson([
            'success' => true,
            'replayable' => false,
            'has_full_snapshot' => false,
        ]);
        $this->assertNotEmpty($orphanRes->json('reason'));
        $this->recordingService->deleteRecording($orphan);

        // Stream with FullSnapshot + trailing incremental, preceded by orphan type 3 and missing Meta
        $noMetaId = 'no-meta-'.uniqid();
        $noMeta = $this->recordingService->ingestBatch($noMetaId, [
            ['type' => 3, 'data' => ['source' => 1], 'timestamp' => 1730600000500],
            ['type' => 2, 'data' => ['node' => ['id' => 1]], 'timestamp' => 1730600001000],
            ['type' => 3, 'data' => ['source' => 3], 'timestamp' => 1730600003000],
        ], ['client_ip' => '198.51.100.62', 'device_type' => 'mobile', 'current_page' => '/tours']);

        $repairedRes = $this->actingAs($this->admin)->getJson("/admin/analytics/recordings/{$noMeta->id}/events");
        $repairedRes->assertStatus(200)->assertJson([
            'success' => true,
            'replayable' => true,
            'has_full_snapshot' => true,
            'has_meta' => false,
        ]);
        $repairedEvents = $repairedRes->json('events');
        // Leading orphan type 3 stripped so playback starts at FullSnapshot + mobile recommended_meta supplied for player
        $this->assertSame([2, 3], array_column($repairedEvents, 'type'));
        $this->assertSame(390, $repairedRes->json('recommended_meta.width'));
        $this->recordingService->deleteRecording($noMeta);
    }

    public function test_recording_ingestion_classifies_traffic_sources_and_falls_back_to_request_logs(): void
    {
        $events = [
            ['type' => 4, 'data' => ['href' => 'https://dunesdiscoverytourism.com/', 'width' => 1280, 'height' => 800], 'timestamp' => 1730600000000],
            ['type' => 2, 'data' => ['node' => ['id' => 1]], 'timestamp' => 1730600001000],
        ];

        $headers = ['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'];

        // 1. Google Ads via gclid & campaign
        $gadsSid = 'gads-'.uniqid();
        $this->postJson('/api/telemetry/recordings/batch', [
            'session_id' => $gadsSid,
            'events' => $events,
            'current_page' => '/evening-desert-safari-dubai',
            'landing_url' => '/evening-desert-safari-dubai?gclid=CjwKCAj123&utm_campaign=dubai_safari_search',
            'gclid' => 'CjwKCAj123',
            'utm_campaign' => 'dubai_safari_search',
        ], array_merge($headers, ['REMOTE_ADDR' => '198.51.100.71']))->assertStatus(200);

        $gadsRec = VisitorSessionRecording::where('session_id', $gadsSid)->firstOrFail();
        $this->assertSame('Google Ads', $gadsRec->traffic_channel);
        $this->assertSame('CjwKCAj123', $gadsRec->gclid);
        $this->assertSame('dubai_safari_search', $gadsRec->utm_campaign);

        // 2. Instagram via referrer & igshid
        $igSid = 'ig-'.uniqid();
        $this->postJson('/api/telemetry/recordings/batch', [
            'session_id' => $igSid,
            'events' => $events,
            'current_page' => '/tours',
            'referrer_url' => 'https://l.instagram.com/',
        ], array_merge($headers, ['REMOTE_ADDR' => '198.51.100.72']))->assertStatus(200);

        $igRec = VisitorSessionRecording::where('session_id', $igSid)->firstOrFail();
        $this->assertSame('Instagram', $igRec->traffic_channel);

        // 3. Facebook via fbclid without paid medium
        $fbSid = 'fb-'.uniqid();
        $this->postJson('/api/telemetry/recordings/batch', [
            'session_id' => $fbSid,
            'events' => $events,
            'current_page' => '/',
            'fbclid' => 'IwAR_fb_999',
            'referrer_url' => 'https://m.facebook.com/',
        ], array_merge($headers, ['REMOTE_ADDR' => '198.51.100.73']))->assertStatus(200);

        $fbRec = VisitorSessionRecording::where('session_id', $fbSid)->firstOrFail();
        $this->assertSame('Facebook', $fbRec->traffic_channel);
        $this->assertSame('IwAR_fb_999', $fbRec->fbclid);

        // 4. Organic Search
        $orgSid = 'org-'.uniqid();
        $this->postJson('/api/telemetry/recordings/batch', [
            'session_id' => $orgSid,
            'events' => $events,
            'current_page' => '/',
            'referrer_url' => 'https://www.google.ae/',
        ], array_merge($headers, ['REMOTE_ADDR' => '198.51.100.74']))->assertStatus(200);

        $orgRec = VisitorSessionRecording::where('session_id', $orgSid)->firstOrFail();
        $this->assertSame('Organic Search', $orgRec->traffic_channel);

        // 5. Fallback to recent RequestLog when telemetry omits attribution
        $fallbackIp = '198.51.100.75';
        RequestLog::create([
            'entity_type' => 'pageview',
            'request_method' => 'GET',
            'request_uri' => '/morning-desert-safari-dubai',
            'query_string' => 'gad_source=1&gclid=FALLBACK_GCLID_77',
            'client_ip' => $fallbackIp,
            'request_timestamp' => now()->subMinutes(2),
            'utm_source' => 'google_ads',
            'utm_campaign' => 'morning_campaign',
        ]);

        $fbkSid = 'fbk-'.uniqid();
        $this->postJson('/api/telemetry/recordings/batch', [
            'session_id' => $fbkSid,
            'events' => $events,
            'current_page' => '/morning-desert-safari-dubai',
        ], array_merge($headers, ['REMOTE_ADDR' => $fallbackIp]))->assertStatus(200);

        $fbkRec = VisitorSessionRecording::where('session_id', $fbkSid)->firstOrFail();
        $this->assertSame('Google Ads', $fbkRec->traffic_channel);
        $this->assertSame('FALLBACK_GCLID_77', $fbkRec->gclid);

        foreach ([$gadsRec, $igRec, $fbRec, $orgRec, $fbkRec] as $rec) {
            $this->recordingService->deleteRecording($rec);
        }
    }

    public function test_engagement_metrics_sync_from_batch_and_heatmap_endpoints(): void
    {
        $sid = 'eng-'.uniqid();
        $headers = ['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36', 'REMOTE_ADDR' => '198.51.100.81'];

        $this->postJson('/api/telemetry/recordings/batch', [
            'session_id' => $sid,
            'events' => [
                ['type' => 4, 'data' => ['href' => 'https://dunesdiscoverytourism.com/', 'width' => 1280, 'height' => 800], 'timestamp' => 1730600000000],
                ['type' => 2, 'data' => ['node' => ['id' => 1]], 'timestamp' => 1730600001000],
            ],
            'current_page' => '/',
            'max_scroll_percent' => 45,
            'clicks_count' => 2,
            'pages_count' => 2,
        ], $headers)->assertStatus(200);

        $rec = VisitorSessionRecording::where('session_id', $sid)->firstOrFail();
        $this->assertSame(45, $rec->max_scroll_percent);
        $this->assertSame(2, $rec->clicks_count);
        $this->assertSame(2, $rec->pages_count);

        // Heatmap click and deeper scroll endpoints increment & advance recording engagement metrics
        $this->postJson('/api/telemetry/heatmaps/click', [
            'session_id' => $sid,
            'page_path' => '/tours',
            'x_ratio' => 0.5,
            'y_ratio' => 0.4,
            'click_x' => 500,
            'click_y' => 400,
            'viewport_width' => 1280,
            'viewport_height' => 800,
            'target_tag' => 'BUTTON',
            'target_text' => 'Book Now',
        ], $headers)->assertStatus(200)->assertJson(['success' => true]);

        $this->postJson('/api/telemetry/heatmaps/scroll', [
            'session_id' => $sid,
            'page_path' => '/tours',
            'max_scroll_percent' => 88,
            'viewport_height' => 800,
            'page_height' => 3200,
        ], $headers)->assertStatus(200)->assertJson(['success' => true]);

        $rec->refresh();
        $this->assertSame(3, $rec->clicks_count);
        $this->assertSame(88, $rec->max_scroll_percent);

        $this->recordingService->deleteRecording($rec);
    }

    public function test_backfill_migration_populates_legacy_attribution_and_engagement(): void
    {
        $sid = 'legacy-'.uniqid();
        $ip = '198.51.100.85';
        $created = now()->subHours(2);

        $rec = VisitorSessionRecording::create([
            'session_id' => $sid,
            'client_ip' => $ip,
            'device_type' => 'mobile',
            'landing_page' => '/',
            'exit_page' => '/tours',
            'traffic_channel' => null,
            'max_scroll_percent' => 0,
            'clicks_count' => 0,
            'pages_count' => 1,
            'started_at' => $created,
            'last_event_at' => $created->copy()->addMinutes(2),
        ]);
        DB::table('visitor_session_recordings')->where('id', $rec->id)->update(['created_at' => $created]);

        RequestLog::create([
            'entity_type' => 'pageview',
            'request_method' => 'GET',
            'request_uri' => '/',
            'client_ip' => $ip,
            'request_timestamp' => $created->copy()->subMinutes(1),
            'referrer_url' => 'https://www.instagram.com/',
            'utm_source' => 'instagram',
        ]);

        VisitorHeatmapClick::create([
            'session_id' => $sid,
            'page_path' => '/',
            'device_type' => 'mobile',
            'created_at' => $created->copy()->addSeconds(20),
        ]);
        VisitorHeatmapClick::create([
            'session_id' => $sid,
            'page_path' => '/tours',
            'device_type' => 'mobile',
            'created_at' => $created->copy()->addSeconds(50),
        ]);
        VisitorHeatmapScroll::create([
            'session_id' => $sid,
            'page_path' => '/tours',
            'device_type' => 'mobile',
            'max_scroll_percent' => 76,
            'created_at' => $created->copy()->addSeconds(55),
        ]);

        $migration = require database_path('migrations/2026_11_29_000002_add_attribution_and_engagement_to_visitor_session_recordings.php');
        $migration->up();

        $rec->refresh();
        $this->assertSame('Instagram', $rec->traffic_channel);
        $this->assertSame(2, $rec->clicks_count);
        $this->assertSame(76, $rec->max_scroll_percent);
        $this->assertSame(2, $rec->pages_count);

        // Also verify fallback attribution from bookings (uses `referrer`, NOT `initial_referrer`)
        $bookingSid = 'legacy-booking-'.uniqid();
        $bookingIp = '198.51.100.86';
        $rec2 = VisitorSessionRecording::create([
            'session_id' => $bookingSid,
            'client_ip' => $bookingIp,
            'device_type' => 'desktop',
            'landing_page' => '/evening-desert-safari-dubai',
            'traffic_channel' => null,
            'started_at' => $created,
            'last_event_at' => $created->copy()->addMinutes(1),
        ]);
        DB::table('visitor_session_recordings')->where('id', $rec2->id)->update(['created_at' => $created]);

        $tourId = DB::table('tours')->value('id');
        DB::table('bookings')->insert([
            'reference' => 'DDT-MIG-'.strtoupper(substr(uniqid(), -6)),
            'tour_id' => $tourId,
            'tour_name' => 'Evening Desert Safari Dubai',
            'tour_date' => now()->addDays(2)->toDateString(),
            'adults' => 2,
            'name' => 'Migration Attribution Guest',
            'email' => 'mig-attr@example.com',
            'phone' => '+971500000001',
            'original_total' => 450,
            'subtotal' => 450,
            'addons_total' => 0,
            'discount_amount' => 0,
            'total' => 450,
            'payment_amount' => 0,
            'balance_due' => 450,
            'currency' => 'AED',
            'status' => 'confirmed',
            'draft_token' => $bookingSid,
            'ip_address' => $bookingIp,
            'referrer' => 'https://www.google.ae/search?q=dubai+desert+safari',
            'gclid' => 'GCLID_BOOKING_FALLBACK_1',
            'created_at' => $created->copy()->addSeconds(30),
            'updated_at' => $created->copy()->addSeconds(30),
        ]);

        $migration->up();

        $rec2->refresh();
        $this->assertSame('Google Ads', $rec2->traffic_channel);
        $this->assertSame('GCLID_BOOKING_FALLBACK_1', $rec2->gclid);
    }

    public function test_admin_recordings_hub_displays_source_insights_columns_filters_and_event_meta(): void
    {
        $gadsRec = VisitorSessionRecording::create([
            'session_id' => 'hub-gads-'.uniqid(),
            'client_ip' => '198.51.100.91',
            'country' => 'United Arab Emirates',
            'city' => 'Dubai',
            'device_type' => 'desktop',
            'traffic_channel' => 'Google Ads',
            'utm_campaign' => 'desert_search_2026',
            'gclid' => 'GADS_999',
            'landing_page' => '/evening-desert-safari-dubai',
            'duration_seconds' => 140,
            'events_count' => 120,
            'max_scroll_percent' => 82,
            'clicks_count' => 5,
            'pages_count' => 3,
            'has_inquiry' => true,
        ]);

        $fbRec = VisitorSessionRecording::create([
            'session_id' => 'hub-fb-'.uniqid(),
            'client_ip' => '198.51.100.92',
            'country' => 'United Kingdom',
            'city' => 'London',
            'device_type' => 'mobile',
            'traffic_channel' => 'Facebook',
            'fbclid' => 'FB_888',
            'landing_page' => '/',
            'duration_seconds' => 55,
            'events_count' => 45,
            'max_scroll_percent' => 48,
            'clicks_count' => 2,
            'pages_count' => 1,
            'has_inquiry' => false,
        ]);

        $igRec = VisitorSessionRecording::create([
            'session_id' => 'hub-ig-'.uniqid(),
            'client_ip' => '198.51.100.93',
            'country' => 'Saudi Arabia',
            'city' => 'Riyadh',
            'device_type' => 'mobile',
            'traffic_channel' => 'Instagram',
            'landing_page' => '/tours',
            'duration_seconds' => 35,
            'events_count' => 30,
            'max_scroll_percent' => 60,
            'clicks_count' => 1,
            'pages_count' => 1,
            'has_inquiry' => false,
        ]);

        $directRec = VisitorSessionRecording::create([
            'session_id' => 'hub-direct-'.uniqid(),
            'client_ip' => '198.51.100.94',
            'country' => 'India',
            'city' => 'Mumbai',
            'device_type' => 'desktop',
            'traffic_channel' => 'Direct',
            'landing_page' => '/',
            'duration_seconds' => 10,
            'events_count' => 15,
            'max_scroll_percent' => 15,
            'clicks_count' => 0,
            'pages_count' => 1,
            'has_inquiry' => false,
        ]);

        // Main dashboard renders insight card, source breakdown counts, and both new table columns
        $res = $this->actingAs($this->admin)->get('/admin/analytics/recordings');
        $res->assertStatus(200);
        $res->assertSee('Traffic Sources &amp; Acquisition Insights', false);
        $res->assertSee('Traffic Source');
        $res->assertSee('Engagement');
        $res->assertSee('FB 1');
        $res->assertSee('IG 1');
        $res->assertSee('desert_search_2026');
        $res->assertSee('82%');
        $res->assertSee('5 clicks');

        // Filter by ?source=google_ads
        $gRes = $this->actingAs($this->admin)->get('/admin/analytics/recordings?source=google_ads');
        $gRes->assertStatus(200)
            ->assertSee($gadsRec->client_ip)
            ->assertDontSee($fbRec->client_ip)
            ->assertDontSee($directRec->client_ip);

        // Filter by ?source=social (returns FB + IG)
        $sRes = $this->actingAs($this->admin)->get('/admin/analytics/recordings?source=social');
        $sRes->assertStatus(200)
            ->assertSee($fbRec->client_ip)
            ->assertSee($igRec->client_ip)
            ->assertDontSee($gadsRec->client_ip)
            ->assertDontSee($directRec->client_ip);

        // Filter by ?source=instagram
        $iRes = $this->actingAs($this->admin)->get('/admin/analytics/recordings?source=instagram');
        $iRes->assertStatus(200)
            ->assertSee($igRec->client_ip)
            ->assertDontSee($fbRec->client_ip);

        // Filter by ?source=direct
        $dRes = $this->actingAs($this->admin)->get('/admin/analytics/recordings?source=direct');
        $dRes->assertStatus(200)
            ->assertSee($directRec->client_ip)
            ->assertDontSee($gadsRec->client_ip);

        // Replay events JSON exposes new attribution & engagement fields
        $eventsRes = $this->actingAs($this->admin)->getJson("/admin/analytics/recordings/{$gadsRec->id}/events");
        $eventsRes->assertStatus(200)->assertJsonPath('recording.traffic_channel', 'Google Ads')
            ->assertJsonPath('recording.max_scroll_percent', 82)
            ->assertJsonPath('recording.clicks_count', 5)
            ->assertJsonPath('recording.pages_count', 3);
    }

    public function test_session_recorder_disables_all_input_masking_and_captures_live_inputs(): void
    {
        $telemetryJs = File::get(public_path('assets/js/dunes-telemetry.js'));

        $this->assertStringContainsString('maskAllInputs: false', $telemetryJs);
        $this->assertStringNotContainsString('maskAllInputs: true', $telemetryJs);
        $this->assertStringContainsString("input: 'all'", $telemetryJs);
        $this->assertStringContainsString('email: false', $telemetryJs);
        $this->assertStringContainsString('tel: false', $telemetryJs);
        $this->assertStringContainsString('text: false', $telemetryJs);
        $this->assertStringContainsString('textarea: false', $telemetryJs);
        $this->assertStringContainsString('number: false', $telemetryJs);
        $this->assertStringContainsString('password: true', $telemetryJs);
        $this->assertStringContainsString('maskTextSelector: null', $telemetryJs);
        $this->assertStringContainsString("pathLower === '/login'", $telemetryJs);
        $this->assertStringContainsString("cleanPath.startsWith('/profile/')", $telemetryJs);
        $this->assertStringContainsString("cleanPath.startsWith('/driver/')", $telemetryJs);
        $this->assertStringNotContainsString("addEventListener('beforeunload'", $telemetryJs);

        // Verify CMS session_recordings_enabled toggle propagates into frontend DunesConfig
        Setting::updateOrCreate(
            ['setting_key' => 'session_recordings_enabled'],
            ['setting_value' => '0']
        );
        app(SettingsService::class)->clearCache();

        $homeDisabled = $this->get('/');
        $homeDisabled->assertStatus(200);
        $homeDisabled->assertSee('recordings_enabled: false', false);

        Setting::updateOrCreate(
            ['setting_key' => 'session_recordings_enabled'],
            ['setting_value' => '1']
        );
        app(SettingsService::class)->clearCache();

        $homeEnabled = $this->get('/');
        $homeEnabled->assertStatus(200);
        $homeEnabled->assertSee('recordings_enabled: true', false);
    }

    public function test_recordings_replay_modal_and_table_expose_responsive_controls_without_masking_notice(): void
    {
        VisitorSessionRecording::create([
            'session_id' => 'resp-ctrl-'.uniqid(),
            'client_ip' => '198.51.100.98',
            'country' => 'United Arab Emirates',
            'city' => 'Dubai',
            'device_type' => 'desktop',
            'landing_page' => '/evening-desert-safari-dubai',
            'duration_seconds' => 65,
            'events_count' => 50,
            'is_starred' => false,
            'has_inquiry' => false,
        ]);

        $res = $this->actingAs($this->admin)->get('/admin/analytics/recordings');
        $res->assertStatus(200);
        $res->assertSee('Real Unmasked DOM &amp; Form Capture', false);
        $res->assertDontSee('Inputs &amp; Cards Masked for Traveler Privacy', false);
        $res->assertSee('id="rrweb-cinema-body"', false);
        $res->assertSee('h-[calc(100dvh-12px)]', false);
        $res->assertSee('computePlayerDimensions()', false);
        $res->assertSee('resizePlayer()', false);
        $res->assertSee('destroyPlayerInstance()', false);
        $res->assertSee('sticky right-0', false);
        $res->assertSee('rrweb-player.min.css?v=', false);
        $res->assertSee('rrweb-player.min.js?v=', false);

        $playerCss = File::get(public_path('assets/vendor/rrweb/rrweb-player.min.css'));
        $this->assertStringContainsString('flex-wrap:wrap', $playerCss);
        $this->assertStringContainsString('.rr-player:fullscreen', $playerCss);
    }

    public function test_replay_events_api_returns_enriched_insights_interactions_and_linked_lead_for_mp4_export(): void
    {
        $sessionId = 'mp4-insights-'.uniqid();
        $ip = '198.51.100.144';

        // Create a linked WhatsApp lead on the same IP within session window
        WhatsappInquiry::create([
            'ref_code' => 'WA-MP41',
            'name' => 'Amina Al Mansoori',
            'phone' => '+971501234567',
            'email' => 'amina@example.com',
            'tour_name' => 'Evening Desert Safari Dubai',
            'client_ip' => $ip,
            'status' => 'new',
        ]);

        // Ingest realistic rrweb stream containing Meta (4), FullSnapshot (2), Click (source 2, type 2), Scroll (source 3), and 2 Inputs (source 5)
        $events = [
            ['type' => 4, 'data' => ['href' => 'https://dunesdiscoverytourism.com/evening-desert-safari-dubai', 'width' => 1440, 'height' => 900], 'timestamp' => 1730700000000],
            ['type' => 2, 'data' => ['node' => ['id' => 1, 'type' => 0]], 'timestamp' => 1730700000500],
            ['type' => 3, 'data' => ['source' => 3, 'id' => 1, 'x' => 0, 'y' => 420], 'timestamp' => 1730700004000],
            ['type' => 3, 'data' => ['source' => 2, 'type' => 2, 'id' => 15, 'x' => 410, 'y' => 260], 'timestamp' => 1730700008000],
            ['type' => 3, 'data' => ['source' => 5, 'id' => 20, 'text' => 'amina@example.com', 'isChecked' => false], 'timestamp' => 1730700012000],
            ['type' => 3, 'data' => ['source' => 5, 'id' => 21, 'text' => '+971501234567', 'isChecked' => false], 'timestamp' => 1730700016000],
        ];

        $recording = $this->recordingService->ingestBatch($sessionId, $events, [
            'client_ip' => $ip,
            'country' => 'United Arab Emirates',
            'city' => 'Dubai',
            'device_type' => 'desktop',
            'browser_name' => 'Edge',
            'os_name' => 'Windows',
            'current_page' => '/evening-desert-safari-dubai',
            'landing_url' => '/evening-desert-safari-dubai?gclid=MP4_TEST_GCLID&utm_campaign=vip_safari',
            'gclid' => 'MP4_TEST_GCLID',
            'utm_campaign' => 'vip_safari',
            'max_scroll_percent' => 78,
            'clicks_count' => 4,
            'pages_count' => 2,
        ]);

        $this->assertNotNull($recording);

        $eventsRes = $this->actingAs($this->admin)->getJson("/admin/analytics/recordings/{$recording->id}/events");
        $eventsRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('insights.engagement_label', 'High Intent')
            ->assertJsonPath('insights.attribution.channel', 'Google Ads')
            ->assertJsonPath('insights.attribution.has_gclid', true)
            ->assertJsonPath('insights.visitor.city', 'Dubai')
            ->assertJsonPath('insights.visitor.viewport_width', 1440)
            ->assertJsonPath('insights.visitor.viewport_height', 900)
            ->assertJsonPath('insights.metrics.dom_clicks', 1)
            ->assertJsonPath('insights.metrics.form_inputs', 2)
            ->assertJsonPath('insights.metrics.scroll_events', 1)
            ->assertJsonPath('insights.metrics.max_scroll_percent', 78)
            ->assertJsonPath('insights.linked_lead.type', 'WhatsApp Lead')
            ->assertJsonPath('insights.linked_lead.reference', 'WA-MP41')
            ->assertJsonPath('insights.linked_lead.name', 'Amina Al Mansoori')
            ->assertJsonPath('insights.linked_lead.phone', '+971501234567')
            ->assertJsonPath('insights.linked_lead.email', 'amina@example.com');

        // Verify Replay Modal renders Download MP4 button, Export Options, Insights Panel & Exporter Script
        $indexRes = $this->actingAs($this->admin)->get('/admin/analytics/recordings');
        $indexRes->assertStatus(200)
            ->assertSee('id="btnDownloadSessionMp4"', false)
            ->assertSee('Download MP4')
            ->assertSee('Export Session Replay (.MP4)')
            ->assertSee('Include Insights, Analytics &amp; Key Details', false)
            ->assertSee('Record &amp; Download .MP4 Video', false)
            ->assertSee('Download Insights &amp; Analytics (.JSON)', false)
            ->assertSee('Session Insights &amp; Analytics', false)
            ->assertSee('startMp4VideoExport()', false)
            ->assertSee('finishMp4ExportEarly()', false)
            ->assertSee('session-replay-exporter', false);

        $this->recordingService->deleteRecording($recording);
    }
}
