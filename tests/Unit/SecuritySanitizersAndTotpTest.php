<?php

namespace Tests\Unit;

use App\Services\Security\HtmlSanitizerService;
use App\Services\Security\SafeUrlValidator;
use App\Services\Security\SvgSanitizer;
use App\Services\Security\TotpService;
use InvalidArgumentException;
use Tests\TestCase;

class SecuritySanitizersAndTotpTest extends TestCase
{
    public function test_totp_service_generates_verifies_windowed_codes_and_consumes_recovery_codes(): void
    {
        $totp = new TotpService;

        $secret = $totp->generateSecret(32);
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret);

        $uri = $totp->buildOtpAuthUri('Dunes Discovery', 'admin@dunesdiscoverytourism.com', $secret);
        $this->assertStringStartsWith('otpauth://totp/', $uri);
        $this->assertStringContainsString('secret='.$secret, $uri);
        $this->assertStringContainsString('digits=6&period=30', $uri);

        $fixedTs = 1700000010;
        $code = $totp->generateCode($secret, $fixedTs);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertTrue($totp->verifyCode($secret, $code, 1, $fixedTs));
        $this->assertTrue($totp->verifyCode($secret, $code, 1, $fixedTs + 30));
        $this->assertTrue($totp->verifyCode($secret, $code, 1, $fixedTs - 30));
        $this->assertFalse($totp->verifyCode($secret, $code, 1, $fixedTs + 120));
        $this->assertFalse($totp->verifyCode($secret, '12345', 1, $fixedTs));
        $this->assertSame(intdiv($fixedTs, 30), $totp->matchingTimeStep($secret, $code, 1, $fixedTs));

        $recovery = $totp->generateRecoveryCodes(4);
        $this->assertCount(4, $recovery['plain']);
        $this->assertCount(4, $recovery['hashed']);

        $firstPlain = $recovery['plain'][0];
        $remaining = $totp->consumeRecoveryCode($recovery['hashed'], strtolower(' '.$firstPlain.' '));
        $this->assertIsArray($remaining);
        $this->assertCount(3, $remaining);

