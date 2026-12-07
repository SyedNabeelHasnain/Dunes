<?php

namespace Tests\Feature;

use App\Jobs\SendMetaCapiEvent;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\PrivacyConsent;
use App\Models\Setting;
use App\Models\Tier;
use App\Models\Tour;
use App\Models\VerifiedEmail;
use App\Services\MetaCapiService;
use App\Services\NotificationManagementService;
use App\Services\ZiinaPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MetaCapiConsentTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGIN = 'https://dunes.example';

    private const WEBHOOK_SECRET = 'local-test-webhook-secret';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withCredentials();

        config(['app.url' => self::ORIGIN, 'services.ziina.webhook_secret' => self::WEBHOOK_SECRET]);
        Setting::setVal('meta_active', '1');
        Setting::setVal('meta_capi_enabled', '1');
        Setting::setVal('meta_pixel_id', '1234567890');
        Setting::setVal('meta_access_token', 'local-meta-test-token');

        Queue::fake([SendMetaCapiEvent::class]);
        Http::fake(['https://graph.facebook.com/*' => Http::response(['events_received' => 1])]);
    }

    public function test_only_same_origin_json_choices_issue_a_private_receipt(): void
    {
        $url = self::ORIGIN.'/api/v1/privacy/consent';
        $payload = $this->consentPayload('accept_all');

        $this->postJson($url, $payload, ['Origin' => 'https://different.example'])->assertForbidden();
        $this->post($url, $payload)->assertStatus(415);
        $this->assertDatabaseCount('privacy_consents', 0);

        $rejected = $this->saveConsent('reject_all');
        $this->assertNull($rejected->getCookie(PrivacyConsent::MARKETING_RECEIPT_COOKIE, false));

        $accepted = $this->saveConsent('accept_all');
        $cookie = $accepted->getCookie(PrivacyConsent::MARKETING_RECEIPT_COOKIE, false);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertTrue($cookie->isSecure());
        $this->assertSame('strict', $cookie->getSameSite());
        $this->assertSame('/', $cookie->getPath());
        $this->assertNull($cookie->getDomain());
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $cookie->getValue());
        $accepted->assertDontSee($cookie->getValue());

        $decision = PrivacyConsent::latest('id')->firstOrFail();
        $this->assertSame(hash('sha256', $cookie->getValue()), $decision->marketing_receipt_hash);
        $this->assertTrue($decision->marketing);
        $this->assertNotSame($cookie->getValue(), $accepted->json('consent.id'));
        $this->assertArrayNotHasKey('marketing_receipt_hash', $decision->toArray());
    }

    public function test_legacy_and_forged_browser_consent_cannot_queue_events(): void
    {
        $receipt = $this->grantConsent();
        $decision = PrivacyConsent::latest('id')->firstOrFail();
        $prefs = json_encode(['marketing' => true, 'id' => $decision->consent_id], JSON_THROW_ON_ERROR);

        foreach ([null, $decision->consent_id, str_repeat('f', 64)] as $untrustedReceipt) {
            $this->dispatchLead($untrustedReceipt, ['ddt_consent_v1' => $prefs]);
        }
        Queue::assertNothingPushed();

        $this->dispatchLead($receipt);
        Queue::assertPushed(SendMetaCapiEvent::class, 1);
        $job = Queue::pushed(SendMetaCapiEvent::class)->sole();
        $job->handle();

        Http::assertSent(fn (ClientRequest $request) => $request['data'][0]['event_name'] === 'Lead'
            && $request['data'][0]['event_source_url'] === self::ORIGIN.'/api/v1/welcome-offer/claim');
        Http::assertSentCount(1);
    }

    public function test_worker_suppresses_old_payloads_and_decisions_that_were_withdrawn_or_superseded(): void
    {
        $receipt = $this->grantConsent();
        $this->dispatchLead($receipt);
        $job = Queue::pushed(SendMetaCapiEvent::class)->sole();

        $lastConsentId = PrivacyConsent::latest('id')->value('consent_id');
        $this->withUnencryptedCookie(PrivacyConsent::MARKETING_RECEIPT_COOKIE, $receipt);
        $this->saveConsent('withdraw')->assertJsonPath('consent.id', $lastConsentId);
        $job->handle();

        $this->saveConsent('accept_all')->assertJsonPath('consent.id', $lastConsentId);
        $job->handle();

        $legacyJob = new SendMetaCapiEvent('Purchase', [], null, null, [], self::ORIGIN.'/thankyou');
        unserialize(serialize($legacyJob))->handle();
        Http::assertNothingSent();
    }

    public function test_worker_requires_fresh_policy_and_receipt_and_preserves_the_original_event_time(): void
    {
        $this->freezeTime();
        $receipt = $this->grantConsent();
        $eventTime = now()->timestamp;
        $this->dispatchLead($receipt);
        $job = Queue::pushed(SendMetaCapiEvent::class)->sole();

        $this->travel(1)->day();
        $job->handle();
        Http::assertSent(fn (ClientRequest $request) => $request['data'][0]['event_time'] === $eventTime);

        Setting::setVal('privacy_consent_version', '2.0');
        $job->handle();
        Http::assertSentCount(1);

        Setting::setVal('privacy_consent_version', '1.0');
        PrivacyConsent::query()->update(['consented_at' => now()->subDays(181)]);
        $job->handle();
        Http::assertSentCount(1);

        $this->travel(7)->days();
        PrivacyConsent::query()->update(['consented_at' => now()]);
        $job->handle();
        Http::assertSentCount(1);
    }

    #[DataProvider('paymentConsentChoices')]
    public function test_checkout_and_signed_cookie_less_webhook_respect_payment_consent(string $choice, string $checkoutPath): void
    {
        $receipt = $choice !== 'legacy' ? $this->grantConsent() : null;
        if ($receipt !== null) {
            $this->withUnencryptedCookie(PrivacyConsent::MARKETING_RECEIPT_COOKIE, $receipt);
        }

        $tour = Tour::create(['name' => 'CAPI Test Tour', 'slug' => 'capi-test-tour', 'status' => 'active']);
        $tier = Tier::create(['name' => 'Standard', 'slug' => 'capi-standard', 'status' => 'active']);
        $tour->tiers()->attach($tier, ['price' => 150.0]);
        VerifiedEmail::markVerified('buyer@example.com');
        $ziina = $this->mock(ZiinaPaymentService::class);
        $ziina->shouldReceive('isActive')->andReturn(true);
        $ziina->shouldReceive('createPaymentIntent')->once()->andReturn([
            'id' => 'capi-test-intent',
            'status' => 'requires_user_action',
            'redirect_url' => 'https://checkout.example.test/payment',
        ]);
        $ziina->shouldReceive('fetchPaymentIntent')->with('capi-test-intent')->once()->andReturn([
            'id' => 'capi-test-intent', 'status' => 'completed', 'amount' => 30000, 'currency_code' => 'AED',
        ]);
        $this->mock(NotificationManagementService::class)->shouldReceive('notifyBookingConfirmed')->once()->andReturn([]);

        $this->postJson(self::ORIGIN.$checkoutPath.'?private_data=omit-this', [
            'action' => 'booking',
            'tour_id' => $tour->id,
            'tier_id' => $tier->id,
            'date' => now()->addDays(2)->toDateString(),
            'adults' => 2,
            'name' => 'Test Buyer',
            'email' => 'buyer@example.com',
            'phone' => '+971501234567',
            'location' => 'Dubai Marina',
            'payment_method' => 'full',
            'landing_page' => 'https://other.example/?private_data=omit-this',
        ])->assertOk()->assertJsonPath('success', true);

        $payment = BookingPayment::where('payment_intent_id', 'capi-test-intent')->firstOrFail();
        $this->assertSame($receipt !== null, $payment->marketing_consent_record_id !== null);
        $this->assertArrayNotHasKey('marketing_consent_record_id', $payment->toArray());

        if ($choice === 'withdrawn') {
            $this->saveConsent('withdraw');
        }

        $body = json_encode(['event' => 'payment_intent.status.updated', 'data' => ['id' => 'capi-test-intent']], JSON_THROW_ON_ERROR);
        $this->call('POST', self::ORIGIN.'/api/v1/ziina/webhook', cookies: [], server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HMAC_SIGNATURE' => hash_hmac('sha256', $body, self::WEBHOOK_SECRET),
        ], content: $body)->assertOk();

        $this->assertSame('completed', $payment->fresh()->status);
        $this->assertSame('paid', Booking::findOrFail($payment->booking_id)->payment_status);

        Queue::assertPushed(SendMetaCapiEvent::class, match ($choice) {
            'granted' => 2,
            'withdrawn' => 1,
            default => 0,
        });
        foreach (Queue::pushed(SendMetaCapiEvent::class) as $job) {
            $job->handle();
        }
        if ($choice === 'granted') {
            Http::assertSent(fn (ClientRequest $request) => $request['data'][0]['event_name'] === 'InitiateCheckout'
                && $request['data'][0]['event_source_url'] === self::ORIGIN.$checkoutPath);
            Http::assertSent(fn (ClientRequest $request) => $request['data'][0]['event_name'] === 'Purchase'
                && $request['data'][0]['event_source_url'] === self::ORIGIN.'/thankyou');
            Http::assertSentCount(2);
        } else {
            Http::assertNothingSent();
        }
    }

    public static function paymentConsentChoices(): array
    {
        return [
            'current grant through the API' => ['granted', '/api/v1/booking/checkout'],
            'current grant through the booking modal' => ['granted', '/ajax.php'],
            'withdrawal' => ['withdrawn', '/api/v1/booking/checkout'],
            'legacy or no choice' => ['legacy', '/api/v1/booking/checkout'],
        ];
    }

    private function grantConsent(): string
    {
        return $this->saveConsent('accept_all')->getCookie(PrivacyConsent::MARKETING_RECEIPT_COOKIE, false)->getValue();
    }

    private function saveConsent(string $action): TestResponse
    {
        return $this->postJson(self::ORIGIN.'/api/v1/privacy/consent', $this->consentPayload($action), [
            'Origin' => self::ORIGIN,
        ])->assertOk();
    }

    private function consentPayload(string $action): array
    {
        return ['action' => $action, 'marketing' => false, 'analytics' => false, 'functional' => false];
    }

    private function dispatchLead(?string $receipt, array $cookies = []): void
    {
        if ($receipt !== null) {
            $cookies[PrivacyConsent::MARKETING_RECEIPT_COOKIE] = $receipt;
        }
        $request = Request::create('https://runtime.example/api/v1/welcome-offer/claim?private_data=omit-this', 'POST', cookies: $cookies);
        $this->app->instance('request', $request);
        app(MetaCapiService::class)->dispatchEvent('Lead');
    }
}
