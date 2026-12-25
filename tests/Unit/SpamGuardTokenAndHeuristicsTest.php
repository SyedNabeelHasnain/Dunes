<?php

namespace Tests\Unit;

use App\Services\IpSecurityService;
use App\Services\Security\ContactSpamGuardService;
use App\Services\SettingsService;
use App\Services\VisitorTrackerService;
use Mockery;
use Tests\TestCase;

class SpamGuardTokenAndHeuristicsTest extends TestCase
{
    private function makeService(array $settingsOverrides = []): ContactSpamGuardService
    {
        $settings = Mockery::mock(SettingsService::class);
        $settings->shouldReceive('get')->andReturnUsing(function (string $key, mixed $default = null) use ($settingsOverrides) {
            return array_key_exists($key, $settingsOverrides) ? $settingsOverrides[$key] : $default;
        });

        $ipSecurity = Mockery::mock(IpSecurityService::class);
        $tracker = Mockery::mock(VisitorTrackerService::class);
        $tracker->shouldReceive('resolveClientIp')->andReturn(['client_ip' => '203.0.113.10']);

        return new ContactSpamGuardService($settings, $ipSecurity, $tracker);
    }

    private function backdateToken(string $token, int $secondsAgo): string
    {
        [$encoded] = explode('.', $token, 2);
        $payload = json_decode((string) base64_decode(strtr($encoded, '-_', '+/'), true), true);
        $payload['iat'] = time() - $secondsAgo;

        $newEncoded = rtrim(strtr(base64_encode((string) json_encode($payload)), '+/', '-_'), '=');
        $secret = (string) config('app.key', 'dunes-antispam-fallback-key').'|contact-shield-v1';
        $sig = hash_hmac('sha256', $newEncoded, $secret);

        return $newEncoded.'.'.$sig;
    }

    private function solvePow(string $token, int $difficulty): string
    {
        $prefix = str_repeat('0', $difficulty);
        for ($i = 0; $i < 200000; $i++) {
            $candidate = (string) $i;
            if (str_starts_with(hash('sha256', $token.':'.$candidate), $prefix)) {
                return $candidate;
            }
        }

        $this->fail('Failed to solve micro-PoW within iteration budget.');
    }

    public function test_challenge_token_verifies_signature_context_dwell_pow_and_replay_protection(): void
    {
        $service = $this->makeService([
            'antispam_mode' => 'balanced', // difficulty = 2 (~256 hashes, instant in unit test)
            'antispam_min_dwell_seconds' => '3',
        ]);

        // Missing & tampered tokens
        $this->assertSame('missing_challenge_token', $service->verifyChallengeToken('', 'contact', null)['reason']);
        $issued = $service->issueChallengeToken('contact', '203.0.113.10');
        $this->assertSame('invalid_challenge_signature', $service->verifyChallengeToken($issued['token'].'x', 'contact', '0')['reason']);
        $this->assertSame('challenge_context_mismatch', $service->verifyChallengeToken($issued['token'], 'newsletter', '0')['reason']);

        // Immediate submit triggers submitted_too_fast
        $fastCheck = $service->verifyChallengeToken($issued['token'], 'contact', null, '203.0.113.10', false, false);
        $this->assertFalse($fastCheck['valid']);
        $this->assertSame('submitted_too_fast', $fastCheck['reason']);

        // Backdate issued_at by 10 seconds to validate PoW & replay without sleeping
        $agedToken = $this->backdateToken($issued['token'], 10);

        $missingPow = $service->verifyChallengeToken($agedToken, 'contact', '', '203.0.113.10', false, true);
        $this->assertFalse($missingPow['valid']);
        $this->assertSame('missing_pow_solution', $missingPow['reason']);

        $validNonce = $this->solvePow($agedToken, $issued['difficulty']);
        $badNonce = $validNonce === 'invalid_pow_candidate' ? 'other_bad_candidate' : 'invalid_pow_candidate';
        if (str_starts_with(hash('sha256', $agedToken.':'.$badNonce), str_repeat('0', $issued['difficulty']))) {
            $badNonce .= '_x';
        }
        $invalidPow = $service->verifyChallengeToken($agedToken, 'contact', $badNonce, '203.0.113.10', false, true);
        $this->assertFalse($invalidPow['valid']);
        $this->assertSame('invalid_pow_solution', $invalidPow['reason']);

        // Valid verification consumes nonce
        $ok = $service->verifyChallengeToken($agedToken, 'contact', $validNonce, '203.0.113.10', true, true);
        $this->assertTrue($ok['valid']);
        $this->assertTrue($ok['ip_matched']);

        // Replaying the same token is blocked
        $replay = $service->verifyChallengeToken($agedToken, 'contact', $validNonce, '203.0.113.10', true, true);
        $this->assertFalse($replay['valid']);
        $this->assertSame('challenge_token_replayed', $replay['reason']);
    }