        // Consumed code cannot be replayed
        $this->assertNull($totp->consumeRecoveryCode($remaining, $firstPlain));
        $this->assertNull($totp->consumeRecoveryCode($remaining, 'INVALID-CODE-0000'));
    }

    public function test_safe_url_validator_blocks_ssrf_vectors_and_allows_public_urls(): void
    {
        $this->assertTrue(SafeUrlValidator::isPublicIp('8.8.8.8'));
        $this->assertTrue(SafeUrlValidator::isPublicIp('1.1.1.1'));
        $this->assertFalse(SafeUrlValidator::isPublicIp('127.0.0.1'));
        $this->assertFalse(SafeUrlValidator::isPublicIp('::1'));
        $this->assertFalse(SafeUrlValidator::isPublicIp('10.0.0.1'));
        $this->assertFalse(SafeUrlValidator::isPublicIp('172.16.5.1'));
        $this->assertFalse(SafeUrlValidator::isPublicIp('192.168.1.10'));
        $this->assertFalse(SafeUrlValidator::isPublicIp('169.254.169.254'));
        $this->assertFalse(SafeUrlValidator::isPublicIp('100.64.0.1'));

        $this->assertTrue(SafeUrlValidator::isSafeUrl('https://dunesdiscoverytourism.com/tours', false));
        $this->assertTrue(SafeUrlValidator::isSafeUrl('https://8.8.8.8/resolve', false));

        $blockedUrls = [
            '',
            'file:///etc/passwd',
            'ftp://example.com/file',
            'javascript:alert(1)',
            'https://user:pass@example.com/',
            'https://example.com:22/',
            'https://localhost/admin',
            'http://127.0.0.1/internal',
            'http://169.254.169.254/latest/meta-data/',
            'http://metadata.google.internal/computeMetadata/v1/',
            'https://printer.local/status',
            'http://127.1/',
            'http://2130706433/',
            'http://0x7f000001/',
            "https://example.com/\r\nInjected: header",
        ];

        foreach ($blockedUrls as $url) {
            $this->assertFalse(SafeUrlValidator::isSafeUrl($url, false), "Expected SSRF URL to be blocked: {$url}");
        }
    }

    public function test_html_sanitizer_strips_xss_and_preserves_safe_editorial_markup(): void
    {
        $dirty = '<h2>Desert Guide</h2>'
            .'<p class="lead" onclick="alert(1)">Hello <script>alert("xss")</script><iframe src="https://evil.test"></iframe></p>'
            .'<a href="java&#x09;script:alert(1)">Bad Link</a>'
            .'<a href="//evil.test/phish">Proto Rel</a>'
            .'<a href="https://dunesdiscoverytourism.com/tours" target="_blank">Book Now</a>'
            .'<img src="data:image/png;base64,iVBORw0KGgo=" alt="Safari" onerror="alert(1)">'
            .'<!-- secret comment --><blink>Unwrapped text</blink>';

        $clean = HtmlSanitizerService::sanitize($dirty);

        $this->assertStringContainsString('<h2>Desert Guide</h2>', $clean);
        $this->assertStringContainsString('<p class="lead">Hello </p>', $clean);
        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('<iframe', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('onerror', $clean);
        $this->assertStringNotContainsString('javascript:', strtolower($clean));
        $this->assertStringNotContainsString('//evil.test', $clean);
        $this->assertStringNotContainsString('secret comment', $clean);
        $this->assertStringNotContainsString('<blink>', $clean);
        $this->assertStringContainsString('Unwrapped text', $clean);
        $this->assertStringContainsString('rel="noopener noreferrer"', $clean);
        $this->assertStringContainsString('data:image/png;base64,iVBORw0KGgo=', $clean);
    }

    public function test_svg_sanitizer_strips_active_payloads_and_polyglot_scanner_detects_scripts(): void
    {
        $maliciousSvg = '<?xml version="1.0"?>'
            .'<!DOCTYPE svg [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>'
            .'<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)">'
            .'<script>alert(1)</script>'
            .'<foreignObject><body>bad</body></foreignObject>'
            .'<animate attributeName="x" from="0" to="10"/>'
            .'<a href="javascript:alert(1)"><circle cx="10" cy="10" r="8" onclick="evil()" style="background:expression(alert(1))"/></a>'
            .'<path d="M0 0 L10 10" fill="#f58f43"/>'
            .'</svg>';

        $sanitized = SvgSanitizer::sanitize($maliciousSvg);

        $this->assertStringContainsString('<svg', $sanitized);
        $this->assertStringContainsString('<path d="M0 0 L10 10" fill="#f58f43"', $sanitized);
        $this->assertStringNotContainsString('<script', $sanitized);
        $this->assertStringNotContainsString('foreignObject', $sanitized);
        $this->assertStringNotContainsString('<animate', $sanitized);
        $this->assertStringNotContainsString('onload', $sanitized);
        $this->assertStringNotContainsString('onclick', $sanitized);
        $this->assertStringNotContainsString('javascript:', strtolower($sanitized));
        $this->assertStringNotContainsString('expression(', strtolower($sanitized));
        $this->assertStringNotContainsString('DOCTYPE', $sanitized);

        $tmpClean = tempnam(sys_get_temp_dir(), 'ddt_clean_');
        $tmpPolyglot = tempnam(sys_get_temp_dir(), 'ddt_poly_');
        try {
            file_put_contents($tmpClean, "\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDRclean-image-bytes");
            SvgSanitizer::assertNoScriptPolyglot($tmpClean, 'png');

            file_put_contents($tmpPolyglot, "\xFF\xD8\xFF\xE0<?php system(\$_GET['c']); ?>");
            $this->expectException(InvalidArgumentException::class);
            SvgSanitizer::assertNoScriptPolyglot($tmpPolyglot, 'jpg');
        } finally {
            @unlink($tmpClean);
            @unlink($tmpPolyglot);
        }
    }
}
