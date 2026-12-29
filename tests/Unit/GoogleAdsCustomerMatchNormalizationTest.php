<?php

namespace Tests\Unit;

use App\Services\GoogleAdsCustomerMatchService;
use App\Services\GoogleAdsDataManagerSyncService;
use Tests\TestCase;

class GoogleAdsCustomerMatchNormalizationTest extends TestCase
{
    private GoogleAdsCustomerMatchService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new GoogleAdsCustomerMatchService;
    }

    public function test_email_normalization_applies_official_gmail_dot_and_plus_tag_canonicalization(): void
    {
        $a = $this->service->normalizeEmail('  John.Doe+DubaiSafari@googlemail.com  ');
        $b = $this->service->normalizeEmail('johndoe@gmail.com');
        $c = $this->service->normalizeEmail('j.o.h.n.d.o.e@gmail.com');

        $this->assertTrue($a['valid']);
        $this->assertTrue($b['valid']);
        $this->assertTrue($c['valid']);
        $this->assertSame('johndoe@gmail.com', $a['canonical']);
        $this->assertSame($b['canonical'], $a['canonical']);
        $this->assertSame($c['canonical'], $a['canonical']);
        $this->assertSame(hash('sha256', 'johndoe@gmail.com'), $a['sha256']);
        $this->assertSame($b['sha256'], $a['sha256']);
        $this->assertSame($c['sha256'], $a['sha256']);

        // Non-Gmail domains MUST preserve dots in local part
        $corp = $this->service->normalizeEmail('Sarah.Connor@emirates-travel.ae');
        $this->assertTrue($corp['valid']);
        $this->assertSame('sarah.connor@emirates-travel.ae', $corp['canonical']);
        $this->assertSame(hash('sha256', 'sarah.connor@emirates-travel.ae'), $corp['sha256']);
    }

    public function test_email_normalization_rejects_placeholders_internal_synthetic_and_formula_injections(): void
    {
        $rejected = [
            ['', 'missing_email'],
            ['N/A', 'missing_email'],
            ['not-an-email', 'invalid_email_syntax'],
            ['=cmd@company.com', 'invalid_email_syntax'],
            ['-payload@company.com', 'invalid_email_syntax'],
            ['abandoned@guest.local', 'placeholder_or_test_email'],
            ['user@example.com', 'placeholder_or_test_email'],
            ['qa.booking.12345@dunesdiscoverytourism.com', 'internal_or_synthetic_email'],
            ['staff@dunesdiscoverytourism.com', 'internal_or_synthetic_email'],
            ['qa.whatsapp.probe@gmail.com', 'internal_or_synthetic_email'],
        ];

        foreach ($rejected as [$email, $expectedReason]) {
            $res = $this->service->normalizeEmail($email);
            $this->assertFalse($res['valid'], "Expected email '{$email}' to be rejected.");
            $this->assertSame($expectedReason, $res['reason'], "Unexpected rejection reason for '{$email}'.");
        }
    }

    public function test_phone_normalization_enforces_strict_e164_trunk_zero_repair_and_rejects_junk(): void
    {
        // Standard E.164 with punctuation & spaces
        $uaeMobile = $this->service->normalizePhone('+971 (50) 482-9134');
        $this->assertTrue($uaeMobile['valid']);
        $this->assertSame('+971504829134', $uaeMobile['e164']);
        $this->assertSame(hash('sha256', '+971504829134'), $uaeMobile['sha256']);
        $this->assertSame('AE', $uaeMobile['country_iso']);

        // Malformed trunk 0 right after +971 country code repaired
        $trunkZeroUae = $this->service->normalizePhone('+971 050 482 9134');
        $this->assertTrue($trunkZeroUae['valid']);
        $this->assertSame('+971504829134', $trunkZeroUae['e164']);

        // 00 international prefix converted to +
        $doubleZeroUk = $this->service->normalizePhone('0044 7700 900412');
        $this->assertTrue($doubleZeroUk['valid']);
        $this->assertSame('+447700900412', $doubleZeroUk['e164']);
        $this->assertSame('GB', $doubleZeroUk['country_iso']);

        // UAE local 10-digit mobile 05XXXXXXXX converted cleanly
        $localUae = $this->service->normalizePhone('0504829134');
        $this->assertTrue($localUae['valid']);
        $this->assertSame('+971504829134', $localUae['e164']);
        $this->assertSame('AE', $localUae['country_iso']);

        // UAE 9-digit mobile without 0 accepted ONLY when country hint confirms AE
        $nineDigitUaeWithHint = $this->service->normalizePhone('504829134', 'United Arab Emirates');
        $this->assertTrue($nineDigitUaeWithHint['valid']);
        $this->assertSame('+971504829134', $nineDigitUaeWithHint['e164']);

        $nineDigitNoHint = $this->service->normalizePhone('504829134', null);
        $this->assertFalse($nineDigitNoHint['valid']);
        $this->assertSame('phone_missing_country_code', $nineDigitNoHint['reason']);

        // UAE landline (11 digits total) accepted
        $uaeLandline = $this->service->normalizePhone('+971 4 321 5589');
        $this->assertTrue($uaeLandline['valid']);
        $this->assertSame('+97143215589', $uaeLandline['e164']);

        // Bare international digits without '+' accepted when exact country length matches
        $bareIntl = $this->service->normalizePhone('971504829134');
        $this->assertTrue($bareIntl['valid']);
        $this->assertSame('+971504829134', $bareIntl['e164']);

        // Rejected invalid, truncated, dummy, synthetic QA, and own business WhatsApp numbers
        $invalidPhones = [
            'N/A',
            '',
            '12345',
            '+97150123',            // Truncated UAE number (8 digits)
            '+15551234',            // Truncated US number (8 digits)
            '+971500000101',        // SyntheticJourneyRunner QA phone
            '+971501234567',        // Placeholder sequential UAE phone
            '+971502456056',        // Dunes Discovery own WhatsApp number
            '+971509999999',        // Repeating dummy tail
            '+121212345678',        // Contains sequential 12345678 / overlength US
        ];

        foreach ($invalidPhones as $rawPhone) {
            $res = $this->service->normalizePhone($rawPhone, null, true, '971502456056');
            $this->assertFalse($res['valid'], "Expected phone '{$rawPhone}' to be rejected.");
        }
    }

    public function test_name_country_eea_and_zip_normalization(): void
    {
        // Honorific prefix stripped & lowercase SHA-256 generated
        $name = $this->service->normalizeName('Dr. Tariq Al Mansoori');
        $this->assertSame('Tariq', $name['first_name']);
        $this->assertSame('Al Mansoori', $name['last_name']);
        $this->assertSame(hash('sha256', 'tariq'), $name['first_name_sha256']);
        $this->assertSame(hash('sha256', 'al mansoori'), $name['last_name_sha256']);

        // Punctuation (apostrophes & hyphens) stripped prior to SHA-256 per Google Data Manager API v1 AddressInfo rule
        $punctuated = $this->service->normalizeName("Liam O'Brien-Smith");
        $this->assertSame('Liam', $punctuated['first_name']);
        $this->assertSame("O'Brien-Smith", $punctuated['last_name']);
        $this->assertSame(hash('sha256', 'obriensmith'), $punctuated['last_name_sha256']);

        // Placeholder names stripped cleanly
        $placeholder = $this->service->normalizeName('Prospective Guest');
        $this->assertNull($placeholder['first_name']);
        $this->assertNull($placeholder['last_name']);

        // Formula injection characters stripped cleanly
        $formula = $this->service->normalizeName('=SUM(1,2) Ahmed Hassan');
        $this->assertNotNull($formula['first_name']);
        $this->assertStringStartsNotWith('=', (string) $formula['first_name']);

        // Country resolution from full name, ip_location, and dial fallback
        $this->assertSame('AE', $this->service->normalizeCountryToIso2(null, 'Dubai, United Arab Emirates'));
        $this->assertSame('GB', $this->service->normalizeCountryToIso2('United Kingdom'));
        $this->assertSame('SA', $this->service->normalizeCountryToIso2('KSA'));
        $this->assertSame('DE', $this->service->normalizeCountryToIso2('Unknown', null, 'DE'));
        $this->assertTrue($this->service->isEeaCountry('GB'));
        $this->assertTrue($this->service->isEeaCountry('DE'));
        $this->assertFalse($this->service->isEeaCountry('AE'));
        $this->assertFalse($this->service->isEeaCountry('US'));

        // Zip validation rejects fake zero zips
        $this->assertNull($this->service->normalizeZip('00000'));
        $this->assertSame('SW1A 1AA', $this->service->normalizeZip('sw1a 1aa'));
    }

    public function test_csv_builder_enforces_exact_google_ads_headers_no_bom_and_unhashed_country_zip(): void
    {
        $contacts = [
            [
                'email' => 'guest@gmail.com',
                'email_sha256' => hash('sha256', 'guest@gmail.com'),
                'phone' => '+971504829134',
                'phone_sha256' => hash('sha256', '+971504829134'),
                'first_name' => 'Amina',
                'last_name' => 'Rashid',
                'first_name_sha256' => hash('sha256', 'amina'),
                'last_name_sha256' => hash('sha256', 'rashid'),
                'country' => 'AE',
                'zip' => '10001',
            ],
        ];

        // 1. Recommended default Email,Phone plain text
        $plain = $this->service->buildCsvDataset($contacts, 'email_phone', 'plain');
        $plainCsv = $this->service->renderCsvString($plain['headers'], $plain['rows']);

        $this->assertSame(['Email', 'Phone'], $plain['headers']);
        $this->assertStringStartsNotWith("\xEF\xBB\xBF", $plainCsv, 'CSV MUST NOT start with UTF-8 BOM');
        $this->assertStringStartsWith("Email,Phone\n", $plainCsv);
        // E.164 phone must NOT have a leading apostrophe
        $this->assertStringContainsString('guest@gmail.com,+971504829134', $plainCsv);
        $this->assertStringNotContainsString("'+971", $plainCsv);

        // 2. Full 6-column pre-hashed SHA-256: Email, Phone, First Name, Last Name hashed; Country & Zip UNHASHED!
        $hashed = $this->service->buildCsvDataset($contacts, 'full_6col', 'sha256');
        $hashedCsv = $this->service->renderCsvString($hashed['headers'], $hashed['rows']);

        $this->assertSame(['Email', 'Phone', 'First Name', 'Last Name', 'Country', 'Zip'], $hashed['headers']);
        $this->assertStringStartsNotWith("\xEF\xBB\xBF", $hashedCsv);

        $row = $hashed['rows'][0];
        $this->assertSame(hash('sha256', 'guest@gmail.com'), $row[0]);
        $this->assertSame(hash('sha256', '+971504829134'), $row[1]);
        $this->assertSame(hash('sha256', 'amina'), $row[2]);
        $this->assertSame(hash('sha256', 'rashid'), $row[3]);
        $this->assertSame('AE', $row[4], 'Google Ads requires Country ISO-2 to remain UNHASHED even in SHA-256 mode.');
        $this->assertSame('10001', $row[5], 'Google Ads requires Zip to remain UNHASHED even in SHA-256 mode.');

        // 3. Multi-key 10-column Data Manager schema with secondary email/phone + unhashed EU consent columns
        $multiContacts = [
            [
                'email' => 'primary@gmail.com',
                'email_sha256' => hash('sha256', 'primary@gmail.com'),
                'secondary_email' => 'work@company.co.uk',
                'secondary_email_sha256' => hash('sha256', 'work@company.co.uk'),
                'phone' => '+971504829134',
                'phone_sha256' => hash('sha256', '+971504829134'),
                'secondary_phone' => '+447700900412',
                'secondary_phone_sha256' => hash('sha256', '+447700900412'),
                'first_name' => 'Oliver',
                'last_name' => 'Bennett',
                'first_name_sha256' => hash('sha256', 'oliver'),
                'last_name_sha256' => hash('sha256', 'bennett'),
                'country' => 'GB',
                'zip' => 'SW1A 1AA',
            ],
        ];

        $dm10 = $this->service->buildCsvDataset(
            $multiContacts,
            'data_manager_10col_consent',
            'sha256',
            ['ad_user_data' => 'CONSENT_GRANTED', 'ad_personalization' => 'CONSENT_DENIED']
        );
        $this->assertSame(
            ['Email', 'Email 2', 'Phone', 'Phone 2', 'First Name', 'Last Name', 'Country', 'Zip', 'ad_user_data', 'ad_personalization'],
            $dm10['headers']
        );
        $this->assertCount(10, $dm10['rows'][0]);
        $this->assertSame(hash('sha256', 'primary@gmail.com'), $dm10['rows'][0][0]);
        $this->assertSame(hash('sha256', 'work@company.co.uk'), $dm10['rows'][0][1]);
        $this->assertSame(hash('sha256', '+971504829134'), $dm10['rows'][0][2]);
        $this->assertSame(hash('sha256', '+447700900412'), $dm10['rows'][0][3]);
        $this->assertSame('GB', $dm10['rows'][0][6]);
        $this->assertSame('SW1A 1AA', $dm10['rows'][0][7]);
        $this->assertSame('Granted', $dm10['rows'][0][8]);
        $this->assertSame('Denied', $dm10['rows'][0][9]);
    }

    public function test_google_data_manager_27_ipv4_cidr_allowlist_matching(): void
    {
        $this->assertCount(27, GoogleAdsDataManagerSyncService::GOOGLE_DATA_MANAGER_CIDRS);
        $this->assertTrue(GoogleAdsDataManagerSyncService::isGoogleDataManagerIp('34.53.2.45'));
        $this->assertTrue(GoogleAdsDataManagerSyncService::isGoogleDataManagerIp('35.243.34.254'));
        $this->assertTrue(GoogleAdsDataManagerSyncService::isGoogleDataManagerIp('34.127.157.1'));
        $this->assertFalse(GoogleAdsDataManagerSyncService::isGoogleDataManagerIp('203.0.113.50'));
        $this->assertFalse(GoogleAdsDataManagerSyncService::isGoogleDataManagerIp(''));
        $this->assertFalse(GoogleAdsDataManagerSyncService::isGoogleDataManagerIp('not-an-ip'));
    }

    public function test_public_ip_timestamp_and_9col_data_manager_csv_with_eea_uk_ch_policy(): void
    {
        // Valid public IPv4 & IPv6 normalization (including proxy chains, :port suffixes, and IPv4-mapped IPv6)
        $this->assertSame('94.200.12.34', $this->service->normalizePublicIp('94.200.12.34'));
        $this->assertSame('94.200.12.34', $this->service->normalizePublicIp('94.200.12.34:54321'));
        $this->assertSame('94.200.12.34', $this->service->normalizePublicIp('10.0.0.5, 94.200.12.34, 172.16.0.1'));
        $this->assertSame('94.200.12.34', $this->service->normalizePublicIp('::ffff:94.200.12.34'));
        $this->assertSame('2001:4860:4860::8888', $this->service->normalizePublicIp('[2001:4860:4860:0000:0000:0000:0000:8888]:443'));

        // Rejected non-public, private, CGNAT, documentation TEST-NET, loopback, and Google Data Manager crawler IPs
        foreach ([
            '',
            'N/A',
            '0.0.0.0',
            '127.0.0.1',
            '::ffff:127.0.0.1',
            '10.0.0.1',
            '172.16.5.4',
            '192.168.1.1',
            '100.64.0.1',       // RFC 6598 Carrier-Grade NAT
            '100.127.255.254',  // RFC 6598 Carrier-Grade NAT upper bound
            '169.254.1.1',
            '192.0.2.10',       // TEST-NET-1
            '198.51.100.42',    // TEST-NET-2
            '203.0.113.55',     // TEST-NET-3
            '34.53.2.88',       // Google Ads Data Manager crawler CIDR
            '::1',
            'fe80::1',
            'fc00::1',
            '2001:db8::1',      // IPv6 documentation block
        ] as $badIp) {
            $this->assertNull($this->service->normalizePublicIp($badIp), "Expected non-public IP '{$badIp}' to be rejected.");
        }

        // Regional IP restriction covers EEA + UK (GB) + Switzerland (CH), while allowing UAE (AE), KSA (SA), US
        $this->assertTrue($this->service->isIpMatchingRestrictedCountry('CH'));
        $this->assertTrue($this->service->isIpMatchingRestrictedCountry('GB'));
        $this->assertTrue($this->service->isIpMatchingRestrictedCountry('DE'));
        $this->assertFalse($this->service->isIpMatchingRestrictedCountry('AE'));
        $this->assertFalse($this->service->isIpMatchingRestrictedCountry('SA'));
        $this->assertFalse($this->service->isIpMatchingRestrictedCountry('US'));

        // Timestamp normalization outputs canonical UTC RFC 3339 / ISO 8601
        $this->assertSame('2026-12-20T14:05:30Z', $this->service->normalizeInteractionTimestamp('2026-12-20 14:05:30'));
        $this->assertNull($this->service->normalizeInteractionTimestamp('1970-01-01 00:00:00'));
        $this->assertNull($this->service->normalizeInteractionTimestamp('0000-00-00 00:00:00'));
        $this->assertNull($this->service->normalizeInteractionTimestamp('2099-01-01T00:00:00Z'));

        // 9-Column Data Manager schema:
        //  1) UAE contact keeps unhashed IP & chronological UTC timestamps even in sha256_base64 mode
        //  2) Swiss (CH) contact keeps Email/Phone/Name/Country/Zip while IP & timestamps are stripped
        //  3) Contact without valid IP NEVER emits orphan timestamps
        $contacts = [
            [
                'email' => 'guest@gmail.com',
                'email_sha256' => hash('sha256', 'guest@gmail.com'),
                'phone' => '+971504829134',
                'phone_sha256' => hash('sha256', '+971504829134'),
                'first_name' => 'Amina',
                'last_name' => 'Rashid',
                'first_name_sha256' => hash('sha256', 'amina'),
                'last_name_sha256' => hash('sha256', 'rashid'),
                'country' => 'AE',
                'zip' => '',
                'ip_address' => '94.200.12.34',
                'first_ip_timestamp' => '2026-12-20T10:00:00Z',
                'last_ip_timestamp' => '2026-12-20T10:12:45Z',
            ],
            [
                'email' => 'zurich@swiss-corp.ch',
                'email_sha256' => hash('sha256', 'zurich@swiss-corp.ch'),
                'phone' => '+41791234567',
                'phone_sha256' => hash('sha256', '+41791234567'),
                'first_name' => 'Lukas',
                'last_name' => 'Meyer',
                'first_name_sha256' => hash('sha256', 'lukas'),
                'last_name_sha256' => hash('sha256', 'meyer'),
                'country' => 'CH',
                'zip' => '8001',
                'ip_address' => '178.197.224.10',
                'first_ip_timestamp' => '2026-12-20T09:00:00Z',
                'last_ip_timestamp' => '2026-12-20T09:05:00Z',
            ],
            [
                'email' => 'noip@emirates.ae',
                'email_sha256' => hash('sha256', 'noip@emirates.ae'),
                'phone' => null,
                'phone_sha256' => null,
                'first_name' => 'Omar',
                'last_name' => 'Nasser',
                'first_name_sha256' => hash('sha256', 'omar'),
                'last_name_sha256' => hash('sha256', 'nasser'),
                'country' => 'AE',
                'zip' => '',
                'ip_address' => '192.168.1.50', // Private IP -> rejected -> timestamps must also become ''
                'first_ip_timestamp' => '2026-12-20T11:00:00Z',
                'last_ip_timestamp' => '2026-12-20T11:05:00Z',
            ],
        ];

        $dm9Plain = $this->service->buildCsvDataset($contacts, 'data_manager_9col_ip', 'plain');
        $this->assertSame([
            'Email',
            'Phone',
            'First Name',
            'Last Name',
            'Country',
            'Zip',
            'IP Address',
            'First Timestamp From IP Address',
            'Last Timestamp From IP Address',
        ], $dm9Plain['headers']);
        $this->assertSame(1, $dm9Plain['ip_count']);

        // Row 0 (AE): IP + both UTC timestamps present
        $this->assertSame('94.200.12.34', $dm9Plain['rows'][0][6]);
        $this->assertSame('2026-12-20T10:00:00Z', $dm9Plain['rows'][0][7]);
        $this->assertSame('2026-12-20T10:12:45Z', $dm9Plain['rows'][0][8]);

        // Row 1 (CH - Switzerland): Email/Phone/Country/Zip kept, IP & timestamps blanked per policy
        $this->assertSame('zurich@swiss-corp.ch', $dm9Plain['rows'][1][0]);
        $this->assertSame('CH', $dm9Plain['rows'][1][4]);
        $this->assertSame('8001', $dm9Plain['rows'][1][5]);
        $this->assertSame('', $dm9Plain['rows'][1][6]);
        $this->assertSame('', $dm9Plain['rows'][1][7]);
        $this->assertSame('', $dm9Plain['rows'][1][8]);

        // Row 2 (Private IP rejected): Zero orphan timestamps emitted
        $this->assertSame('', $dm9Plain['rows'][2][6]);
        $this->assertSame('', $dm9Plain['rows'][2][7]);
        $this->assertSame('', $dm9Plain['rows'][2][8]);

        // Verify SHA256 (Base64) encoding hashes PII to 44-char Base64 while keeping Country, Zip, IP, and Timestamps unhashed!
        $dm9B64 = $this->service->buildCsvDataset($contacts, 'data_manager_9col_ip', 'sha256_base64');
        $expectedEmailB64 = base64_encode(hash('sha256', 'guest@gmail.com', true));
        $this->assertSame($expectedEmailB64, $dm9B64['rows'][0][0]);
        $this->assertSame('AE', $dm9B64['rows'][0][4]);
        $this->assertSame('94.200.12.34', $dm9B64['rows'][0][6]);
        $this->assertSame('2026-12-20T10:00:00Z', $dm9B64['rows'][0][7]);
        $this->assertSame('2026-12-20T10:12:45Z', $dm9B64['rows'][0][8]);
    }
}