    public function test_domain_gibberish_disposable_and_greeting_heuristics(): void
    {
        $service = $this->makeService([
            'antispam_custom_blocked_domains' => "spam-bot.org\nshady-mailer.net",
            'antispam_custom_blocked_keywords' => 'guaranteed backlinks',
        ]);

        // URL/Domain detection
        $this->assertTrue($service->containsUrlOrDomain('Visit https://evil.test now'));
        $this->assertTrue($service->containsUrlOrDomain('www.casino-drop.xyz'));
        $this->assertTrue($service->containsUrlOrDomain('promo.php'));
        $this->assertFalse($service->containsUrlOrDomain('Sarah Jenkins'));

        // Gibberish detection
        $this->assertTrue($service->isGibberishToken('v7bgl0'));
        $this->assertTrue($service->isGibberishToken('ws8rs'));
        $this->assertTrue($service->isGibberishToken('wsxrs'));
        $this->assertTrue($service->isGibberishToken('zxcvb'));
        $this->assertFalse($service->isGibberishToken('Safari'));
        $this->assertFalse($service->isGibberishToken('Dubai'));
        $this->assertFalse($service->isGibberishToken('2026'));
        $this->assertFalse($service->isGibberishToken('Book evening safari'));
        $this->assertFalse($service->isGibberishToken('مرحبا'));

        // Disposable & custom blocked domains
        $this->assertTrue($service->isDisposableOrBlockedDomain('mailinator.com'));
        $this->assertTrue($service->isDisposableOrBlockedDomain('sub.spam-bot.org'));
        $this->assertFalse($service->isDisposableOrBlockedDomain('gmail.com'));

        // Zero-reflection greeting sanitizer
        $this->assertSame('Sarah Jenkins', ContactSpamGuardService::sanitizeGreetingName('sarah jenkins'));
        $this->assertSame("Jean-Luc O'connor", ContactSpamGuardService::sanitizeGreetingName("jean-luc o'connor"));
        $this->assertSame('Valued Guest', ContactSpamGuardService::sanitizeGreetingName('Claim $3000 at https://evil.xyz'));
        $this->assertSame('Valued Guest', ContactSpamGuardService::sanitizeGreetingName('One Two Three Four Words'));

        // Full heuristic payload scoring
        $clean = $service->scorePayload([
            'name' => 'Sarah Jenkins',
            'email' => 'sarah@example.com',
            'subject' => 'Evening Safari Inquiry',
            'message' => 'Hello, we are a family of four visiting Dubai next week and would love to book a private 4x4 evening safari.',
        ], '203.0.113.10', false);
        $this->assertSame(0, $clean['score']);
        $this->assertFalse($clean['hard_block']);

        $spam = $service->scorePayload([
            'name' => 'Claim $5000 Bonus at https://slots.xyz/go-bonus.php?id=1',
            'email' => 'bot@mailinator.com',
            'subject' => 'v7bgl0',
            'message' => 'New player drop with no upfront deposit and guaranteed backlinks at https://a.test https://b.test',
        ], '203.0.113.10', false);
        $this->assertTrue($spam['hard_block']);
        $this->assertSame(100, $spam['score']);
        $this->assertContains('name_contains_url_or_domain', $spam['reasons']);
        $this->assertContains('disposable_or_blocked_email_domain', $spam['reasons']);
        $this->assertContains('gibberish_subject', $spam['reasons']);
    }
}
