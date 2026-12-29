<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Contact;
use App\Models\CustomerMatchExport;
use App\Models\CustomerMatchSuppression;
use App\Models\Subscriber;
use App\Models\Tour;
use App\Support\SchemaCache;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Google Ads Customer Match Audience Normalization, Transitive Deduplication & Export Engine.
 *
 * Strictly implements Google Ads Customer Match formatting & hashing specifications:
 *  - Official English CSV headers: `Email,Phone` (recommended zero-warning contact match)
 *    or `Email,Phone,First Name,Last Name,Country,Zip` (full 6-column template), plus single-key presets.
 *  - Plain UTF-8 CSV without BOM (prevents `\uFEFFEmail` header corruption in Google Ads UI).
 *  - Email normalization: trim, lowercase, Gmail/Googlemail dot & `+tag` stripping before canonicalization/hashing.
 *  - Phone normalization: strict ITU-T E.164 (`+[1-9][0-9]{7,14}`) with safe UAE/international dial handling.
 *  - Names: placeholder stripping, prefix cleanup, UTF-8 lowercase before hex SHA-256.
 *  - Country (ISO 3166-1 alpha-2) & Zip: strictly left UNHASHED even in SHA-256 export mode per Google spec.
 *  - Transitive Union-Find deduplication across Bookings, Incomplete Drafts, WhatsApp Leads,
 *    and optional Contact Inquiries / Subscribers so zero duplicate contacts reach Google Ads.
 */
class GoogleAdsCustomerMatchService
{
    public const VALID_SOURCES = [
        'booking',
        'incomplete_booking',
        'whatsapp_lead',
        'contact_inquiry',
        'subscriber',
    ];

    public const DEFAULT_SOURCES = [
        'booking',
        'incomplete_booking',
        'whatsapp_lead',
    ];

    public const VALID_FORMATS = ['plain', 'sha256', 'sha256_base64'];

    public const VALID_TEMPLATES = [
        'email_phone',
        'full_6col',
        'data_manager_9col_ip',
        'manual_multi_key_8col',
        'multi_key_8col',
        'data_manager_10col_consent',
        'data_manager_13col_full',
        'email_only',
        'phone_only',
    ];

    public const VALID_IDENTIFIER_MODES = [
        'any',
        'both',
        'email_only',
        'phone_only',
    ];

    public const DEFAULT_OCI_CONVERSION_NAME = 'DDT - Confirmed Booking (Online & Cash)';

    public const META_AUDIENCE_HEADERS = [
        'email',
        'phone',
        'fn',
        'ln',
        'country',
        'value',
    ];

    /**
     * Source merge priority (higher wins for canonical name / best email / best phone).
     */
    private const SOURCE_PRIORITY = [
        'booking' => 100,
        'incomplete_booking' => 70,
        'whatsapp_lead' => 60,
        'contact_inquiry' => 50,
        'subscriber' => 40,
    ];

    /**
     * Booking status sub-priority boost so confirmed/completed bookings beat drafts & cancelled rows.
     */
    private const STATUS_PRIORITY = [
        'completed' => 40,
        'confirmed' => 35,
        'converted' => 30,
        'pending' => 25,
        'replied' => 20,
        'read' => 15,
        'new' => 12,
        'draft' => 10,
        'cancelled' => 5,
        'closed' => 5,
    ];

    /**
     * EEA + UK ISO-2 country codes covered under Google's EU User Consent Policy.
     */
    public const EEA_ISO2 = [
        'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR',
        'DE', 'GR', 'HU', 'IS', 'IE', 'IT', 'LV', 'LI', 'LT', 'LU',
        'MT', 'NL', 'NO', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE', 'GB',
    ];

    /**
     * Countries where Google Ads Customer Match explicitly prohibits IP address & IP timestamp matching:
     * European Economic Area (EEA), United Kingdom (GB), and Switzerland (CH).
     */
    public const IP_MATCHING_RESTRICTED_ISO2 = [
        'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR',
        'DE', 'GR', 'HU', 'IS', 'IE', 'IT', 'LV', 'LI', 'LT', 'LU',
        'MT', 'NL', 'NO', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE',
        'GB', 'CH',
    ];

    /**
     * Placeholder/test email domains that must never be uploaded to Google Ads Customer Match.
     */
    private const BLOCKED_EMAIL_DOMAINS = [
        'guest.local',
        'example.com',
        'example.org',
        'example.net',
        'test.com',
        'test.local',
        'localhost',
        'invalid',
        'mailinator.com',
        'guerrillamail.com',
        'yopmail.com',
        'tempmail.com',
        'throwaway.email',
    ];

    /**
     * Synthetic QA test phone numbers used by SyntheticJourneyRunner & automated tests.
     */
    private const SYNTHETIC_TEST_PHONES = [
        '+971500000101',
        '+971500000123',
        '+971500000124',
        '+971500000456',
        '+971500000000',
        '+971501234567',
        '+971501111111',
        '+971555555555',
    ];

    /**
     * Placeholder guest names written by draft/fallback code paths.
     */
    private const PLACEHOLDER_NAMES = [
        'n/a',
        'na',
        'none',
        'null',
        'unknown',
        'not available',
        'visitor',
        'guest',
        'prospective guest',
        'customer',
        'subscriber',
        'test',
        'test user',
        'test guest',
        'admin',
        'dunes test parity probe',
        'bot casino promo',
    ];

    /**
     * International dial codes ordered longest-first for unambiguous E.164 country resolution & validation.
     * Format: dial_code => [iso2, min_total_digits, max_total_digits, strip_trunk_zero_after_code]
     *
     * @var array<string, array{0: string, 1: int, 2: int, 3: bool}>
     */
    private const DIAL_CODE_RULES = [
        '971' => ['AE', 11, 12, true],
        '966' => ['SA', 11, 12, true],
        '974' => ['QA', 11, 11, false],
        '965' => ['KW', 11, 11, false],
        '968' => ['OM', 11, 11, false],
        '973' => ['BH', 11, 11, false],
        '962' => ['JO', 11, 12, true],
        '961' => ['LB', 10, 11, true],
        '964' => ['IQ', 13, 13, true],
        '967' => ['YE', 11, 12, true],
        '972' => ['IL', 11, 12, true],
        '977' => ['NP', 11, 13, true],
        '880' => ['BD', 12, 13, true],
        '998' => ['UZ', 12, 12, false],
        '994' => ['AZ', 12, 12, true],
        '995' => ['GE', 12, 12, false],
        '353' => ['IE', 11, 12, true],
        '351' => ['PT', 12, 12, false],
        '358' => ['FI', 9, 13, true],
        '420' => ['CZ', 12, 12, false],
        '421' => ['SK', 12, 12, true],
        '380' => ['UA', 12, 12, true],
        '375' => ['BY', 12, 12, false],
        '234' => ['NG', 12, 13, true],
        '254' => ['KE', 12, 12, true],
        '233' => ['GH', 12, 12, true],
        '212' => ['MA', 12, 12, true],
        '213' => ['DZ', 11, 12, true],
        '216' => ['TN', 11, 11, false],
        '92' => ['PK', 11, 12, true],
        '91' => ['IN', 12, 12, true],
        '94' => ['LK', 11, 11, true],
        '98' => ['IR', 12, 12, true],
        '90' => ['TR', 12, 12, true],
        '86' => ['CN', 11, 13, false],
        '81' => ['JP', 11, 12, true],
        '82' => ['KR', 10, 12, true],
        '84' => ['VN', 11, 12, true],
        '66' => ['TH', 10, 11, true],
        '65' => ['SG', 10, 10, false],
        '60' => ['MY', 10, 12, true],
        '62' => ['ID', 10, 14, true],
        '63' => ['PH', 11, 12, true],
        '61' => ['AU', 11, 11, true],
        '64' => ['NZ', 10, 12, true],
        '44' => ['GB', 11, 12, true],
        '49' => ['DE', 10, 15, true],
        '33' => ['FR', 11, 11, true],
        '39' => ['IT', 10, 13, false],
        '34' => ['ES', 11, 11, false],
        '31' => ['NL', 11, 11, true],
        '32' => ['BE', 10, 11, true],
        '41' => ['CH', 11, 11, true],
        '43' => ['AT', 10, 15, true],
        '46' => ['SE', 9, 13, true],
        '47' => ['NO', 10, 10, false],
        '45' => ['DK', 10, 10, false],
        '48' => ['PL', 11, 11, false],
        '30' => ['GR', 12, 12, false],
        '36' => ['HU', 11, 11, true],
        '40' => ['RO', 11, 11, true],
        '20' => ['EG', 12, 12, true],
        '27' => ['ZA', 11, 11, true],
        '55' => ['BR', 12, 13, true],
        '52' => ['MX', 12, 12, false],
        '54' => ['AR', 12, 13, true],
        '57' => ['CO', 12, 12, false],
        '56' => ['CL', 11, 11, false],
        '51' => ['PE', 11, 11, false],
        '7' => ['RU', 11, 11, false],
        '1' => ['US', 11, 11, false],
    ];

    /**
     * Common country names & aliases -> ISO 3166-1 alpha-2 codes.
     *
     * @var array<string, string>
     */
    private const COUNTRY_NAME_MAP = [
        'united arab emirates' => 'AE',
        'uae' => 'AE',
        'u.a.e.' => 'AE',
        'dubai' => 'AE',
        'abu dhabi' => 'AE',
        'sharjah' => 'AE',
        'united kingdom' => 'GB',
        'uk' => 'GB',
        'u.k.' => 'GB',
        'great britain' => 'GB',
        'england' => 'GB',
        'scotland' => 'GB',
        'wales' => 'GB',
        'united states' => 'US',
        'united states of america' => 'US',
        'usa' => 'US',
        'u.s.a.' => 'US',
        'canada' => 'CA',
        'saudi arabia' => 'SA',
        'ksa' => 'SA',
        'kingdom of saudi arabia' => 'SA',
        'qatar' => 'QA',
        'kuwait' => 'KW',
        'oman' => 'OM',
        'bahrain' => 'BH',
        'india' => 'IN',
        'pakistan' => 'PK',
        'bangladesh' => 'BD',
        'sri lanka' => 'LK',
        'nepal' => 'NP',
        'germany' => 'DE',
        'deutschland' => 'DE',
        'france' => 'FR',
        'italy' => 'IT',
        'italia' => 'IT',
        'spain' => 'ES',
        'espana' => 'ES',
        'españa' => 'ES',
        'russia' => 'RU',
        'russian federation' => 'RU',
        'netherlands' => 'NL',
        'the netherlands' => 'NL',
        'holland' => 'NL',
        'belgium' => 'BE',
        'switzerland' => 'CH',
        'austria' => 'AT',
        'sweden' => 'SE',
        'norway' => 'NO',
        'denmark' => 'DK',
        'finland' => 'FI',
        'poland' => 'PL',
        'ireland' => 'IE',
        'portugal' => 'PT',
        'greece' => 'GR',
        'czech republic' => 'CZ',
        'czechia' => 'CZ',
        'slovakia' => 'SK',
        'hungary' => 'HU',
        'romania' => 'RO',
        'bulgaria' => 'BG',
        'croatia' => 'HR',
        'cyprus' => 'CY',
        'estonia' => 'EE',
        'latvia' => 'LV',
        'lithuania' => 'LT',
        'luxembourg' => 'LU',
        'malta' => 'MT',
        'slovenia' => 'SI',
        'iceland' => 'IS',
        'liechtenstein' => 'LI',
        'ukraine' => 'UA',
        'belarus' => 'BY',
        'turkey' => 'TR',
        'turkiye' => 'TR',
        'türkiye' => 'TR',
        'egypt' => 'EG',
        'jordan' => 'JO',
        'lebanon' => 'LB',
        'iraq' => 'IQ',
        'morocco' => 'MA',
        'algeria' => 'DZ',
        'tunisia' => 'TN',
        'south africa' => 'ZA',
        'nigeria' => 'NG',
        'kenya' => 'KE',
        'ghana' => 'GH',
        'australia' => 'AU',
        'new zealand' => 'NZ',
        'singapore' => 'SG',
        'malaysia' => 'MY',
        'indonesia' => 'ID',
        'philippines' => 'PH',
        'thailand' => 'TH',
        'vietnam' => 'VN',
        'china' => 'CN',
        'hong kong' => 'HK',
        'japan' => 'JP',
        'south korea' => 'KR',
        'republic of korea' => 'KR',
        'korea' => 'KR',
        'brazil' => 'BR',
        'mexico' => 'MX',
        'argentina' => 'AR',
        'colombia' => 'CO',
        'chile' => 'CL',
        'peru' => 'PE',
        'kazakhstan' => 'KZ',
        'uzbekistan' => 'UZ',
        'azerbaijan' => 'AZ',
        'georgia' => 'GE',
        'israel' => 'IL',
        'iran' => 'IR',
    ];

    /**
     * Valid ISO 3166-1 alpha-2 whitelist (249 standard codes).
     *
     * @var array<string, true>
     */
    private const VALID_ISO2 = [
        'AD' => true, 'AE' => true, 'AF' => true, 'AG' => true, 'AI' => true, 'AL' => true, 'AM' => true, 'AO' => true,
        'AQ' => true, 'AR' => true, 'AS' => true, 'AT' => true, 'AU' => true, 'AW' => true, 'AX' => true, 'AZ' => true,
        'BA' => true, 'BB' => true, 'BD' => true, 'BE' => true, 'BF' => true, 'BG' => true, 'BH' => true, 'BI' => true,
        'BJ' => true, 'BL' => true, 'BM' => true, 'BN' => true, 'BO' => true, 'BQ' => true, 'BR' => true, 'BS' => true,
        'BT' => true, 'BV' => true, 'BW' => true, 'BY' => true, 'BZ' => true, 'CA' => true, 'CC' => true, 'CD' => true,
        'CF' => true, 'CG' => true, 'CH' => true, 'CI' => true, 'CK' => true, 'CL' => true, 'CM' => true, 'CN' => true,
        'CO' => true, 'CR' => true, 'CU' => true, 'CV' => true, 'CW' => true, 'CX' => true, 'CY' => true, 'CZ' => true,
        'DE' => true, 'DJ' => true, 'DK' => true, 'DM' => true, 'DO' => true, 'DZ' => true, 'EC' => true, 'EE' => true,
        'EG' => true, 'EH' => true, 'ER' => true, 'ES' => true, 'ET' => true, 'FI' => true, 'FJ' => true, 'FK' => true,
        'FM' => true, 'FO' => true, 'FR' => true, 'GA' => true, 'GB' => true, 'GD' => true, 'GE' => true, 'GF' => true,
        'GG' => true, 'GH' => true, 'GI' => true, 'GL' => true, 'GM' => true, 'GN' => true, 'GP' => true, 'GQ' => true,
        'GR' => true, 'GS' => true, 'GT' => true, 'GU' => true, 'GW' => true, 'GY' => true, 'HK' => true, 'HM' => true,
        'HN' => true, 'HR' => true, 'HT' => true, 'HU' => true, 'ID' => true, 'IE' => true, 'IL' => true, 'IM' => true,
        'IN' => true, 'IO' => true, 'IQ' => true, 'IR' => true, 'IS' => true, 'IT' => true, 'JE' => true, 'JM' => true,
        'JO' => true, 'JP' => true, 'KE' => true, 'KG' => true, 'KH' => true, 'KI' => true, 'KM' => true, 'KN' => true,
        'KP' => true, 'KR' => true, 'KW' => true, 'KY' => true, 'KZ' => true, 'LA' => true, 'LB' => true, 'LC' => true,
        'LI' => true, 'LK' => true, 'LR' => true, 'LS' => true, 'LT' => true, 'LU' => true, 'LV' => true, 'LY' => true,
        'MA' => true, 'MC' => true, 'MD' => true, 'ME' => true, 'MF' => true, 'MG' => true, 'MH' => true, 'MK' => true,
        'ML' => true, 'MM' => true, 'MN' => true, 'MO' => true, 'MP' => true, 'MQ' => true, 'MR' => true, 'MS' => true,
        'MT' => true, 'MU' => true, 'MV' => true, 'MW' => true, 'MX' => true, 'MY' => true, 'MZ' => true, 'NA' => true,
        'NC' => true, 'NE' => true, 'NF' => true, 'NG' => true, 'NI' => true, 'NL' => true, 'NO' => true, 'NP' => true,
        'NR' => true, 'NU' => true, 'NZ' => true, 'OM' => true, 'PA' => true, 'PE' => true, 'PF' => true, 'PG' => true,
        'PH' => true, 'PK' => true, 'PL' => true, 'PM' => true, 'PN' => true, 'PR' => true, 'PS' => true, 'PT' => true,
        'PW' => true, 'PY' => true, 'QA' => true, 'RE' => true, 'RO' => true, 'RS' => true, 'RU' => true, 'RW' => true,
        'SA' => true, 'SB' => true, 'SC' => true, 'SD' => true, 'SE' => true, 'SG' => true, 'SH' => true, 'SI' => true,
        'SJ' => true, 'SK' => true, 'SL' => true, 'SM' => true, 'SN' => true, 'SO' => true, 'SR' => true, 'SS' => true,
        'ST' => true, 'SV' => true, 'SX' => true, 'SY' => true, 'SZ' => true, 'TC' => true, 'TD' => true, 'TF' => true,
        'TG' => true, 'TH' => true, 'TJ' => true, 'TK' => true, 'TL' => true, 'TM' => true, 'TN' => true, 'TO' => true,
        'TR' => true, 'TT' => true, 'TV' => true, 'TW' => true, 'TZ' => true, 'UA' => true, 'UG' => true, 'UM' => true,
        'US' => true, 'UY' => true, 'UZ' => true, 'VA' => true, 'VC' => true, 'VE' => true, 'VG' => true, 'VI' => true,
        'VN' => true, 'VU' => true, 'WF' => true, 'WS' => true, 'YE' => true, 'YT' => true, 'ZA' => true, 'ZM' => true,
        'ZW' => true,
    ];

    /**
     * Normalize & validate an email strictly per Google Ads Customer Match rules.
     *
     * @return array{valid: bool, normalized: ?string, canonical: ?string, sha256: ?string, reason: ?string}
     */
    public function normalizeEmail(?string $raw, bool $excludeTestAndInternal = true): array
    {
        $clean = trim((string) preg_replace('/[\x00-\x1F\x7F\x{200B}-\x{200F}\x{FEFF}]+/u', '', (string) $raw));
        if ($clean === '' || strcasecmp($clean, 'n/a') === 0 || strcasecmp($clean, 'null') === 0) {
            return ['valid' => false, 'normalized' => null, 'canonical' => null, 'sha256' => null, 'reason' => 'missing_email'];
        }

        $lower = mb_strtolower($clean, 'UTF-8');
        if (strlen($lower) > 254 || ! filter_var($lower, FILTER_VALIDATE_EMAIL)) {
            return ['valid' => false, 'normalized' => null, 'canonical' => null, 'sha256' => null, 'reason' => 'invalid_email_syntax'];
        }

        $parts = explode('@', $lower, 2);
        if (count($parts) !== 2) {
            return ['valid' => false, 'normalized' => null, 'canonical' => null, 'sha256' => null, 'reason' => 'invalid_email_syntax'];
        }

        [$local, $domain] = $parts;
        if (preg_match('/^[=+\-@]/', $local) || str_contains($local, '=')) {
            return ['valid' => false, 'normalized' => null, 'canonical' => null, 'sha256' => null, 'reason' => 'invalid_email_syntax'];
        }
        if (! str_contains($domain, '.') || ! preg_match('/\.[a-z]{2,}$/', $domain)) {
            return ['valid' => false, 'normalized' => null, 'canonical' => null, 'sha256' => null, 'reason' => 'invalid_email_domain'];
        }

        if ($excludeTestAndInternal) {
            foreach (self::BLOCKED_EMAIL_DOMAINS as $blockedDomain) {
                if ($domain === $blockedDomain || str_ends_with($domain, '.'.$blockedDomain)) {
                    return ['valid' => false, 'normalized' => null, 'canonical' => null, 'sha256' => null, 'reason' => 'placeholder_or_test_email'];
                }
            }

            if ($domain === 'dunesdiscoverytourism.com' || $domain === 'dunesdiscovery.com') {
                return ['valid' => false, 'normalized' => null, 'canonical' => null, 'sha256' => null, 'reason' => 'internal_or_synthetic_email'];
            }

            if (preg_match('/^qa\.(booking|whatsapp|contact)\./i', $local)) {
                return ['valid' => false, 'normalized' => null, 'canonical' => null, 'sha256' => null, 'reason' => 'internal_or_synthetic_email'];
            }
        }

        // Official Google Ads Gmail / Googlemail normalization:
        // Remove all dots and everything from '+' onward in the username before hashing/matching.
        $canonicalLocal = $local;
        $canonicalDomain = $domain;
        if ($domain === 'gmail.com' || $domain === 'googlemail.com') {
            $plusPos = strpos($canonicalLocal, '+');
            if ($plusPos !== false) {
                $canonicalLocal = substr($canonicalLocal, 0, $plusPos);
            }
            $canonicalLocal = str_replace('.', '', $canonicalLocal);
            $canonicalDomain = 'gmail.com';
        }

        if ($canonicalLocal === '') {
            return ['valid' => false, 'normalized' => null, 'canonical' => null, 'sha256' => null, 'reason' => 'invalid_email_syntax'];
        }

        $canonical = $canonicalLocal.'@'.$canonicalDomain;

        return [
            'valid' => true,
            'normalized' => $lower,
            'canonical' => $canonical,
            'sha256' => hash('sha256', $canonical),
            'reason' => null,
        ];
    }

    /**
     * Normalize & strictly validate a phone number into ITU-T E.164 format (+<country><national>)
     * per Google Ads Customer Match requirements. Never guesses ambiguous short/local numbers.
     *
     * @return array{valid: bool, e164: ?string, sha256: ?string, country_iso: ?string, reason: ?string}
     */
    public function normalizePhone(
        ?string $raw,
        ?string $countryHint = null,
        bool $excludeTestAndInternal = true,
        ?string $businessWhatsapp = null
    ): array {
        $stripped = trim((string) preg_replace('/[\x00-\x1F\x7F\x{200B}-\x{200F}\x{202A}-\x{202E}\x{FEFF}]+/u', '', (string) $raw));
        if ($stripped === '' || strcasecmp($stripped, 'n/a') === 0 || strcasecmp($stripped, 'null') === 0 || strcasecmp($stripped, 'none') === 0) {
            return ['valid' => false, 'e164' => null, 'sha256' => null, 'country_iso' => null, 'reason' => 'missing_phone'];
        }

        $hasPlus = str_starts_with($stripped, '+');
        $digits = preg_replace('/\D+/', '', $stripped) ?? '';
        if ($digits === '' || strlen($digits) < 7) {
            return ['valid' => false, 'e164' => null, 'sha256' => null, 'country_iso' => null, 'reason' => 'phone_too_short'];
        }

        $e164 = null;
        $countryIso = $this->normalizeCountryToIso2($countryHint);

        if ($hasPlus) {
            $e164 = '+'.$digits;
        } elseif (str_starts_with($digits, '00') && strlen($digits) >= 10) {
            $e164 = '+'.substr($digits, 2);
        } elseif (preg_match('/^05\d{8}$/', $digits)) {
            // Standard 10-digit UAE mobile number (050/052/054/055/056/058...)
            $e164 = '+971'.substr($digits, 1);
            $countryIso = 'AE';
        } elseif (preg_match('/^5\d{8}$/', $digits) && $countryIso === 'AE') {
            // 9-digit UAE mobile without leading 0 when country is confirmed AE
            $e164 = '+971'.$digits;
        } else {
            // Attempt unambiguous bare international prefix matching (strict length check per dial code)
            foreach (self::DIAL_CODE_RULES as $code => [$iso, $minLen, $maxLen, $stripTrunkZero]) {
                if (str_starts_with($digits, (string) $code)) {
                    $len = strlen($digits);
                    if ($len >= $minLen && $len <= $maxLen) {
                        $e164 = '+'.$digits;
                        $countryIso = $countryIso ?: $iso;
                        break;
                    }
                    // Handle bare international with accidental trunk 0 after dial code (e.g. 9710501234567)
                    $afterCode = substr($digits, strlen((string) $code));
                    if ($stripTrunkZero && str_starts_with($afterCode, '0')) {
                        $repaired = $code.ltrim($afterCode, '0');
                        if (strlen($repaired) >= $minLen && strlen($repaired) <= $maxLen) {
                            $e164 = '+'.$repaired;
                            $countryIso = $countryIso ?: $iso;
                            break;
                        }
                    }
                }
            }
        }

        if ($e164 === null) {
            return ['valid' => false, 'e164' => null, 'sha256' => null, 'country_iso' => null, 'reason' => 'phone_missing_country_code'];
        }

        // Repair malformed trunk zero directly after known country code (e.g. +9710501234567 -> +971501234567)
        // and verify known dial-code length bounds so truncated numbers (e.g. +97150123) never leak into exports.
        $e164Digits = substr($e164, 1);
        $matchedDialIso = null;
        foreach (self::DIAL_CODE_RULES as $code => [$iso, $minLen, $maxLen, $stripTrunkZero]) {
            if (str_starts_with($e164Digits, (string) $code)) {
                $matchedDialIso = $iso;
                $afterCode = substr($e164Digits, strlen((string) $code));
                if ($stripTrunkZero && str_starts_with($afterCode, '0')) {
                    $repaired = $code.ltrim($afterCode, '0');
                    if (strlen($repaired) >= $minLen && strlen($repaired) <= $maxLen) {
                        $e164Digits = $repaired;
                        $e164 = '+'.$e164Digits;
                    }
                }
                if (strlen($e164Digits) < $minLen || strlen($e164Digits) > $maxLen) {
                    return ['valid' => false, 'e164' => null, 'sha256' => null, 'country_iso' => null, 'reason' => 'invalid_e164_phone'];
                }
                break;
            }
        }

        // ITU-T E.164 final strict format check (+[1-9] followed by 7..14 more digits = 8..15 total digits)
        if (! preg_match('/^\+[1-9]\d{7,14}$/', $e164)) {
            return ['valid' => false, 'e164' => null, 'sha256' => null, 'country_iso' => null, 'reason' => 'invalid_e164_phone'];
        }

        // Reject dummy/repeating/sequential national digits (e.g., +97100000000, +11111111111)
        $tailDigits = substr($e164Digits, -7);
        if (preg_match('/^(\d)\1{6,}$/', $tailDigits) || str_contains($e164Digits, '12345678')) {
            return ['valid' => false, 'e164' => null, 'sha256' => null, 'country_iso' => null, 'reason' => 'placeholder_or_test_phone'];
        }

        if ($excludeTestAndInternal) {
            if (in_array($e164, self::SYNTHETIC_TEST_PHONES, true)) {
                return ['valid' => false, 'e164' => null, 'sha256' => null, 'country_iso' => null, 'reason' => 'internal_or_synthetic_phone'];
            }

            $bizDigits = preg_replace('/\D+/', '', (string) ($businessWhatsapp ?? '971502456056')) ?? '';
            if ($bizDigits !== '' && $e164 === '+'.$bizDigits) {
                return ['valid' => false, 'e164' => null, 'sha256' => null, 'country_iso' => null, 'reason' => 'internal_or_synthetic_phone'];
            }
        }

        return [
            'valid' => true,
            'e164' => $e164,
            'sha256' => hash('sha256', $e164),
            'country_iso' => $matchedDialIso ?: $countryIso,
            'reason' => null,
        ];
    }

    /**
     * Clean and split a raw full name (or explicit first/last) into Google Ads First Name & Last Name.
     *
     * @return array{first_name: ?string, last_name: ?string, first_name_sha256: ?string, last_name_sha256: ?string}
     */
    public function normalizeName(?string $rawFullName, ?string $explicitFirst = null, ?string $explicitLast = null): array
    {
        $first = $this->cleanNameToken($explicitFirst);
        $last = $this->cleanNameToken($explicitLast);

        if ($first === null && $last === null) {
            $full = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $rawFullName));
            $full = trim(ltrim($full, "=+-@\t\r\n"));
            $full = preg_replace('/\s+/u', ' ', $full) ?? '';

            if ($full === '' || in_array(mb_strtolower($full, 'UTF-8'), self::PLACEHOLDER_NAMES, true)) {
                return ['first_name' => null, 'last_name' => null, 'first_name_sha256' => null, 'last_name_sha256' => null];
            }

            // Strip common honorific prefixes per Google Ads naming hygiene
            $full = preg_replace('/^(?:mr|mrs|ms|miss|dr|prof|eng|sheikh|sir)\.?\s+/iu', '', $full) ?? $full;
            $full = trim($full);

            if ($full === '' || in_array(mb_strtolower($full, 'UTF-8'), self::PLACEHOLDER_NAMES, true)) {
                return ['first_name' => null, 'last_name' => null, 'first_name_sha256' => null, 'last_name_sha256' => null];
            }

            $tokens = preg_split('/\s+/u', $full, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if (count($tokens) >= 2) {
                $first = $this->cleanNameToken(array_shift($tokens));
                $last = $this->cleanNameToken(implode(' ', $tokens));
            } elseif (count($tokens) === 1) {
                $first = $this->cleanNameToken($tokens[0]);
            }
        }

        $firstSha = null;
        if ($first !== null) {
            $firstHashNorm = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[^\p{L}\s]+/u', '', mb_strtolower($first, 'UTF-8'))));
            $firstSha = $firstHashNorm !== '' ? hash('sha256', $firstHashNorm) : null;
        }

        $lastSha = null;
        if ($last !== null) {
            $lastHashNorm = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[^\p{L}\s]+/u', '', mb_strtolower($last, 'UTF-8'))));
            $lastSha = $lastHashNorm !== '' ? hash('sha256', $lastHashNorm) : null;
        }

        return [
            'first_name' => $first,
            'last_name' => $last,
            'first_name_sha256' => $firstSha,
            'last_name_sha256' => $lastSha,
        ];
    }

    /**
     * Resolve country text, ip_location ("Dubai, United Arab Emirates"), or ISO-2 into strict uppercase ISO 3166-1 alpha-2.
     */
    public function normalizeCountryToIso2(?string $country, ?string $ipLocation = null, ?string $phoneIsoFallback = null): ?string
    {
        $candidates = [];
        if ($country !== null && trim($country) !== '') {
            $candidates[] = trim($country);
        }
        if ($ipLocation !== null && trim($ipLocation) !== '') {
            $locParts = array_reverse(array_map('trim', explode(',', $ipLocation)));
            foreach ($locParts as $part) {
                if ($part !== '') {
                    $candidates[] = $part;
                }
            }
        }

        foreach ($candidates as $raw) {
            $clean = trim((string) preg_replace('/[^\p{L}\p{N}\s\.\-]+/u', '', $raw));
            if ($clean === '' || strcasecmp($clean, 'unknown') === 0 || strcasecmp($clean, 'not available') === 0 || strcasecmp($clean, 'n/a') === 0) {
                continue;
            }

            $upper = strtoupper($clean);
            if (strlen($upper) === 2 && isset(self::VALID_ISO2[$upper])) {
                return $upper;
            }

            $lower = mb_strtolower($clean, 'UTF-8');
            if (isset(self::COUNTRY_NAME_MAP[$lower])) {
                return self::COUNTRY_NAME_MAP[$lower];
            }
        }

        if ($phoneIsoFallback !== null && isset(self::VALID_ISO2[strtoupper($phoneIsoFallback)])) {
            return strtoupper($phoneIsoFallback);
        }

        return null;
    }

    /**
     * Normalize optional postal/ZIP code (strictly unhashed in Google Ads Customer Match).
     */
    public function normalizeZip(?string $raw): ?string
    {
        $clean = trim((string) preg_replace('/[^A-Za-z0-9\-\s]/', '', (string) $raw));
        $clean = trim(ltrim($clean, '-'));
        if ($clean === '' || strlen($clean) < 3 || strlen($clean) > 12) {
            return null;
        }
        if (preg_match('/^0+$/', $clean) || strcasecmp($clean, 'n/a') === 0) {
            return null;
        }

        return strtoupper($clean);
    }

    public function isEeaCountry(?string $iso2): bool
    {
        return $iso2 !== null && in_array(strtoupper($iso2), self::EEA_ISO2, true);
    }

    /**
     * Whether Google Ads Customer Match prohibits IP & interaction timestamp signals for this country
     * (EEA + United Kingdom GB + Switzerland CH).
     */
    public function isIpMatchingRestrictedCountry(?string $iso2): bool
    {
        return $iso2 !== null && in_array(strtoupper($iso2), self::IP_MATCHING_RESTRICTED_ISO2, true);
    }

    /**
     * Strictly normalize & validate a globally routable public IPv4 or IPv6 address for Google Ads Customer Match.
     *
     * Rejects loopback, RFC 1918 private, RFC 6598 CGNAT (100.64.0.0/10), link-local, multicast,
     * RFC 5737 / RFC 3849 documentation test blocks (192.0.2.0/24, 198.51.100.0/24, 203.0.113.0/24, 2001:db8::/32),
     * RFC 2544 benchmark (198.18.0.0/15), and Google Ads Data Manager's own 27 crawler CIDRs.
     */
    public function normalizePublicIp(?string $raw): ?string
    {
        $clean = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', '', (string) $raw));
        if ($clean === '') {
            return null;
        }

        // If a proxy chain was stored ("clientIp, proxyIp"), evaluate left-to-right for the client's public IP
        if (str_contains($clean, ',')) {
            foreach (explode(',', $clean) as $part) {
                $resolved = $this->normalizePublicIp($part);
                if ($resolved !== null) {
                    return $resolved;
                }
            }

            return null;
        }

        if (in_array(strtolower($clean), ['n/a', 'na', 'null', 'none', 'unknown', 'not available', '0.0.0.0', '::', '::1'], true)) {
            return null;
        }

        // Strip bracketed IPv6 with optional port: [2001:4860:4860::8888]:443 -> 2001:4860:4860::8888
        if (str_starts_with($clean, '[')) {
            $closeBracket = strpos($clean, ']');
            if ($closeBracket === false) {
                return null;
            }
            $clean = substr($clean, 1, $closeBracket - 1);
        } elseif (substr_count($clean, ':') === 1 && str_contains($clean, '.')) {
            // Strip accidental :port on IPv4: 94.200.12.34:54321 -> 94.200.12.34
            [$ipPart] = explode(':', $clean, 2);
            $clean = trim($ipPart);
        }

        // Strip IPv6 zone index (%eth0) if present
        if (str_contains($clean, '%')) {
            [$clean] = explode('%', $clean, 2);
        }

        if (filter_var($clean, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $packed = @inet_pton($clean);
            if ($packed === false || strlen($packed) !== 16) {
                return null;
            }

            // Unwrap IPv4-mapped IPv6 (::ffff:a.b.c.d) and validate via strict IPv4 rules
            if (substr($packed, 0, 12) === str_repeat("\x00", 10)."\xff\xff") {
                $mappedIpv4 = @inet_ntop(substr($packed, 12, 4));

                return is_string($mappedIpv4) ? $this->normalizePublicIp($mappedIpv4) : null;
            }

            if (! filter_var($clean, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return null;
            }

            // Reject RFC 3849 IPv6 Documentation range (2001:db8::/32) & RFC 6666 Discard-Only (100::/64)
            if (substr($packed, 0, 4) === "\x20\x01\x0d\xb8" || substr($packed, 0, 8) === "\x01\x00\x00\x00\x00\x00\x00\x00") {
                return null;
            }

            $canonicalV6 = @inet_ntop($packed);

            return is_string($canonicalV6) ? strtolower($canonicalV6) : null;
        }

        if (! filter_var($clean, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }

        $ipLong = ip2long($clean);
        if ($ipLong === false) {
            return null;
        }

        // Additional non-public IANA IPv4 blocks not covered by PHP's FILTER_FLAG_NO_RES_RANGE
        $excludedIpv4Cidrs = [
            ['100.64.0.0', 10],   // RFC 6598 Shared Carrier-Grade NAT
            ['192.0.0.0', 24],    // RFC 6890 IETF Protocol Assignments
            ['192.0.2.0', 24],    // RFC 5737 Documentation TEST-NET-1
            ['198.18.0.0', 15],   // RFC 2544 Network Interconnect Benchmark
            ['198.51.100.0', 24], // RFC 5737 Documentation TEST-NET-2
            ['203.0.113.0', 24],  // RFC 5737 Documentation TEST-NET-3
        ];

        foreach ($excludedIpv4Cidrs as [$subnet, $bits]) {
            $subnetLong = ip2long($subnet);
            if ($subnetLong === false) {
                continue;
            }
            $mask = (-1 << (32 - $bits));
            if (($ipLong & $mask) === ($subnetLong & $mask)) {
                return null;
            }
        }

        if (GoogleAdsDataManagerSyncService::isGoogleDataManagerIp($clean)) {
            return null;
        }

        return $clean;
    }

    /**
     * Parse and validate a raw interaction timestamp into canonical UTC RFC 3339 / ISO 8601 (`YYYY-MM-DDTHH:MM:SSZ`)
     * accepted by Google Ads Data Manager (`Multiple formats with time zone` & `google.protobuf.Timestamp`).
     */
    public function normalizeInteractionTimestamp(mixed $raw, ?Carbon $nowUtc = null): ?string
    {
        if ($raw === null) {
            return null;
        }

        $str = trim((string) $raw);
        if ($str === '' || str_starts_with($str, '0000-00-00') || in_array(strtolower($str), ['n/a', 'null', 'none'], true)) {
            return null;
        }

        try {
            $dt = ($raw instanceof Carbon) ? $raw->copy()->utc() : Carbon::parse($str, 'UTC')->utc();
        } catch (\Throwable) {
            return null;
        }

        $refNow = ($nowUtc ?? Carbon::now('UTC'))->copy()->utc();

        // Reject bogus pre-2020 epoch/default dates or far-future corrupted timestamps (> 10 minutes ahead)
        if ($dt->year < 2020 || $dt->greaterThan($refNow->copy()->addMinutes(10))) {
            return null;
        }

        // Clamp minor server clock drift (<= 10 minutes) so Google never rejects a future timestamp
        if ($dt->greaterThan($refNow)) {
            $dt = $refNow;
        }

        return $dt->format('Y-m-d\TH:i:s\Z');
    }

    public function maskIdentifier(string $type, string $normalizedValue): string
    {
        if ($type === 'email' && str_contains($normalizedValue, '@')) {
            [$local, $domain] = explode('@', $normalizedValue, 2);
            $visible = mb_substr($local, 0, min(2, mb_strlen($local)));

            return $visible.'***@'.$domain;
        }

        $len = strlen($normalizedValue);
        if ($len <= 6) {
            return str_repeat('*', $len);
        }

        return substr($normalizedValue, 0, 5).str_repeat('*', max(2, $len - 8)).substr($normalizedValue, -3);
    }

    /**
     * Build the complete deduplicated, Google-Ads-ready Customer Match audience + excluded diagnostics + KPI metrics.
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *   filters: array<string, mixed>,
     *   contacts: list<array<string, mixed>>,
     *   excluded: list<array<string, mixed>>,
     *   stats: array<string, mixed>,
     *   available_booking_statuses: list<string>,
     *   available_whatsapp_statuses: list<string>,
     *   available_tours: list<array{id: int, name: string}>
     * }
     */
    public function buildAudience(array $filters = []): array
    {
        $normalizedFilters = $this->normalizeFilters($filters);

        $excludeTestAndInternal = (bool) $normalizedFilters['exclude_test_and_internal'];
        $respectSuppressions = (bool) $normalizedFilters['respect_suppressions'];
        $excludeEea = (bool) $normalizedFilters['exclude_eea'];
        $onlyGclid = (bool) $normalizedFilters['only_gclid'];
        $identifierMode = (string) $normalizedFilters['identifier_mode'];
        $search = mb_strtolower(trim((string) $normalizedFilters['search']), 'UTF-8');

        $ipSecurity = null;
        if ($excludeTestAndInternal) {
            try {
                $ipSecurity = app(IpSecurityService::class);
            } catch (\Throwable $e) {
                Log::debug('GoogleAdsCustomerMatchService IpSecurityService load skipped', ['error' => $e->getMessage()]);
            }
        }

        $businessWhatsapp = '971502456056';
        try {
            $businessWhatsapp = (string) app(SettingsService::class)->get('site_whatsapp', '971502456056');
        } catch (\Throwable) {
        }

        // Load active manual suppressions
        $suppressedEmailHashes = [];
        $suppressedPhoneHashes = [];
        if ($respectSuppressions && SchemaCache::hasTable('customer_match_suppressions')) {
            try {
                foreach (CustomerMatchSuppression::all(['identifier_type', 'identifier_hash']) as $sup) {
                    if ($sup->identifier_type === 'email') {
                        $suppressedEmailHashes[$sup->identifier_hash] = true;
                    } elseif ($sup->identifier_type === 'phone') {
                        $suppressedPhoneHashes[$sup->identifier_hash] = true;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('GoogleAdsCustomerMatchService suppression lookup failed', ['error' => $e->getMessage()]);
            }
        }

        // Resolve optional Tour filter name for matching against whatsapp_inquiries.tour_name
        $filterTourId = $normalizedFilters['tour_id'];
        $filterTourNameLower = null;
        if ($filterTourId !== null && SchemaCache::hasTable('tours')) {
            $tourModel = Tour::find($filterTourId);
            if ($tourModel) {
                $filterTourNameLower = mb_strtolower(trim((string) $tourModel->name), 'UTF-8');
            }
        }

        $rawRecords = $this->collectRawRecords($normalizedFilters, $filterTourId, $filterTourNameLower);
        $rawScanned = count($rawRecords);

        $eligibleNodes = [];
        $excludedRecords = [];
        $exclusionCounts = [];
        $rawBySource = [
            'booking' => 0,
            'incomplete_booking' => 0,
            'whatsapp_lead' => 0,
            'contact_inquiry' => 0,
            'subscriber' => 0,
        ];

        $recordExclusion = function (array $raw, string $reasonCode, string $reasonLabel) use (&$excludedRecords, &$exclusionCounts): void {
            $exclusionCounts[$reasonCode] = ($exclusionCounts[$reasonCode] ?? 0) + 1;
            $excludedRecords[] = [
                'source' => $raw['source'],
                'source_id' => $raw['source_id'],
                'reference' => $raw['reference'],
                'status' => $raw['status'],
                'raw_name' => $raw['raw_name'],
                'raw_email' => $raw['raw_email'],
                'raw_phone' => $raw['raw_phone'],
                'raw_country' => $raw['raw_country'] ?: $raw['raw_ip_location'],
                'reason_code' => $reasonCode,
                'reason_label' => $reasonLabel,
                'created_at' => $raw['created_at'],
            ];
        };

        foreach ($rawRecords as $raw) {
            $rawBySource[$raw['source']] = ($rawBySource[$raw['source']] ?? 0) + 1;

            // 1. Ignored staff/testing IP or firewall-blocked bot IP check (supports exact IPs & CIDR ranges)
            if ($excludeTestAndInternal && $ipSecurity !== null && ! empty($raw['ip_address'])) {
                if ($ipSecurity->isIpIgnoredFromAnalytics($raw['ip_address']) || $ipSecurity->isIpBlocked($raw['ip_address'])) {
                    $recordExclusion($raw, 'ignored_staff_ip', 'Ignored Staff / Blocked IP');

                    continue;
                }
            }

            // 2. Synthetic QA name marker check
            if ($excludeTestAndInternal && $this->isSyntheticQaRecord($raw)) {
                $recordExclusion($raw, 'synthetic_qa_record', 'Synthetic QA / Automated Test Record');

                continue;
            }

            // 3. Optional GCLID-only filter
            if ($onlyGclid && trim((string) ($raw['gclid'] ?? '')) === '') {
                $recordExclusion($raw, 'missing_gclid', 'No Google Ads Click ID (GCLID)');

                continue;
            }

            // 4. Normalize Email & Phone strictly to Google Ads spec
            $emailRes = $this->normalizeEmail($raw['raw_email'], $excludeTestAndInternal);
            $countryPreHint = $this->normalizeCountryToIso2($raw['raw_country'], $raw['raw_ip_location']);
            $phoneRes = $this->normalizePhone($raw['raw_phone'], $countryPreHint, $excludeTestAndInternal, $businessWhatsapp);

            // 5. Enforce Google Ads mandatory identifier adequacy (at least 1 valid Email or E.164 Phone)
            if (! $emailRes['valid'] && ! $phoneRes['valid']) {
                [$code, $label] = $this->classifyInadequateReason($emailRes['reason'], $phoneRes['reason']);
                $recordExclusion($raw, $code, $label);

                continue;
            }

            // 6. Flag manual suppression (evaluated transitively across the unified identity cluster below)
            $isNodeSuppressed = $respectSuppressions && (
                ($emailRes['valid'] && isset($suppressedEmailHashes[$emailRes['sha256']]))
                || ($phoneRes['valid'] && isset($suppressedPhoneHashes[$phoneRes['sha256']]))
            );

            $nameRes = $this->normalizeName($raw['raw_name'], $raw['raw_first_name'], $raw['raw_last_name']);
            $countryIso2 = $this->normalizeCountryToIso2($raw['raw_country'], $raw['raw_ip_location'], $phoneRes['country_iso']);
            $zip = $this->normalizeZip($raw['raw_zip']);
            [$nodePublicIp, $nodeIpFirstAt, $nodeIpLastAt] = $this->resolveRecordIpObservation($raw);

            $eligibleNodes[] = [
                'source' => $raw['source'],
                'source_id' => $raw['source_id'],
                'converted_booking_id' => $raw['converted_booking_id'] ?? null,
                'reference' => $raw['reference'],
                'status' => $raw['status'],
                'email' => $emailRes['canonical'],
                'email_display' => $emailRes['normalized'],
                'email_sha256' => $emailRes['sha256'],
                'phone' => $phoneRes['e164'],
                'phone_sha256' => $phoneRes['sha256'],
                'first_name' => $nameRes['first_name'],
                'last_name' => $nameRes['last_name'],
                'first_name_sha256' => $nameRes['first_name_sha256'],
                'last_name_sha256' => $nameRes['last_name_sha256'],
                'country' => $countryIso2,
                'city' => $this->cleanGeoToken($raw['raw_city'] ?? null),
                'region' => $this->cleanGeoToken($raw['raw_region'] ?? null),
                'zip' => $zip,
                'public_ip' => $nodePublicIp,
                'ip_first_at' => $nodeIpFirstAt,
                'ip_last_at' => $nodeIpLastAt,
                'booking_value' => (float) ($raw['booking_value'] ?? 0.0),
                'has_gclid' => trim((string) ($raw['gclid'] ?? '')) !== '',
                'is_verified' => (bool) ($raw['is_verified'] ?? false),
                'is_suppressed' => $isNodeSuppressed,
                'created_at' => $raw['created_at'],
                'priority' => $this->computeRecordPriority($raw['source'], $raw['status']),
            ];
        }

        // 7. Transitive Union-Find Deduplication across canonical Email AND E.164 Phone
        $allMerged = $this->deduplicateWithUnionFind($eligibleNodes);

        // Separate suppressed identity clusters cleanly (if ANY merged record in a person's cluster is suppressed, exclude the whole person)
        $mergedContacts = [];
        $activeNodeCount = 0;
        foreach ($allMerged as $cluster) {
            if (! empty($cluster['is_suppressed'])) {
                $exclusionCounts['manually_suppressed'] = ($exclusionCounts['manually_suppressed'] ?? 0) + 1;
                $excludedRecords[] = [
                    'source' => $cluster['primary_source'],
                    'source_id' => $cluster['source_ids'][0] ?? null,
                    'reference' => $cluster['references'][0] ?? '',
                    'status' => implode(', ', $cluster['statuses']),
                    'raw_name' => trim(($cluster['first_name'] ?? '').' '.($cluster['last_name'] ?? '')),
                    'raw_email' => $cluster['email'] ?? '',
                    'raw_phone' => $cluster['phone'] ?? '',
                    'raw_country' => $cluster['country'] ?? '',
                    'reason_code' => 'manually_suppressed',
                    'reason_label' => 'Manually Suppressed / Opted Out',
                    'created_at' => $cluster['last_seen_at'],
                ];

                continue;
            }
            $activeNodeCount += (int) $cluster['merged_count'];
            $mergedContacts[] = $cluster;
        }
        $duplicatesMerged = max(0, $activeNodeCount - count($mergedContacts));

        // 8. Post-merge adequacy & privacy filters (Dual-Key / Email-Only / Phone-Only / Exclude EEA / Search)
        $finalContacts = [];
        foreach ($mergedContacts as $contact) {
            if ($excludeEea && $contact['is_eea']) {
                $exclusionCounts['eea_excluded'] = ($exclusionCounts['eea_excluded'] ?? 0) + 1;
                $excludedRecords[] = [
                    'source' => $contact['primary_source'],
                    'source_id' => $contact['source_ids'][0] ?? null,
                    'reference' => $contact['references'][0] ?? '',
                    'status' => implode(', ', $contact['statuses']),
                    'raw_name' => trim(($contact['first_name'] ?? '').' '.($contact['last_name'] ?? '')),
                    'raw_email' => $contact['email'] ?? '',
                    'raw_phone' => $contact['phone'] ?? '',
                    'raw_country' => $contact['country'] ?? '',
                    'reason_code' => 'eea_excluded',
                    'reason_label' => 'Excluded by EEA / UK Privacy Filter',
                    'created_at' => $contact['last_seen_at'],
                ];

                continue;
            }

            if ($identifierMode === 'both' && ($contact['email'] === null || $contact['phone'] === null)) {
                $exclusionCounts['missing_dual_identifier'] = ($exclusionCounts['missing_dual_identifier'] ?? 0) + 1;
                $excludedRecords[] = [
                    'source' => $contact['primary_source'],
                    'source_id' => $contact['source_ids'][0] ?? null,
                    'reference' => $contact['references'][0] ?? '',
                    'status' => implode(', ', $contact['statuses']),
                    'raw_name' => trim(($contact['first_name'] ?? '').' '.($contact['last_name'] ?? '')),
                    'raw_email' => $contact['email'] ?? '',
                    'raw_phone' => $contact['phone'] ?? '',
                    'raw_country' => $contact['country'] ?? '',
                    'reason_code' => 'missing_dual_identifier',
                    'reason_label' => 'Requires Both Email & Phone (Dual-Key Filter)',
                    'created_at' => $contact['last_seen_at'],
                ];

                continue;
            }

            if ($identifierMode === 'email_only' && $contact['email'] === null) {
                $exclusionCounts['missing_email_filter'] = ($exclusionCounts['missing_email_filter'] ?? 0) + 1;
                $excludedRecords[] = [
                    'source' => $contact['primary_source'],
                    'source_id' => $contact['source_ids'][0] ?? null,
                    'reference' => $contact['references'][0] ?? '',
                    'status' => implode(', ', $contact['statuses']),
                    'raw_name' => trim(($contact['first_name'] ?? '').' '.($contact['last_name'] ?? '')),
                    'raw_email' => '',
                    'raw_phone' => $contact['phone'] ?? '',
                    'raw_country' => $contact['country'] ?? '',
                    'reason_code' => 'missing_email_filter',
                    'reason_label' => 'Requires Valid Email (Email-Only Filter)',
                    'created_at' => $contact['last_seen_at'],
                ];

                continue;
            }

            if ($identifierMode === 'phone_only' && $contact['phone'] === null) {
                $exclusionCounts['missing_phone_filter'] = ($exclusionCounts['missing_phone_filter'] ?? 0) + 1;
                $excludedRecords[] = [
                    'source' => $contact['primary_source'],
                    'source_id' => $contact['source_ids'][0] ?? null,
                    'reference' => $contact['references'][0] ?? '',
                    'status' => implode(', ', $contact['statuses']),
                    'raw_name' => trim(($contact['first_name'] ?? '').' '.($contact['last_name'] ?? '')),
                    'raw_email' => $contact['email'] ?? '',
                    'raw_phone' => '',
                    'raw_country' => $contact['country'] ?? '',
                    'reason_code' => 'missing_phone_filter',
                    'reason_label' => 'Requires Valid E.164 Phone (Phone-Only Filter)',
                    'created_at' => $contact['last_seen_at'],
                ];

                continue;
            }

            if ($search !== '') {
                $haystack = mb_strtolower(implode(' ', array_filter([
                    $contact['first_name'],
                    $contact['last_name'],
                    $contact['email'],
                    $contact['phone'],
                    $contact['country'],
                    implode(' ', $contact['sources']),
                    implode(' ', $contact['statuses']),
                    implode(' ', $contact['references']),
                ])), 'UTF-8');

                if (! str_contains($haystack, $search)) {
                    continue;
                }
            }

            $finalContacts[] = $contact;
        }

        // Sort newest activity first
        usort($finalContacts, static function (array $a, array $b): int {
            return strcmp((string) ($b['last_seen_at'] ?? ''), (string) ($a['last_seen_at'] ?? ''));
        });

        usort($excludedRecords, static function (array $a, array $b): int {
            return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
        });

        // Compute summary KPIs
        $totalEligible = count($finalContacts);
        $bothCount = 0;
        $emailOnlyCount = 0;
        $phoneOnlyCount = 0;
        $withEmailCount = 0;
        $withPhoneCount = 0;
        $withFullNameCount = 0;
        $withCountryCount = 0;
        $withCompleteAddressCount = 0;
        $withIpCount = 0;
        $withIpWindowCount = 0;
        $ipRestrictedCount = 0;
        $eeaCount = 0;
        $gclidCount = 0;
        $verifiedCount = 0;
        $multiEmailCount = 0;
        $multiPhoneCount = 0;
        $uniqueSourceHits = [
            'booking' => 0,
            'incomplete_booking' => 0,
            'whatsapp_lead' => 0,
            'contact_inquiry' => 0,
            'subscriber' => 0,
        ];

        foreach ($finalContacts as $c) {
            $hasE = $c['email'] !== null;
            $hasP = $c['phone'] !== null;
            if ($hasE) {
                $withEmailCount++;
            }
            if ($hasP) {
                $withPhoneCount++;
            }
            if ($hasE && $hasP) {
                $bothCount++;
            } elseif ($hasE) {
                $emailOnlyCount++;
            } else {
                $phoneOnlyCount++;
            }
            if (count($c['emails'] ?? []) > 1) {
                $multiEmailCount++;
            }
            if (count($c['phones'] ?? []) > 1) {
                $multiPhoneCount++;
            }
            if ($c['first_name'] !== null && $c['last_name'] !== null) {
                $withFullNameCount++;
            }
            if ($c['country'] !== null) {
                $withCountryCount++;
            }
            if ($c['first_name'] !== null && $c['last_name'] !== null && $c['country'] !== null && $c['zip'] !== null) {
                $withCompleteAddressCount++;
            }
            if (! empty($c['ip_address'])) {
                $withIpCount++;
                if (! empty($c['first_ip_timestamp']) && ! empty($c['last_ip_timestamp']) && $c['first_ip_timestamp'] !== $c['last_ip_timestamp']) {
                    $withIpWindowCount++;
                }
            }
            if (! empty($c['is_ip_restricted'])) {
                $ipRestrictedCount++;
            }
            if ($c['is_eea']) {
                $eeaCount++;
            }
            if ($c['has_gclid']) {
                $gclidCount++;
            }
            if ($c['is_verified']) {
                $verifiedCount++;
            }
            foreach ($c['sources'] as $src) {
                if (isset($uniqueSourceHits[$src])) {
                    $uniqueSourceHits[$src]++;
                }
            }
        }

        // Weighted Match Strength Score (0-100): reflects multi-key Google Ads match rate potential
        $matchStrengthScore = 0;
        if ($totalEligible > 0) {
            $dualRatio = $bothCount / $totalEligible;
            $emailRatio = $withEmailCount / $totalEligible;
            $phoneRatio = $withPhoneCount / $totalEligible;
            $countryRatio = $withCountryCount / $totalEligible;
            $matchStrengthScore = (int) min(100, round(
                ($dualRatio * 45) + ($emailRatio * 25) + ($phoneRatio * 20) + ($countryRatio * 10)
            ));
        }

        $stats = [
            'raw_records_scanned' => $rawScanned,
            'raw_by_source' => $rawBySource,
            'eligible_unique_count' => $totalEligible,
            'duplicates_merged' => $duplicatesMerged,
            'excluded_count' => count($excludedRecords),
            'exclusion_breakdown' => $exclusionCounts,
            'both_count' => $bothCount,
            'email_only_count' => $emailOnlyCount,
            'phone_only_count' => $phoneOnlyCount,
            'with_email_count' => $withEmailCount,
            'with_phone_count' => $withPhoneCount,
            'with_full_name_count' => $withFullNameCount,
            'with_country_count' => $withCountryCount,
            'with_complete_address_count' => $withCompleteAddressCount,
            'with_ip_count' => $withIpCount,
            'with_ip_window_count' => $withIpWindowCount,
            'ip_restricted_count' => $ipRestrictedCount,
            'eea_count' => $eeaCount,
            'gclid_count' => $gclidCount,
            'verified_count' => $verifiedCount,
            'multi_email_count' => $multiEmailCount,
            'multi_phone_count' => $multiPhoneCount,
            'unique_source_hits' => $uniqueSourceHits,
            'match_strength_score' => $matchStrengthScore,
            'google_minimum_met' => $totalEligible >= 100,
            'google_minimum_progress_pct' => min(100, (int) round(($totalEligible / 100) * 100)),
        ];

        return [
            'filters' => $normalizedFilters,
            'contacts' => $finalContacts,
            'excluded' => $excludedRecords,
            'stats' => $stats,
            'available_booking_statuses' => $this->loadAvailableBookingStatuses(),
            'available_whatsapp_statuses' => $this->loadAvailableWhatsappStatuses(),
            'available_tours' => $this->loadAvailableTours(),
        ];
    }

    /**
     * Format deduplicated contacts into exact Google Ads Customer Match / Data Manager CSV headers & rows.
     *
     * @param  list<array<string, mixed>>  $contacts
     * @param  array{ad_user_data?: string, ad_personalization?: string}  $consentDefaults
     * @return array{headers: list<string>, rows: list<list<string>>, exported_count: int, email_count: int, phone_count: int, both_count: int, ip_count: int}
     */
    public function buildCsvDataset(
        array $contacts,
        string $template = 'email_phone',
        string $format = 'plain',
        array $consentDefaults = []
    ): array {
        $template = in_array($template, self::VALID_TEMPLATES, true) ? $template : 'email_phone';
        $format = in_array($format, self::VALID_FORMATS, true) ? $format : 'plain';

        $adUserDataCsv = $this->mapConsentToCsvLabel($consentDefaults['ad_user_data'] ?? 'CONSENT_GRANTED');
        $adPersonalizationCsv = $this->mapConsentToCsvLabel($consentDefaults['ad_personalization'] ?? 'CONSENT_GRANTED');

        $headers = match ($template) {
            'full_6col' => ['Email', 'Phone', 'First Name', 'Last Name', 'Country', 'Zip'],
            'data_manager_9col_ip' => [
                'Email',
                'Phone',
                'First Name',
                'Last Name',
                'Country',
                'Zip',
                'IP Address',
                'First Timestamp From IP Address',
                'Last Timestamp From IP Address',
            ],
            'manual_multi_key_8col' => ['Email', 'Email', 'Phone', 'Phone', 'First Name', 'Last Name', 'Country', 'Zip'],
            'multi_key_8col' => ['Email', 'Email 2', 'Phone', 'Phone 2', 'First Name', 'Last Name', 'Country', 'Zip'],
            'data_manager_10col_consent' => ['Email', 'Email 2', 'Phone', 'Phone 2', 'First Name', 'Last Name', 'Country', 'Zip', 'ad_user_data', 'ad_personalization'],
            'data_manager_13col_full' => [
                'Email',
                'Email 2',
                'Phone',
                'Phone 2',
                'First Name',
                'Last Name',
                'Country',
                'Zip',
                'IP Address',
                'First Timestamp From IP Address',
                'Last Timestamp From IP Address',
                'ad_user_data',
                'ad_personalization',
            ],
            'email_only' => ['Email'],
            'phone_only' => ['Phone'],
            default => ['Email', 'Phone'],
        };

        $rows = [];
        $emailCount = 0;
        $phoneCount = 0;
        $bothCount = 0;
        $ipCount = 0;

        foreach ($contacts as $contact) {
            $emailVal = $this->encodePiiField($contact['email'] ?? null, $contact['email_sha256'] ?? null, $format);
            $email2Val = $this->encodePiiField($contact['secondary_email'] ?? null, $contact['secondary_email_sha256'] ?? null, $format);
            $phoneVal = $this->encodePiiField($contact['phone'] ?? null, $contact['phone_sha256'] ?? null, $format);
            $phone2Val = $this->encodePiiField($contact['secondary_phone'] ?? null, $contact['secondary_phone_sha256'] ?? null, $format);
            $firstVal = $this->encodePiiField($contact['first_name'] ?? null, $contact['first_name_sha256'] ?? null, $format);
            $lastVal = $this->encodePiiField($contact['last_name'] ?? null, $contact['last_name_sha256'] ?? null, $format);

            // Official Google Ads Spec: Country (ISO-2), Zip, IP Address, IP Timestamps, and Consent MUST NEVER be hashed!
            $countryVal = (string) ($contact['country'] ?? '');
            $zipVal = (string) ($contact['zip'] ?? '');

            // Enforce Google Ads IP & Timestamp co-presence + EEA/UK/Switzerland (CH) restriction even on ad-hoc contact arrays
            $ipVal = '';
            $firstIpTsVal = '';
            $lastIpTsVal = '';
            if (! $this->isIpMatchingRestrictedCountry($countryVal !== '' ? $countryVal : null)) {
                $cleanIp = $this->normalizePublicIp(isset($contact['ip_address']) ? (string) $contact['ip_address'] : null);
                if ($cleanIp !== null) {
                    $ipVal = $cleanIp;
                    $tsStart = $this->normalizeInteractionTimestamp($contact['first_ip_timestamp'] ?? null);
                    $tsEnd = $this->normalizeInteractionTimestamp($contact['last_ip_timestamp'] ?? null);
                    if ($tsStart !== null && $tsEnd !== null) {
                        if (strcmp($tsStart, $tsEnd) > 0) {
                            [$tsStart, $tsEnd] = [$tsEnd, $tsStart];
                        }
                        $firstIpTsVal = $tsStart;
                        $lastIpTsVal = $tsEnd;
                    } elseif ($tsStart !== null) {
                        $firstIpTsVal = $tsStart;
                        $lastIpTsVal = $tsStart;
                    } elseif ($tsEnd !== null) {
                        $firstIpTsVal = $tsEnd;
                        $lastIpTsVal = $tsEnd;
                    }
                }
            }

            if ($template === 'email_only') {
                if ($emailVal === '') {
                    continue;
                }
                $rows[] = [$emailVal];
                $emailCount++;
            } elseif ($template === 'phone_only') {
                if ($phoneVal === '') {
                    continue;
                }
                $rows[] = [$phoneVal];
                $phoneCount++;
            } elseif ($template === 'full_6col') {
                if ($emailVal === '' && $phoneVal === '') {
                    continue;
                }
                $rows[] = [$emailVal, $phoneVal, $firstVal, $lastVal, $countryVal, $zipVal];
                if ($emailVal !== '') {
                    $emailCount++;
                }
                if ($phoneVal !== '') {
                    $phoneCount++;
                }
                if ($emailVal !== '' && $phoneVal !== '') {
                    $bothCount++;
                }
            } elseif ($template === 'data_manager_9col_ip') {
                if ($emailVal === '' && $phoneVal === '') {
                    continue;
                }
                $rows[] = [
                    $emailVal,
                    $phoneVal,
                    $firstVal,
                    $lastVal,
                    $countryVal,
                    $zipVal,
                    $ipVal,
                    $firstIpTsVal,
                    $lastIpTsVal,
                ];
                if ($emailVal !== '') {
                    $emailCount++;
                }
                if ($phoneVal !== '') {
                    $phoneCount++;
                }
                if ($emailVal !== '' && $phoneVal !== '') {
                    $bothCount++;
                }
                if ($ipVal !== '') {
                    $ipCount++;
                }
            } elseif ($template === 'multi_key_8col' || $template === 'manual_multi_key_8col') {
                if ($emailVal === '' && $phoneVal === '') {
                    continue;
                }
                $rows[] = [$emailVal, $email2Val, $phoneVal, $phone2Val, $firstVal, $lastVal, $countryVal, $zipVal];
                if ($emailVal !== '') {
                    $emailCount++;
                }
                if ($phoneVal !== '') {
                    $phoneCount++;
                }
                if ($emailVal !== '' && $phoneVal !== '') {
                    $bothCount++;
                }
            } elseif ($template === 'data_manager_10col_consent') {
                if ($emailVal === '' && $phoneVal === '') {
                    continue;
                }
                $rows[] = [
                    $emailVal,
                    $email2Val,
                    $phoneVal,
                    $phone2Val,
                    $firstVal,
                    $lastVal,
                    $countryVal,
                    $zipVal,
                    $adUserDataCsv,
                    $adPersonalizationCsv,
                ];
                if ($emailVal !== '') {
                    $emailCount++;
                }
                if ($phoneVal !== '') {
                    $phoneCount++;
                }
                if ($emailVal !== '' && $phoneVal !== '') {
                    $bothCount++;
                }
            } elseif ($template === 'data_manager_13col_full') {
                if ($emailVal === '' && $phoneVal === '') {
                    continue;
                }
                $rows[] = [
                    $emailVal,
                    $email2Val,
                    $phoneVal,
                    $phone2Val,
                    $firstVal,
                    $lastVal,
                    $countryVal,
                    $zipVal,
                    $ipVal,
                    $firstIpTsVal,
                    $lastIpTsVal,
                    $adUserDataCsv,
                    $adPersonalizationCsv,
                ];
                if ($emailVal !== '') {
                    $emailCount++;
                }
                if ($phoneVal !== '') {
                    $phoneCount++;
                }
                if ($emailVal !== '' && $phoneVal !== '') {
                    $bothCount++;
                }
                if ($ipVal !== '') {
                    $ipCount++;
                }
            } else {
                // email_phone (Recommended Google Ads Contact Info Upload)
                if ($emailVal === '' && $phoneVal === '') {
                    continue;
                }
                $rows[] = [$emailVal, $phoneVal];
                if ($emailVal !== '') {
                    $emailCount++;
                }
                if ($phoneVal !== '') {
                    $phoneCount++;
                }
                if ($emailVal !== '' && $phoneVal !== '') {
                    $bothCount++;
                }
            }
        }

        return [
            'headers' => $headers,
            'rows' => $rows,
            'exported_count' => count($rows),
            'email_count' => $emailCount,
            'phone_count' => $phoneCount,
            'both_count' => $bothCount,
            'ip_count' => $ipCount,
        ];
    }

    /**
     * Encode a normalized PII field as Plain UTF-8, SHA-256 (Hex), or SHA-256 (Base64).
     */
    protected function encodePiiField(?string $plainValue, ?string $hexSha256, string $format): string
    {
        if ($format === 'plain') {
            return (string) ($plainValue ?? '');
        }

        $hex = strtolower(trim((string) ($hexSha256 ?? '')));
        if ($hex === '' || ! preg_match('/\A[a-f0-9]{64}\z/', $hex)) {
            return '';
        }

        if ($format === 'sha256_base64') {
            $binary = hex2bin($hex);

            return $binary !== false ? base64_encode($binary) : '';
        }

        return $hex;
    }

    public function mapConsentToCsvLabel(?string $consent): string
    {
        return match (strtoupper(trim((string) $consent))) {
            'CONSENT_GRANTED', 'GRANTED' => 'Granted',
            'CONSENT_DENIED', 'DENIED' => 'Denied',
            default => 'Unspecified',
        };
    }

    /**
     * Render clean RFC 4180 UTF-8 CSV string (strictly NO BOM and no unnecessary quotes around space-separated
     * Google Ads headers like `First Name` / `Last Name`).
     *
     * @param  list<string>  $headers
     * @param  list<list<string>>  $rows
     */
    public function renderCsvString(array $headers, array $rows): string
    {
        $lines = [$this->encodeRfc4180CsvLine($headers)];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $lines[] = $this->encodeRfc4180CsvLine($row);
            }
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * Build Google Ads Offline Click Conversions (OCI) dataset from confirmed/completed GCLID-attributed bookings.
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *   preamble: string,
     *   timezone: string,
     *   conversion_name: string,
     *   headers: list<string>,
     *   rows: list<list<string>>,
     *   exported_count: int,
     *   total_value_aed: float,
     *   raw_records_scanned: int,
     *   duplicates_merged: int,
     *   excluded_count: int
     * }
     */
    public function buildOfflineConversionsDataset(
        array $filters = [],
        string $conversionName = self::DEFAULT_OCI_CONVERSION_NAME
    ): array {
        $normalizedFilters = $this->normalizeFilters($filters);
        $resolvedName = trim(ltrim($conversionName, "=+@\t\r"));
        if ($resolvedName === '') {
            $resolvedName = self::DEFAULT_OCI_CONVERSION_NAME;
        }

        $headers = [
            'Google Click ID',
            'Conversion Name',
            'Conversion Time',
            'Conversion Value',
            'Conversion Currency',
        ];

        if (! SchemaCache::hasTable('bookings') || ! SchemaCache::hasColumn('bookings', 'gclid')) {
            return [
                'preamble' => 'Parameters:TimeZone=Asia/Dubai',
                'timezone' => 'Asia/Dubai',
                'conversion_name' => $resolvedName,
                'headers' => $headers,
                'rows' => [],
                'exported_count' => 0,
                'total_value_aed' => 0.0,
                'raw_records_scanned' => 0,
                'duplicates_merged' => 0,
                'excluded_count' => 0,
            ];
        }

        $excludeTestAndInternal = (bool) $normalizedFilters['exclude_test_and_internal'];
        $ipSecurity = null;
        if ($excludeTestAndInternal) {
            try {
                $ipSecurity = app(IpSecurityService::class);
            } catch (\Throwable $e) {
                Log::debug('GoogleAdsCustomerMatchService OCI IpSecurityService load skipped', ['error' => $e->getMessage()]);
            }
        }

        $query = Booking::query()
            ->whereNotNull('gclid')
            ->where('gclid', '!=', '')
            ->whereIn('status', ['confirmed', 'completed']);

        if ($normalizedFilters['from_date'] !== null) {
            $query->whereDate('created_at', '>=', $normalizedFilters['from_date']);
        }
        if ($normalizedFilters['to_date'] !== null) {
            $query->whereDate('created_at', '<=', $normalizedFilters['to_date']);
        }
        if ($normalizedFilters['tour_id'] !== null) {
            $query->where('tour_id', $normalizedFilters['tour_id']);
        }

        $bookings = $query->orderBy('created_at')->orderBy('id')->get();
        $rawScanned = $bookings->count();

        $rows = [];
        $seenKeys = [];
        $duplicatesMerged = 0;
        $excludedCount = 0;
        $totalValueAed = 0.0;

        foreach ($bookings as $booking) {
            $gclid = trim(ltrim((string) $booking->gclid, "=+@\t\r"));
            if ($gclid === '' || in_array(strtolower($gclid), ['n/a', 'null', 'none', 'not available'], true)) {
                $excludedCount++;

                continue;
            }

            if ($excludeTestAndInternal) {
                $ip = trim((string) ($booking->ip_address ?? ''));
                if ($ip !== '' && $ipSecurity !== null && ($ipSecurity->isIpIgnoredFromAnalytics($ip) || $ipSecurity->isIpBlocked($ip))) {
                    $excludedCount++;

                    continue;
                }

                if ($this->isSyntheticQaRecord([
                    'raw_name' => (string) ($booking->name ?? ''),
                    'raw_email' => (string) ($booking->email ?? ''),
                ]) || in_array(trim((string) ($booking->phone ?? '')), self::SYNTHETIC_TEST_PHONES, true)) {
                    $excludedCount++;

                    continue;
                }
            }

            $refKey = strtoupper(trim((string) ($booking->reference ?: 'BK-'.$booking->id)));
            $dedupeKey = $gclid.'|'.$refKey;
            if (isset($seenKeys[$dedupeKey])) {
                $duplicatesMerged++;

                continue;
            }
            $seenKeys[$dedupeKey] = true;

            $conversionTime = ($booking->created_at ? Carbon::parse($booking->created_at) : Carbon::now())
                ->timezone('Asia/Dubai')
                ->format('Y-m-d H:i:s');

            $numericVal = max(1.0, (float) ($booking->total ?? 0));
            $formattedValue = number_format($numericVal, 2, '.', '');
            $totalValueAed += $numericVal;

            $rows[] = [
                $gclid,
                $resolvedName,
                $conversionTime,
                $formattedValue,
                'AED',
            ];
        }

        return [
            'preamble' => 'Parameters:TimeZone=Asia/Dubai',
            'timezone' => 'Asia/Dubai',
            'conversion_name' => $resolvedName,
            'headers' => $headers,
            'rows' => $rows,
            'exported_count' => count($rows),
            'total_value_aed' => round($totalValueAed, 2),
            'raw_records_scanned' => $rawScanned,
            'duplicates_merged' => $duplicatesMerged,
            'excluded_count' => $excludedCount,
        ];
    }

    /**
     * Render Google Ads Offline Click Conversions (or Conversion Adjustments) CSV string:
     * UTF-8 WITHOUT BOM, line 1 `Parameters:TimeZone=Asia/Dubai`, line 2 official header, followed by rows.
     *
     * @param  array<string, mixed>  $dataset
     */
    public function renderOfflineConversionsCsv(array $dataset): string
    {
        $preamble = (string) ($dataset['preamble'] ?? 'Parameters:TimeZone=Asia/Dubai');
        $headers = is_array($dataset['headers'] ?? null) && ! empty($dataset['headers'])
            ? array_values($dataset['headers'])
            : ['Google Click ID', 'Conversion Name', 'Conversion Time', 'Conversion Value', 'Conversion Currency'];
        $rows = is_array($dataset['rows'] ?? null) ? $dataset['rows'] : [];

        $lines = [
            $preamble,
            $this->encodeRfc4180CsvLine($headers),
        ];

        foreach ($rows as $row) {
            if (is_array($row)) {
                $lines[] = $this->encodeRfc4180CsvLine($row);
            }
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * Build Google Ads Conversion Adjustments (Cancellation / No-Show Retractions) dataset.
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *   preamble: string,
     *   timezone: string,
     *   conversion_name: string,
     *   headers: list<string>,
     *   rows: list<list<string>>,
     *   exported_count: int,
     *   raw_records_scanned: int,
     *   duplicates_merged: int,
     *   excluded_count: int
     * }
     */
    public function buildOfflineRetractionsDataset(
        array $filters = [],
        string $conversionName = self::DEFAULT_OCI_CONVERSION_NAME
    ): array {
        $normalizedFilters = $this->normalizeFilters($filters);
        $resolvedName = trim(ltrim($conversionName, "=+@\t\r"));
        if ($resolvedName === '') {
            $resolvedName = self::DEFAULT_OCI_CONVERSION_NAME;
        }

        $headers = [
            'Google Click ID',
            'Conversion Name',
            'Adjustment Time',
            'Adjustment Type',
        ];

        if (! SchemaCache::hasTable('bookings') || ! SchemaCache::hasColumn('bookings', 'gclid')) {
            return [
                'preamble' => 'Parameters:TimeZone=Asia/Dubai',
                'timezone' => 'Asia/Dubai',
                'conversion_name' => $resolvedName,
                'headers' => $headers,
                'rows' => [],
                'exported_count' => 0,
                'raw_records_scanned' => 0,
                'duplicates_merged' => 0,
                'excluded_count' => 0,
            ];
        }

        $excludeTestAndInternal = (bool) $normalizedFilters['exclude_test_and_internal'];
        $ipSecurity = null;
        if ($excludeTestAndInternal) {
            try {
                $ipSecurity = app(IpSecurityService::class);
            } catch (\Throwable $e) {
                Log::debug('GoogleAdsCustomerMatchService Retractions IpSecurityService load skipped', ['error' => $e->getMessage()]);
            }
        }

        $hasPickupStatus = SchemaCache::hasColumn('bookings', 'pickup_status');

        $query = Booking::query()
            ->whereNotNull('gclid')
            ->where('gclid', '!=', '')
            ->where(function ($q) use ($hasPickupStatus): void {
                $q->where('status', 'cancelled');
                if ($hasPickupStatus) {
                    $q->orWhere('pickup_status', 'no_show');
                }
            });

        if ($normalizedFilters['from_date'] !== null) {
            $query->whereDate('created_at', '>=', $normalizedFilters['from_date']);
        }
        if ($normalizedFilters['to_date'] !== null) {
            $query->whereDate('created_at', '<=', $normalizedFilters['to_date']);
        }
        if ($normalizedFilters['tour_id'] !== null) {
            $query->where('tour_id', $normalizedFilters['tour_id']);
        }

        $bookings = $query->orderBy('updated_at')->orderBy('id')->get();
        $rawScanned = $bookings->count();

        $rows = [];
        $seenKeys = [];
        $duplicatesMerged = 0;
        $excludedCount = 0;

        foreach ($bookings as $booking) {
            $gclid = trim(ltrim((string) $booking->gclid, "=+@\t\r"));
            if ($gclid === '' || in_array(strtolower($gclid), ['n/a', 'null', 'none', 'not available'], true)) {
                $excludedCount++;

                continue;
            }

            if ($excludeTestAndInternal) {
                $ip = trim((string) ($booking->ip_address ?? ''));
                if ($ip !== '' && $ipSecurity !== null && ($ipSecurity->isIpIgnoredFromAnalytics($ip) || $ipSecurity->isIpBlocked($ip))) {
                    $excludedCount++;

                    continue;
                }

                if ($this->isSyntheticQaRecord([
                    'raw_name' => (string) ($booking->name ?? ''),
                    'raw_email' => (string) ($booking->email ?? ''),
                ]) || in_array(trim((string) ($booking->phone ?? '')), self::SYNTHETIC_TEST_PHONES, true)) {
                    $excludedCount++;

                    continue;
                }
            }

            $refKey = strtoupper(trim((string) ($booking->reference ?: 'BK-'.$booking->id)));
            $dedupeKey = $gclid.'|'.$refKey;
            if (isset($seenKeys[$dedupeKey])) {
                $duplicatesMerged++;

                continue;
            }
            $seenKeys[$dedupeKey] = true;

            $createdDubai = ($booking->created_at ? Carbon::parse($booking->created_at) : Carbon::now()->subMinute())
                ->timezone('Asia/Dubai');
            $updatedDubai = ($booking->updated_at ? Carbon::parse($booking->updated_at) : $createdDubai->copy()->addMinute())
                ->timezone('Asia/Dubai');

            // Google Ads requires Adjustment Time to be strictly after original Conversion Time
            if ($updatedDubai->format('Y-m-d H:i:s') <= $createdDubai->format('Y-m-d H:i:s')) {
                $updatedDubai = $createdDubai->copy()->addMinute();
            }

            $rows[] = [
                $gclid,
                $resolvedName,
                $updatedDubai->format('Y-m-d H:i:s'),
                'RETRACTION',
            ];
        }

        return [
            'preamble' => 'Parameters:TimeZone=Asia/Dubai',
            'timezone' => 'Asia/Dubai',
            'conversion_name' => $resolvedName,
            'headers' => $headers,
            'rows' => $rows,
            'exported_count' => count($rows),
            'raw_records_scanned' => $rawScanned,
            'duplicates_merged' => $duplicatesMerged,
            'excluded_count' => $excludedCount,
        ];
    }

    /**
     * Render Google Ads Conversion Adjustments (Retractions) CSV without UTF-8 BOM.
     *
     * @param  array<string, mixed>  $dataset
     */
    public function renderOfflineRetractionsCsv(array $dataset): string
    {
        if (empty($dataset['headers'])) {
            $dataset['headers'] = ['Google Click ID', 'Conversion Name', 'Adjustment Time', 'Adjustment Type'];
        }

        return $this->renderOfflineConversionsCsv($dataset);
    }

    /**
     * Build Meta (Facebook / Instagram) Custom Audience Multi-Key CSV dataset from deduplicated Customer Match contacts.
     *
     * Official Meta Custom Audience headers: `['email', 'phone', 'fn', 'ln', 'country', 'value']`.
     * Per Meta's hashing spec, in `sha256` mode `country` is lowercased 2-letter ISO hashed while `value` stays plain numeric.
     *
     * @param  list<array<string, mixed>>  $contacts
     * @return array{
     *   headers: list<string>,
     *   rows: list<list<string>>,
     *   exported_count: int,
     *   email_count: int,
     *   phone_count: int,
     *   both_count: int
     * }
     */
    public function buildMetaCustomAudienceDataset(array $contacts, string $format = 'plain'): array
    {
        $format = in_array($format, self::VALID_FORMATS, true) ? $format : 'plain';
        $hashed = in_array($format, ['sha256', 'sha256_base64'], true);
        $headers = self::META_AUDIENCE_HEADERS;

        $rows = [];
        $emailCount = 0;
        $phoneCount = 0;
        $bothCount = 0;

        foreach ($contacts as $c) {
            $plainEmail = trim((string) ($c['email'] ?? ''));
            $plainPhone = trim((string) ($c['phone'] ?? ''));
            $plainFirst = trim((string) ($c['first_name'] ?? ''));
            $plainLast = trim((string) ($c['last_name'] ?? ''));
            $plainCountry = strtoupper(trim((string) ($c['country'] ?? '')));

            if ($plainEmail === '' && $plainPhone === '') {
                continue;
            }

            if ($hashed) {
                $emailVal = $plainEmail !== ''
                    ? (string) ($c['email_sha256'] ?? hash('sha256', mb_strtolower($plainEmail, 'UTF-8')))
                    : '';
                $phoneVal = $plainPhone !== ''
                    ? (string) ($c['phone_sha256'] ?? hash('sha256', $plainPhone))
                    : '';
                $fnVal = $plainFirst !== ''
                    ? (string) ($c['first_name_sha256'] ?? hash('sha256', mb_strtolower($plainFirst, 'UTF-8')))
                    : '';
                $lnVal = $plainLast !== ''
                    ? (string) ($c['last_name_sha256'] ?? hash('sha256', mb_strtolower($plainLast, 'UTF-8')))
                    : '';
                $countryVal = $plainCountry !== ''
                    ? hash('sha256', strtolower($plainCountry))
                    : '';
            } else {
                $emailVal = $plainEmail;
                $phoneVal = $plainPhone;
                $fnVal = $plainFirst;
                $lnVal = $plainLast;
                $countryVal = $plainCountry;
            }

            $valueVal = number_format(max(0.0, (float) ($c['total_booking_value'] ?? 0)), 2, '.', '');

            $rows[] = [$emailVal, $phoneVal, $fnVal, $lnVal, $countryVal, $valueVal];

            if ($emailVal !== '') {
                $emailCount++;
            }
            if ($phoneVal !== '') {
                $phoneCount++;
            }
            if ($emailVal !== '' && $phoneVal !== '') {
                $bothCount++;
            }
        }

        return [
            'headers' => $headers,
            'rows' => $rows,
            'exported_count' => count($rows),
            'email_count' => $emailCount,
            'phone_count' => $phoneCount,
            'both_count' => $bothCount,
        ];
    }

    /**
     * Encode a single RFC 4180 CSV line without unnecessary quotes on plain headers/fields.
     *
     * @param  array<int|string, mixed>  $fields
     */
    protected function encodeRfc4180CsvLine(array $fields): string
    {
        $encoded = [];
        foreach ($fields as $field) {
            $str = (string) ($field ?? '');
            if (str_contains($str, ',') || str_contains($str, '"') || str_contains($str, "\n") || str_contains($str, "\r")) {
                $encoded[] = '"'.str_replace('"', '""', $str).'"';
            } else {
                $encoded[] = $str;
            }
        }

        return implode(',', $encoded);
    }

    /**
     * Record export audit row in `customer_match_exports`.
     *
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $stats
     * @param  array<string, mixed>  $csvData
     */
    public function recordExport(
        ?int $userId,
        ?string $userName,
        string $format,
        string $template,
        array $filters,
        array $stats,
        array $csvData,
        string $filename
    ): ?CustomerMatchExport {
        if (! SchemaCache::hasTable('customer_match_exports')) {
            return null;
        }

        try {
            return CustomerMatchExport::create([
                'exported_by' => $userId,
                'exported_by_name' => $userName ?: 'Administrator',
                'export_format' => $format,
                'column_template' => $template,
                'filters_json' => $filters,
                'raw_records_scanned' => (int) ($stats['raw_records_scanned'] ?? 0),
                'duplicates_merged' => (int) ($stats['duplicates_merged'] ?? 0),
                'excluded_count' => (int) ($stats['excluded_count'] ?? 0),
                'exported_count' => (int) ($csvData['exported_count'] ?? 0),
                'email_count' => (int) ($csvData['email_count'] ?? 0),
                'phone_count' => (int) ($csvData['phone_count'] ?? 0),
                'both_count' => (int) ($csvData['both_count'] ?? 0),
                'filename' => $filename,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('GoogleAdsCustomerMatchService failed recording export history', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Normalize incoming HTTP/UI filter payload into deterministic defaults.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function normalizeFilters(array $filters): array
    {
        $rawSources = $filters['sources'] ?? null;
        if (is_string($rawSources)) {
            $rawSources = array_filter(array_map('trim', explode(',', $rawSources)));
        }
        $sources = is_array($rawSources)
            ? array_values(array_intersect(self::VALID_SOURCES, array_map('strval', $rawSources)))
            : self::DEFAULT_SOURCES;
        if (empty($sources)) {
            $sources = self::DEFAULT_SOURCES;
        }

        $bookingStatuses = $filters['booking_statuses'] ?? [];
        if (is_string($bookingStatuses)) {
            $bookingStatuses = array_filter(array_map('trim', explode(',', $bookingStatuses)));
        }
        $bookingStatuses = is_array($bookingStatuses)
            ? array_values(array_filter(array_map(static fn ($s) => strtolower(trim((string) $s)), $bookingStatuses)))
            : [];

        $whatsappStatuses = $filters['whatsapp_statuses'] ?? [];
        if (is_string($whatsappStatuses)) {
            $whatsappStatuses = array_filter(array_map('trim', explode(',', $whatsappStatuses)));
        }
        $whatsappStatuses = is_array($whatsappStatuses)
            ? array_values(array_filter(array_map(static fn ($s) => strtolower(trim((string) $s)), $whatsappStatuses)))
            : [];

        $identifierMode = (string) ($filters['identifier_mode'] ?? 'any');
        if (! in_array($identifierMode, self::VALID_IDENTIFIER_MODES, true)) {
            $identifierMode = 'any';
        }

        $fromDate = $this->parseDateFilter($filters['from_date'] ?? null);
        $toDate = $this->parseDateFilter($filters['to_date'] ?? null);
        $tourId = isset($filters['tour_id']) && is_numeric($filters['tour_id']) && (int) $filters['tour_id'] > 0
            ? (int) $filters['tour_id']
            : null;

        return [
            'sources' => $sources,
            'booking_statuses' => $bookingStatuses,
            'whatsapp_statuses' => $whatsappStatuses,
            'identifier_mode' => $identifierMode,
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'tour_id' => $tourId,
            'search' => trim((string) ($filters['search'] ?? '')),
            'exclude_test_and_internal' => $this->toBool($filters['exclude_test_and_internal'] ?? true, true),
            'respect_suppressions' => $this->toBool($filters['respect_suppressions'] ?? true, true),
            'exclude_eea' => $this->toBool($filters['exclude_eea'] ?? false, false),
            'only_gclid' => $this->toBool($filters['only_gclid'] ?? false, false),
        ];
    }

    /**
     * Collect raw records across selected CMS tables without mutating any data.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    protected function collectRawRecords(array $filters, ?int $filterTourId, ?string $filterTourNameLower): array
    {
        $sources = $filters['sources'];
        $bookingStatuses = $filters['booking_statuses'];
        $whatsappStatuses = $filters['whatsapp_statuses'];
        $fromDate = $filters['from_date'];
        $toDate = $filters['to_date'];

        $records = [];

        $hasRequestLogs = SchemaCache::hasTable('request_logs');
        $hasReqCity = $hasRequestLogs && SchemaCache::hasColumn('request_logs', 'city');
        $hasReqRegion = $hasRequestLogs && SchemaCache::hasColumn('request_logs', 'region');
        $hasReqIp = $hasRequestLogs && SchemaCache::hasColumn('request_logs', 'client_ip');
        $hasReqTs = $hasRequestLogs && SchemaCache::hasColumn('request_logs', 'request_timestamp');
        $hasReqSessStart = $hasRequestLogs && SchemaCache::hasColumn('request_logs', 'session_start_time');
        $hasReqSessEnd = $hasRequestLogs && SchemaCache::hasColumn('request_logs', 'session_end_time');
        $hasReqFormLoad = $hasRequestLogs && SchemaCache::hasColumn('request_logs', 'form_load_timestamp');
        $hasReqFormSub = $hasRequestLogs && SchemaCache::hasColumn('request_logs', 'form_submit_timestamp');
        $hasReqSessDur = $hasRequestLogs && SchemaCache::hasColumn('request_logs', 'session_duration_seconds');
        $hasReqSessId = $hasRequestLogs && SchemaCache::hasColumn('request_logs', 'session_id');

        $appendRequestLogSelects = static function (array &$select) use (
            $hasRequestLogs,
            $hasReqCity,
            $hasReqRegion,
            $hasReqIp,
            $hasReqTs,
            $hasReqSessStart,
            $hasReqSessEnd,
            $hasReqFormLoad,
            $hasReqFormSub,
            $hasReqSessDur,
            $hasReqSessId
        ): void {
            $select[] = $hasRequestLogs ? 'request_logs.country as req_country' : DB::raw('NULL as req_country');
            $select[] = $hasReqCity ? 'request_logs.city as req_city' : DB::raw('NULL as req_city');
            $select[] = $hasReqRegion ? 'request_logs.region as req_region' : DB::raw('NULL as req_region');
            $select[] = $hasReqIp ? 'request_logs.client_ip as req_ip' : DB::raw('NULL as req_ip');
            $select[] = $hasReqTs ? 'request_logs.request_timestamp as req_ts' : DB::raw('NULL as req_ts');
            $select[] = $hasReqSessStart ? 'request_logs.session_start_time as req_sess_start' : DB::raw('NULL as req_sess_start');
            $select[] = $hasReqSessEnd ? 'request_logs.session_end_time as req_sess_end' : DB::raw('NULL as req_sess_end');
            $select[] = $hasReqFormLoad ? 'request_logs.form_load_timestamp as req_form_load' : DB::raw('NULL as req_form_load');
            $select[] = $hasReqFormSub ? 'request_logs.form_submit_timestamp as req_form_sub' : DB::raw('NULL as req_form_sub');
            $select[] = $hasReqSessDur ? 'request_logs.session_duration_seconds as req_sess_dur' : DB::raw('0 as req_sess_dur');
            $select[] = $hasReqSessId ? 'request_logs.session_id as req_session_id' : DB::raw('NULL as req_session_id');
        };

        $extractReqTimestamps = static fn (object $row): array => array_values(array_filter([
            (string) ($row->req_sess_start ?? ''),
            (string) ($row->req_form_load ?? ''),
            (string) ($row->req_form_sub ?? ''),
            (string) ($row->req_ts ?? ''),
            (string) ($row->req_sess_end ?? ''),
        ], static fn (string $v): bool => trim($v) !== ''));

        // 1. Bookings + Incomplete Bookings (Drafts) + Optional Tax Invoice Contact Backfill
        $wantBookings = in_array('booking', $sources, true);
        $wantDrafts = in_array('incomplete_booking', $sources, true);
        if (($wantBookings || $wantDrafts) && SchemaCache::hasTable('bookings')) {
            $hasDeletedAt = SchemaCache::hasColumn('bookings', 'deleted_at');
            $hasGclid = SchemaCache::hasColumn('bookings', 'gclid');
            $hasIpLocation = SchemaCache::hasColumn('bookings', 'ip_location');
            $hasIpAddress = SchemaCache::hasColumn('bookings', 'ip_address');
            $hasIsVerified = SchemaCache::hasColumn('bookings', 'is_verified');

            $taxInvoiceByBookingId = [];
            if (SchemaCache::hasTable('tax_invoices')) {
                try {
                    foreach (DB::table('tax_invoices')->get(['booking_id', 'customer_name', 'customer_email', 'customer_phone']) as $inv) {
                        if (! empty($inv->booking_id)) {
                            $taxInvoiceByBookingId[(int) $inv->booking_id] = $inv;
                        }
                    }
                } catch (\Throwable) {
                }
            }

            $query = DB::table('bookings');
            if ($hasRequestLogs) {
                $query->leftJoin('request_logs', 'bookings.request_log_id', '=', 'request_logs.id');
            }
            if ($hasDeletedAt) {
                $query->whereNull('bookings.deleted_at');
            }

            if ($wantBookings && ! $wantDrafts) {
                $query->where('bookings.status', '!=', 'draft');
            } elseif (! $wantBookings && $wantDrafts) {
                $query->where('bookings.status', 'draft');
            }

            if (! empty($bookingStatuses)) {
                $query->whereIn(DB::raw('LOWER(bookings.status)'), $bookingStatuses);
            }
            if ($fromDate !== null) {
                $query->whereDate('bookings.created_at', '>=', $fromDate);
            }
            if ($toDate !== null) {
                $query->whereDate('bookings.created_at', '<=', $toDate);
            }
            if ($filterTourId !== null) {
                $query->where('bookings.tour_id', $filterTourId);
            }

            $select = [
                'bookings.id',
                'bookings.reference',
                'bookings.name',
                'bookings.email',
                'bookings.phone',
                'bookings.status',
                'bookings.total',
                'bookings.created_at',
            ];
            $select[] = $hasIpLocation ? 'bookings.ip_location' : DB::raw('NULL as ip_location');
            $select[] = $hasIpAddress ? 'bookings.ip_address' : DB::raw('NULL as ip_address');
            $select[] = $hasGclid ? 'bookings.gclid' : DB::raw('NULL as gclid');
            $select[] = $hasIsVerified ? 'bookings.is_verified' : DB::raw('0 as is_verified');
            $appendRequestLogSelects($select);

            foreach ($query->orderByDesc('bookings.created_at')->get($select) as $row) {
                $st = strtolower(trim((string) ($row->status ?? 'pending')));
                $bookingId = (int) $row->id;
                $inv = $taxInvoiceByBookingId[$bookingId] ?? null;

                $rawName = trim((string) ($row->name ?? ''));
                if (($rawName === '' || in_array(mb_strtolower($rawName, 'UTF-8'), self::PLACEHOLDER_NAMES, true)) && $inv !== null) {
                    $rawName = trim((string) ($inv->customer_name ?? '')) ?: $rawName;
                }

                $rawEmail = trim((string) ($row->email ?? ''));
                if (($rawEmail === '' || str_ends_with(strtolower($rawEmail), '@guest.local')) && $inv !== null && trim((string) ($inv->customer_email ?? '')) !== '') {
                    $rawEmail = trim((string) $inv->customer_email);
                }

                $rawPhone = trim((string) ($row->phone ?? ''));
                if (($rawPhone === '' || strcasecmp($rawPhone, 'n/a') === 0) && $inv !== null && trim((string) ($inv->customer_phone ?? '')) !== '') {
                    $rawPhone = trim((string) $inv->customer_phone);
                }

                $primaryIp = trim((string) ($row->ip_address ?? '')) ?: trim((string) ($row->req_ip ?? ''));

                $records[] = [
                    'source' => $st === 'draft' ? 'incomplete_booking' : 'booking',
                    'source_id' => $bookingId,
                    'converted_booking_id' => null,
                    'reference' => (string) ($row->reference ?? 'BK-'.$row->id),
                    'status' => $st,
                    'raw_name' => $rawName,
                    'raw_first_name' => null,
                    'raw_last_name' => null,
                    'raw_email' => $rawEmail,
                    'raw_phone' => $rawPhone,
                    'raw_country' => (string) ($row->req_country ?? ''),
                    'raw_city' => (string) ($row->req_city ?? ''),
                    'raw_region' => (string) ($row->req_region ?? ''),
                    'raw_ip_location' => (string) ($row->ip_location ?? ''),
                    'raw_zip' => null,
                    'ip_address' => $primaryIp,
                    'record_ip' => trim((string) ($row->ip_address ?? '')),
                    'req_ip' => trim((string) ($row->req_ip ?? '')),
                    'req_timestamps' => $extractReqTimestamps($row),
                    'req_ts' => trim((string) ($row->req_ts ?? '')),
                    'req_session_duration' => (int) ($row->req_sess_dur ?? 0),
                    'session_duration_seconds' => 0,
                    'session_id' => trim((string) ($row->req_session_id ?? '')),
                    'gclid' => (string) ($row->gclid ?? ''),
                    'booking_value' => $st === 'draft' ? 0.0 : (float) ($row->total ?? 0.0),
                    'is_verified' => (bool) ($row->is_verified ?? false),
                    'created_at' => (string) ($row->created_at ?? ''),
                    'subscribed_at' => '',
                ];
            }
        }

        // 2. WhatsApp Leads (All Statuses + CRM Converted Booking Linkage)
        if (in_array('whatsapp_lead', $sources, true) && SchemaCache::hasTable('whatsapp_inquiries')) {
            $hasEmail = SchemaCache::hasColumn('whatsapp_inquiries', 'email');
            $hasCountry = SchemaCache::hasColumn('whatsapp_inquiries', 'country');
            $hasCity = SchemaCache::hasColumn('whatsapp_inquiries', 'city');
            $hasRegion = SchemaCache::hasColumn('whatsapp_inquiries', 'region');
            $hasClientIp = SchemaCache::hasColumn('whatsapp_inquiries', 'client_ip');
            $hasStatus = SchemaCache::hasColumn('whatsapp_inquiries', 'status');
            $hasGclid = SchemaCache::hasColumn('whatsapp_inquiries', 'gclid');
            $hasRefCode = SchemaCache::hasColumn('whatsapp_inquiries', 'ref_code');
            $hasConvertedBookingId = SchemaCache::hasColumn('whatsapp_inquiries', 'converted_booking_id');
            $hasWaSessDur = SchemaCache::hasColumn('whatsapp_inquiries', 'session_duration_seconds');

            $query = DB::table('whatsapp_inquiries');
            if ($hasRequestLogs) {
                $query->leftJoin('request_logs', 'whatsapp_inquiries.request_log_id', '=', 'request_logs.id');
            }
            if (! empty($whatsappStatuses) && $hasStatus) {
                $query->whereIn(DB::raw("LOWER(COALESCE(NULLIF(whatsapp_inquiries.status, ''), 'new'))"), $whatsappStatuses);
            }
            if ($fromDate !== null) {
                $query->whereDate('whatsapp_inquiries.created_at', '>=', $fromDate);
            }
            if ($toDate !== null) {
                $query->whereDate('whatsapp_inquiries.created_at', '<=', $toDate);
            }
            if ($filterTourNameLower !== null) {
                $query->whereRaw('LOWER(whatsapp_inquiries.tour_name) LIKE ?', ['%'.$filterTourNameLower.'%']);
            }

            $select = [
                'whatsapp_inquiries.id',
                'whatsapp_inquiries.name',
                'whatsapp_inquiries.phone',
                'whatsapp_inquiries.created_at',
            ];
            $select[] = $hasRefCode ? 'whatsapp_inquiries.ref_code' : DB::raw('NULL as ref_code');
            $select[] = $hasEmail ? 'whatsapp_inquiries.email' : DB::raw('NULL as email');
            $select[] = $hasCountry ? 'whatsapp_inquiries.country as wa_country' : DB::raw('NULL as wa_country');
            $select[] = $hasCity ? 'whatsapp_inquiries.city as wa_city' : DB::raw('NULL as wa_city');
            $select[] = $hasRegion ? 'whatsapp_inquiries.region as wa_region' : DB::raw('NULL as wa_region');
            $select[] = $hasClientIp ? 'whatsapp_inquiries.client_ip as wa_ip' : DB::raw('NULL as wa_ip');
            $select[] = $hasStatus ? 'whatsapp_inquiries.status' : DB::raw("'new' as status");
            $select[] = $hasGclid ? 'whatsapp_inquiries.gclid' : DB::raw('NULL as gclid');
            $select[] = $hasConvertedBookingId ? 'whatsapp_inquiries.converted_booking_id' : DB::raw('NULL as converted_booking_id');
            $select[] = $hasWaSessDur ? 'whatsapp_inquiries.session_duration_seconds as wa_sess_dur' : DB::raw('0 as wa_sess_dur');
            $appendRequestLogSelects($select);

            foreach ($query->orderByDesc('whatsapp_inquiries.created_at')->get($select) as $row) {
                $st = strtolower(trim((string) ($row->status ?? 'new'))) ?: 'new';
                $countryVal = trim((string) ($row->wa_country ?? ''));
                if ($countryVal === '' || strcasecmp($countryVal, 'Unknown') === 0 || strcasecmp($countryVal, 'Not Available') === 0) {
                    $countryVal = (string) ($row->req_country ?? '');
                }
                $cityVal = trim((string) ($row->wa_city ?? ''));
                if ($cityVal === '' || strcasecmp($cityVal, 'Unknown') === 0 || strcasecmp($cityVal, 'Not Available') === 0) {
                    $cityVal = (string) ($row->req_city ?? '');
                }
                $regionVal = trim((string) ($row->wa_region ?? ''));
                if ($regionVal === '' || strcasecmp($regionVal, 'Unknown') === 0 || strcasecmp($regionVal, 'Not Available') === 0) {
                    $regionVal = (string) ($row->req_region ?? '');
                }
                $ipVal = trim((string) ($row->wa_ip ?? '')) ?: trim((string) ($row->req_ip ?? ''));

                $records[] = [
                    'source' => 'whatsapp_lead',
                    'source_id' => (int) $row->id,
                    'converted_booking_id' => ! empty($row->converted_booking_id) ? (int) $row->converted_booking_id : null,
                    'reference' => (string) ($row->ref_code ?: 'WA-'.$row->id),
                    'status' => $st,
                    'raw_name' => (string) ($row->name ?? ''),
                    'raw_first_name' => null,
                    'raw_last_name' => null,
                    'raw_email' => (string) ($row->email ?? ''),
                    'raw_phone' => (string) ($row->phone ?? ''),
                    'raw_country' => $countryVal,
                    'raw_city' => $cityVal,
                    'raw_region' => $regionVal,
                    'raw_ip_location' => '',
                    'raw_zip' => null,
                    'ip_address' => $ipVal,
                    'record_ip' => trim((string) ($row->wa_ip ?? '')),
                    'req_ip' => trim((string) ($row->req_ip ?? '')),
                    'req_timestamps' => $extractReqTimestamps($row),
                    'req_ts' => trim((string) ($row->req_ts ?? '')),
                    'req_session_duration' => (int) ($row->req_sess_dur ?? 0),
                    'session_duration_seconds' => (int) ($row->wa_sess_dur ?? 0),
                    'session_id' => trim((string) ($row->req_session_id ?? '')),
                    'gclid' => (string) ($row->gclid ?? ''),
                    'booking_value' => 0.0,
                    'is_verified' => false,
                    'created_at' => (string) ($row->created_at ?? ''),
                    'subscribed_at' => '',
                ];
            }
        }

        // 3. Optional Clean Contact Inquiries (Non-Spam)
        if (in_array('contact_inquiry', $sources, true) && SchemaCache::hasTable('contacts')) {
            $hasIsSpam = SchemaCache::hasColumn('contacts', 'is_spam');
            $hasDeletedAt = SchemaCache::hasColumn('contacts', 'deleted_at');
            $hasGclid = SchemaCache::hasColumn('contacts', 'gclid');

            $query = DB::table('contacts');
            if ($hasRequestLogs) {
                $query->leftJoin('request_logs', 'contacts.request_log_id', '=', 'request_logs.id');
            }
            if ($hasDeletedAt) {
                $query->whereNull('contacts.deleted_at');
            }
            if ($hasIsSpam) {
                $query->where(function ($q) {
                    $q->where('contacts.is_spam', false)->orWhereNull('contacts.is_spam');
                });
            }
            $query->where('contacts.status', '!=', 'spam');

            if ($fromDate !== null) {
                $query->whereDate('contacts.created_at', '>=', $fromDate);
            }
            if ($toDate !== null) {
                $query->whereDate('contacts.created_at', '<=', $toDate);
            }

            $select = [
                'contacts.id',
                'contacts.name',
                'contacts.email',
                'contacts.phone',
                'contacts.status',
                'contacts.ip_address',
                'contacts.is_verified',
                'contacts.created_at',
            ];
            $select[] = $hasGclid ? 'contacts.gclid' : DB::raw('NULL as gclid');
            $appendRequestLogSelects($select);

            foreach ($query->orderByDesc('contacts.created_at')->get($select) as $row) {
                $primaryIp = trim((string) ($row->ip_address ?? '')) ?: trim((string) ($row->req_ip ?? ''));

                $records[] = [
                    'source' => 'contact_inquiry',
                    'source_id' => (int) $row->id,
                    'reference' => 'INQ-'.$row->id,
                    'status' => strtolower(trim((string) ($row->status ?? 'new'))) ?: 'new',
                    'raw_name' => (string) ($row->name ?? ''),
                    'raw_first_name' => null,
                    'raw_last_name' => null,
                    'raw_email' => (string) ($row->email ?? ''),
                    'raw_phone' => (string) ($row->phone ?? ''),
                    'raw_country' => (string) ($row->req_country ?? ''),
                    'raw_city' => (string) ($row->req_city ?? ''),
                    'raw_region' => (string) ($row->req_region ?? ''),
                    'raw_ip_location' => '',
                    'raw_zip' => null,
                    'ip_address' => $primaryIp,
                    'record_ip' => trim((string) ($row->ip_address ?? '')),
                    'req_ip' => trim((string) ($row->req_ip ?? '')),
                    'req_timestamps' => $extractReqTimestamps($row),
                    'req_ts' => trim((string) ($row->req_ts ?? '')),
                    'req_session_duration' => (int) ($row->req_sess_dur ?? 0),
                    'session_duration_seconds' => 0,
                    'session_id' => trim((string) ($row->req_session_id ?? '')),
                    'gclid' => (string) ($row->gclid ?? ''),
                    'booking_value' => 0.0,
                    'is_verified' => (bool) ($row->is_verified ?? false),
                    'created_at' => (string) ($row->created_at ?? ''),
                    'subscribed_at' => '',
                ];
            }
        }

        // 4. Optional Active Newsletter Subscribers
        if (in_array('subscriber', $sources, true) && SchemaCache::hasTable('subscribers')) {
            $query = Subscriber::query()->where('status', 'subscribed');
            if ($fromDate !== null) {
                $query->whereDate('created_at', '>=', $fromDate);
            }
            if ($toDate !== null) {
                $query->whereDate('created_at', '<=', $toDate);
            }

            foreach ($query->orderByDesc('created_at')->get() as $sub) {
                $subIp = trim((string) ($sub->ip_address ?? ''));

                $records[] = [
                    'source' => 'subscriber',
                    'source_id' => (int) $sub->id,
                    'reference' => 'SUB-'.$sub->id,
                    'status' => 'subscribed',
                    'raw_name' => '',
                    'raw_first_name' => $sub->first_name,
                    'raw_last_name' => $sub->last_name,
                    'raw_email' => (string) ($sub->email ?? ''),
                    'raw_phone' => (string) ($sub->phone ?? ''),
                    'raw_country' => (string) ($sub->country ?? ''),
                    'raw_ip_location' => '',
                    'raw_zip' => null,
                    'ip_address' => $subIp,
                    'record_ip' => $subIp,
                    'req_ip' => '',
                    'req_timestamps' => [],
                    'req_ts' => '',
                    'req_session_duration' => 0,
                    'session_duration_seconds' => 0,
                    'session_id' => '',
                    'gclid' => '',
                    'booking_value' => 0.0,
                    'is_verified' => true,
                    'created_at' => $sub->created_at ? $sub->created_at->toDateTimeString() : '',
                    'subscribed_at' => $sub->subscribed_at ? $sub->subscribed_at->toDateTimeString() : '',
                ];
            }
        }

        return $this->enrichRecordsWithSessionRecordings($records);
    }

    /**
     * Bulk-enrich raw records with matched `visitor_session_recordings` interaction windows (`started_at`, `last_event_at`)
     * via `session_id` or `gclid` in chunked queries (zero N+1 queries, SQLite 999-param safe).
     *
     * @param  list<array<string, mixed>>  $records
     * @return list<array<string, mixed>>
     */
    protected function enrichRecordsWithSessionRecordings(array $records): array
    {
        if ($records === [] || ! SchemaCache::hasTable('visitor_session_recordings')) {
            return $records;
        }

        $hasSessionId = SchemaCache::hasColumn('visitor_session_recordings', 'session_id');
        $hasGclid = SchemaCache::hasColumn('visitor_session_recordings', 'gclid');
        $hasClientIp = SchemaCache::hasColumn('visitor_session_recordings', 'client_ip');
        $hasStartedAt = SchemaCache::hasColumn('visitor_session_recordings', 'started_at');
        $hasLastEventAt = SchemaCache::hasColumn('visitor_session_recordings', 'last_event_at');
        $hasDuration = SchemaCache::hasColumn('visitor_session_recordings', 'duration_seconds');

        if (! $hasClientIp || (! $hasSessionId && ! $hasGclid)) {
            return $records;
        }

        $sessionIds = [];
        $gclids = [];
        foreach ($records as $r) {
            $sid = trim((string) ($r['session_id'] ?? ''));
            if ($sid !== '') {
                $sessionIds[$sid] = true;
            }
            $gc = trim((string) ($r['gclid'] ?? ''));
            if ($gc !== '' && ! in_array(strtolower($gc), ['n/a', 'null', 'none', 'not available'], true)) {
                $gclids[$gc] = true;
            }
        }

        if ($sessionIds === [] && $gclids === []) {
            return $records;
        }

        $bySessionId = [];
        $byGclid = [];

        $select = ['client_ip', 'created_at'];
        $select[] = $hasSessionId ? 'session_id' : DB::raw('NULL as session_id');
        $select[] = $hasGclid ? 'gclid' : DB::raw('NULL as gclid');
        $select[] = $hasStartedAt ? 'started_at' : DB::raw('NULL as started_at');
        $select[] = $hasLastEventAt ? 'last_event_at' : DB::raw('NULL as last_event_at');
        $select[] = $hasDuration ? 'duration_seconds' : DB::raw('0 as duration_seconds');

        try {
            if ($hasSessionId && $sessionIds !== []) {
                foreach (array_chunk(array_keys($sessionIds), 400) as $chunk) {
                    foreach (DB::table('visitor_session_recordings')->whereIn('session_id', $chunk)->get($select) as $rec) {
                        $sid = trim((string) ($rec->session_id ?? ''));
                        if ($sid !== '') {
                            $bySessionId[$sid][] = $rec;
                        }
                    }
                }
            }

            if ($hasGclid && $gclids !== []) {
                foreach (array_chunk(array_keys($gclids), 400) as $chunk) {
                    foreach (DB::table('visitor_session_recordings')->whereIn('gclid', $chunk)->get($select) as $rec) {
                        $gc = trim((string) ($rec->gclid ?? ''));
                        if ($gc !== '') {
                            $byGclid[$gc][] = $rec;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::debug('GoogleAdsCustomerMatchService session recording enrichment skipped', ['error' => $e->getMessage()]);

            return $records;
        }

        foreach ($records as &$r) {
            $matched = [];
            $sid = trim((string) ($r['session_id'] ?? ''));
            if ($sid !== '' && isset($bySessionId[$sid])) {
                foreach ($bySessionId[$sid] as $rec) {
                    $matched[] = $rec;
                }
            }
            $gc = trim((string) ($r['gclid'] ?? ''));
            if ($gc !== '' && isset($byGclid[$gc])) {
                foreach ($byGclid[$gc] as $rec) {
                    $matched[] = $rec;
                }
            }
            if ($matched !== []) {
                $r['session_recordings'] = $matched;
                if (trim((string) ($r['ip_address'] ?? '')) === '') {
                    foreach ($matched as $rec) {
                        $recIp = trim((string) ($rec->client_ip ?? ''));
                        if ($recIp !== '') {
                            $r['ip_address'] = $recIp;
                            break;
                        }
                    }
                }
            }
        }
        unset($r);

        return $records;
    }

    /**
     * Resolve the record's validated public IP address and its exact observed `[first_at, last_at]` UTC RFC 3339 window.
     *
     * Never emits timestamps without a valid public IP, and never mixes timestamps captured from a different IP.
     *
     * @param  array<string, mixed>  $raw
     * @return array{0: ?string, 1: ?string, 2: ?string}
     */
    protected function resolveRecordIpObservation(array $raw): array
    {
        $recordIp = $this->normalizePublicIp(isset($raw['record_ip']) ? (string) $raw['record_ip'] : null);
        $reqIp = $this->normalizePublicIp(isset($raw['req_ip']) ? (string) $raw['req_ip'] : null);
        $fallbackIp = $this->normalizePublicIp(isset($raw['ip_address']) ? (string) $raw['ip_address'] : null);

        $publicIp = $recordIp ?? $reqIp ?? $fallbackIp;

        if ($publicIp === null && ! empty($raw['session_recordings']) && is_array($raw['session_recordings'])) {
            foreach ($raw['session_recordings'] as $rec) {
                $candidate = $this->normalizePublicIp((string) ($rec->client_ip ?? ''));
                if ($candidate !== null) {
                    $publicIp = $candidate;
                    break;
                }
            }
        }

        if ($publicIp === null) {
            return [null, null, null];
        }

        $nowUtc = Carbon::now('UTC');
        $candidates = [];

        $pushCandidate = function (mixed $ts) use (&$candidates, $nowUtc): ?string {
            $iso = $this->normalizeInteractionTimestamp($ts, $nowUtc);
            if ($iso !== null) {
                $candidates[$iso] = true;
            }

            return $iso;
        };

        // 1. Direct record creation / subscription timestamp (when record IP is empty or matches $publicIp)
        if ($recordIp === null || $recordIp === $publicIp) {
            $createdIso = $pushCandidate($raw['created_at'] ?? null);
            $pushCandidate($raw['subscribed_at'] ?? null);

            $waDuration = (int) ($raw['session_duration_seconds'] ?? 0);
            if ($createdIso !== null && $waDuration > 0) {
                $boundedSeconds = min($waDuration, 86400);
                $pushCandidate(Carbon::parse($createdIso, 'UTC')->subSeconds($boundedSeconds));
            }
        }

        // 2. Linked RequestLog session & form interaction timestamps (strictly when RequestLog IP is empty or matches $publicIp)
        if ($reqIp === null || $reqIp === $publicIp) {
            foreach (($raw['req_timestamps'] ?? []) as $reqTs) {
                $pushCandidate($reqTs);
            }

            $reqDuration = (int) ($raw['req_session_duration'] ?? 0);
            $reqAnchorIso = $this->normalizeInteractionTimestamp($raw['req_ts'] ?? null, $nowUtc);
            if ($reqAnchorIso !== null && $reqDuration > 0) {
                $pushCandidate(Carbon::parse($reqAnchorIso, 'UTC')->subSeconds(min($reqDuration, 86400)));
            }
        }

        // 3. Matched VisitorSessionRecording start & last_event timestamps (strictly when recording IP matches $publicIp)
        if (! empty($raw['session_recordings']) && is_array($raw['session_recordings'])) {
            foreach ($raw['session_recordings'] as $rec) {
                $recPublicIp = $this->normalizePublicIp((string) ($rec->client_ip ?? ''));
                if ($recPublicIp !== $publicIp) {
                    continue;
                }
                $startedIso = $pushCandidate($rec->started_at ?? null);
                $lastEvtIso = $pushCandidate($rec->last_event_at ?? null);
                $recCreatedIso = ($startedIso === null && $lastEvtIso === null)
                    ? $pushCandidate($rec->created_at ?? null)
                    : null;

                $recDur = (int) ($rec->duration_seconds ?? 0);
                $anchor = $lastEvtIso ?? $recCreatedIso;
                if ($anchor !== null && $recDur > 0) {
                    $pushCandidate(Carbon::parse($anchor, 'UTC')->subSeconds(min($recDur, 86400)));
                }
            }
        }

        if ($candidates === []) {
            return [$publicIp, null, null];
        }

        $timestamps = array_keys($candidates);
        sort($timestamps, SORT_STRING);

        return [
            $publicIp,
            $timestamps[0],
            $timestamps[count($timestamps) - 1],
        ];
    }

    /**
     * Transitive Union-Find deduplication across canonical Email and E.164 Phone.
     * Guarantees zero duplicate emails AND zero duplicate phones across the entire Customer Match list.
     *
     * @param  list<array<string, mixed>>  $nodes
     * @return list<array<string, mixed>>
     */
    protected function deduplicateWithUnionFind(array $nodes): array
    {
        $n = count($nodes);
        if ($n === 0) {
            return [];
        }

        $parent = range(0, $n - 1);

        $find = static function (int $x) use (&$parent): int {
            while ($parent[$x] !== $x) {
                $parent[$x] = $parent[$parent[$x]];
                $x = $parent[$x];
            }

            return $x;
        };

        $union = static function (int $a, int $b) use (&$parent, $find): void {
            $ra = $find($a);
            $rb = $find($b);
            if ($ra !== $rb) {
                $parent[$rb] = $ra;
            }
        };

        $emailIndex = [];
        $phoneIndex = [];
        $bookingNodeIndex = [];

        foreach ($nodes as $idx => $node) {
            if (in_array($node['source'], ['booking', 'incomplete_booking'], true) && ! empty($node['source_id'])) {
                $bookingNodeIndex[(int) $node['source_id']] = $idx;
            }
        }

        foreach ($nodes as $idx => $node) {
            if ($node['email'] !== null) {
                $key = $node['email'];
                if (isset($emailIndex[$key])) {
                    $union($emailIndex[$key], $idx);
                } else {
                    $emailIndex[$key] = $idx;
                }
            }
            if ($node['phone'] !== null) {
                $key = $node['phone'];
                if (isset($phoneIndex[$key])) {
                    $union($phoneIndex[$key], $idx);
                } else {
                    $phoneIndex[$key] = $idx;
                }
            }
            if (! empty($node['converted_booking_id'])) {
                $targetBookingId = (int) $node['converted_booking_id'];
                if (isset($bookingNodeIndex[$targetBookingId])) {
                    $union($bookingNodeIndex[$targetBookingId], $idx);
                }
            }
        }

        $groups = [];
        foreach ($nodes as $idx => $node) {
            $root = $find($idx);
            $groups[$root][] = $node;
        }

        $merged = [];
        foreach ($groups as $members) {
            // Sort cluster by highest commercial priority, then most recent timestamp
            usort($members, static function (array $a, array $b): int {
                if ($a['priority'] !== $b['priority']) {
                    return $b['priority'] <=> $a['priority'];
                }

                return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
            });

            $email = null;
            $emailDisplay = null;
            $emailSha = null;
            $phone = null;
            $phoneSha = null;
            $allEmails = [];
            $allPhones = [];
            $firstName = null;
            $lastName = null;
            $firstNameSha = null;
            $lastNameSha = null;
            $country = null;
            $city = null;
            $region = null;
            $zip = null;

            $sources = [];
            $statuses = [];
            $references = [];
            $sourceIds = [];
            $totalValue = 0.0;
            $hasGclid = false;
            $isVerified = false;
            $isSuppressed = false;
            $firstSeen = null;
            $lastSeen = null;
            $ipWindowsByIp = [];

            foreach ($members as $m) {
                if ($m['email'] !== null) {
                    if ($email === null) {
                        $email = $m['email'];
                        $emailDisplay = $m['email_display'];
                        $emailSha = $m['email_sha256'];
                    }
                    if (! isset($allEmails[$m['email']]) && count($allEmails) < 3) {
                        $allEmails[$m['email']] = (string) $m['email_sha256'];
                    }
                }
                if ($m['phone'] !== null) {
                    if ($phone === null) {
                        $phone = $m['phone'];
                        $phoneSha = $m['phone_sha256'];
                    }
                    if (! isset($allPhones[$m['phone']]) && count($allPhones) < 3) {
                        $allPhones[$m['phone']] = (string) $m['phone_sha256'];
                    }
                }

                // Prefer a complete First + Last name over a single token
                $memberHasFull = ($m['first_name'] !== null && $m['last_name'] !== null);
                $currentHasFull = ($firstName !== null && $lastName !== null);
                if (! $currentHasFull && $memberHasFull) {
                    $firstName = $m['first_name'];
                    $lastName = $m['last_name'];
                    $firstNameSha = $m['first_name_sha256'];
                    $lastNameSha = $m['last_name_sha256'];
                } elseif ($firstName === null && $m['first_name'] !== null) {
                    $firstName = $m['first_name'];
                    $firstNameSha = $m['first_name_sha256'];
                    if ($lastName === null && $m['last_name'] !== null) {
                        $lastName = $m['last_name'];
                        $lastNameSha = $m['last_name_sha256'];
                    }
                }

                if ($country === null && $m['country'] !== null) {
                    $country = $m['country'];
                }
                if ($city === null && ! empty($m['city'])) {
                    $city = $m['city'];
                }
                if ($region === null && ! empty($m['region'])) {
                    $region = $m['region'];
                }
                if ($zip === null && $m['zip'] !== null) {
                    $zip = $m['zip'];
                }

                // Aggregate interaction windows strictly per unique public IP address
                $memberIp = $m['public_ip'] ?? null;
                if ($memberIp !== null && $memberIp !== '') {
                    $mFirst = $m['ip_first_at'] ?? null;
                    $mLast = $m['ip_last_at'] ?? null;
                    if (! isset($ipWindowsByIp[$memberIp])) {
                        $ipWindowsByIp[$memberIp] = [
                            'ip' => $memberIp,
                            'first_at' => $mFirst,
                            'last_at' => $mLast,
                            'best_priority' => (int) ($m['priority'] ?? 0),
                        ];
                    } else {
                        if ($mFirst !== null && ($ipWindowsByIp[$memberIp]['first_at'] === null || strcmp($mFirst, $ipWindowsByIp[$memberIp]['first_at']) < 0)) {
                            $ipWindowsByIp[$memberIp]['first_at'] = $mFirst;
                        }
                        if ($mLast !== null && ($ipWindowsByIp[$memberIp]['last_at'] === null || strcmp($mLast, $ipWindowsByIp[$memberIp]['last_at']) > 0)) {
                            $ipWindowsByIp[$memberIp]['last_at'] = $mLast;
                        }
                        $ipWindowsByIp[$memberIp]['best_priority'] = max(
                            $ipWindowsByIp[$memberIp]['best_priority'],
                            (int) ($m['priority'] ?? 0)
                        );
                    }
                }

                $sources[$m['source']] = true;
                if ($m['status'] !== '') {
                    $statuses[$m['status']] = true;
                }
                if ($m['reference'] !== '') {
                    $references[] = $m['reference'];
                }
                $sourceIds[] = $m['source_id'];
                $totalValue += (float) $m['booking_value'];
                if ($m['has_gclid']) {
                    $hasGclid = true;
                }
                if ($m['is_verified']) {
                    $isVerified = true;
                }
                if (! empty($m['is_suppressed'])) {
                    $isSuppressed = true;
                }

                $ts = (string) ($m['created_at'] ?? '');
                if ($ts !== '') {
                    if ($firstSeen === null || strcmp($ts, $firstSeen) < 0) {
                        $firstSeen = $ts;
                    }
                    if ($lastSeen === null || strcmp($ts, $lastSeen) > 0) {
                        $lastSeen = $ts;
                    }
                }
            }

            $emailKeys = array_keys($allEmails);
            $emailHashes = array_values($allEmails);
            $phoneKeys = array_keys($allPhones);
            $phoneHashes = array_values($allPhones);

            // Enforce Google Ads IP matching regional restriction (EEA + UK GB + Switzerland CH)
            $isIpRestricted = $this->isIpMatchingRestrictedCountry($country);
            $ipAddress = null;
            $firstIpTimestamp = null;
            $lastIpTimestamp = null;
            $resolvedIpWindows = [];

            if (! $isIpRestricted && $ipWindowsByIp !== []) {
                $windowList = array_values($ipWindowsByIp);
                usort($windowList, static function (array $a, array $b): int {
                    $cmp = strcmp((string) ($b['last_at'] ?? ''), (string) ($a['last_at'] ?? ''));
                    if ($cmp !== 0) {
                        return $cmp;
                    }

                    return ((int) $b['best_priority']) <=> ((int) $a['best_priority']);
                });

                foreach (array_slice($windowList, 0, 3) as $win) {
                    $wFirst = $win['first_at'];
                    $wLast = $win['last_at'];
                    if ($wFirst !== null && $wLast !== null && strcmp($wFirst, $wLast) > 0) {
                        [$wFirst, $wLast] = [$wLast, $wFirst];
                    } elseif ($wFirst !== null && $wLast === null) {
                        $wLast = $wFirst;
                    } elseif ($wLast !== null && $wFirst === null) {
                        $wFirst = $wLast;
                    }

                    $resolvedIpWindows[] = [
                        'ip_address' => $win['ip'],
                        'first_timestamp' => $wFirst,
                        'last_timestamp' => $wLast,
                    ];
                }

                $ipAddress = $resolvedIpWindows[0]['ip_address'];
                $firstIpTimestamp = $resolvedIpWindows[0]['first_timestamp'];
                $lastIpTimestamp = $resolvedIpWindows[0]['last_timestamp'];
            }

            $matchTier = ($email !== null && $phone !== null)
                ? 'high'
                : ($email !== null ? 'email_only' : 'phone_only');

            $merged[] = [
                'email' => $email,
                'email_display' => $emailDisplay,
                'email_sha256' => $emailSha,
                'emails' => $emailKeys,
                'emails_sha256' => $emailHashes,
                'secondary_email' => $emailKeys[1] ?? null,
                'secondary_email_sha256' => $emailHashes[1] ?? null,
                'phone' => $phone,
                'phone_sha256' => $phoneSha,
                'phones' => $phoneKeys,
                'phones_sha256' => $phoneHashes,
                'secondary_phone' => $phoneKeys[1] ?? null,
                'secondary_phone_sha256' => $phoneHashes[1] ?? null,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'first_name_sha256' => $firstNameSha,
                'last_name_sha256' => $lastNameSha,
                'country' => $country,
                'city' => $city,
                'region' => $region,
                'zip' => $zip,
                'ip_address' => $ipAddress,
                'first_ip_timestamp' => $firstIpTimestamp,
                'last_ip_timestamp' => $lastIpTimestamp,
                'ip_windows' => $resolvedIpWindows,
                'is_eea' => $this->isEeaCountry($country),
                'is_ip_restricted' => $isIpRestricted && $ipWindowsByIp !== [],
                'match_tier' => $matchTier,
                'primary_source' => $members[0]['source'],
                'sources' => array_keys($sources),
                'statuses' => array_keys($statuses),
                'references' => array_values(array_unique($references)),
                'source_ids' => $sourceIds,
                'merged_count' => count($members),
                'total_booking_value' => round($totalValue, 2),
                'has_gclid' => $hasGclid,
                'is_verified' => $isVerified,
                'is_suppressed' => $isSuppressed,
                'first_seen_at' => $firstSeen,
                'last_seen_at' => $lastSeen,
            ];
        }

        return $merged;
    }

    protected function cleanNameToken(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $clean = trim((string) preg_replace('/[^\p{L}\'\-\s]/u', '', $raw));
        $clean = trim(ltrim($clean, "-' "));
        $clean = preg_replace('/\s+/u', ' ', $clean) ?? '';

        if ($clean === '' || mb_strlen($clean, 'UTF-8') < 2 || mb_strlen($clean, 'UTF-8') > 60) {
            return null;
        }
        if (in_array(mb_strtolower($clean, 'UTF-8'), self::PLACEHOLDER_NAMES, true)) {
            return null;
        }

        return $clean;
    }

    protected function cleanGeoToken(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $clean = trim((string) preg_replace('/[^\p{L}\p{N}\s\.\-]+/u', '', $raw));
        $clean = trim(ltrim($clean, '-. '));
        if ($clean === '' || strcasecmp($clean, 'unknown') === 0 || strcasecmp($clean, 'not available') === 0 || strcasecmp($clean, 'n/a') === 0) {
            return null;
        }

        return mb_substr($clean, 0, 80);
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    protected function isSyntheticQaRecord(array $raw): bool
    {
        $nameLower = mb_strtolower(trim((string) ($raw['raw_name'] ?? '')), 'UTF-8');
        $emailLower = mb_strtolower(trim((string) ($raw['raw_email'] ?? '')), 'UTF-8');

        if (str_contains($nameLower, 'synthetic') || $nameLower === 'dunes test parity probe' || $nameLower === 'bot casino promo') {
            return true;
        }
        if (preg_match('/^qa\.(booking|whatsapp|contact)\./i', $emailLower)) {
            return true;
        }

        return false;
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function classifyInadequateReason(?string $emailReason, ?string $phoneReason): array
    {
        if ($emailReason === 'placeholder_or_test_email' || $emailReason === 'internal_or_synthetic_email') {
            if ($phoneReason === 'missing_phone' || $phoneReason === 'placeholder_or_test_phone' || $phoneReason === 'internal_or_synthetic_phone') {
                return ['placeholder_or_test_contact', 'Placeholder / Internal Test Contact'];
            }
        }

        if ($phoneReason === 'phone_missing_country_code') {
            return ['phone_missing_country_code', 'Phone Missing Country Code (No Valid Email)'];
        }
        if ($phoneReason === 'phone_too_short' || $phoneReason === 'invalid_e164_phone') {
            return ['invalid_phone_format', 'Invalid Phone Format (No Valid Email)'];
        }
        if ($emailReason === 'invalid_email_syntax' || $emailReason === 'invalid_email_domain') {
            return ['invalid_email_format', 'Invalid Email Syntax (No Valid Phone)'];
        }
        if ($phoneReason === 'placeholder_or_test_phone' || $phoneReason === 'internal_or_synthetic_phone') {
            return ['placeholder_or_test_contact', 'Placeholder / Test Phone (No Valid Email)'];
        }

        return ['missing_identifiers', 'Missing Valid Email & E.164 Phone'];
    }

    protected function computeRecordPriority(string $source, string $status): int
    {
        return (self::SOURCE_PRIORITY[$source] ?? 10) + (self::STATUS_PRIORITY[$status] ?? 0);
    }

    protected function parseDateFilter(mixed $val): ?string
    {
        $str = trim((string) ($val ?? ''));
        if ($str === '') {
            return null;
        }
        try {
            return Carbon::parse($str)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    protected function toBool(mixed $val, bool $default): bool
    {
        if (is_bool($val)) {
            return $val;
        }
        if ($val === null || $val === '') {
            return $default;
        }

        return in_array(strtolower((string) $val), ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * @return list<string>
     */
    protected function loadAvailableBookingStatuses(): array
    {
        $defaults = ['confirmed', 'completed', 'pending', 'cancelled', 'draft'];
        if (! SchemaCache::hasTable('bookings')) {
            return $defaults;
        }
        try {
            $db = Booking::query()
                ->select('status')
                ->whereNotNull('status')
                ->where('status', '!=', '')
                ->distinct()
                ->pluck('status')
                ->map(static fn ($s) => strtolower(trim((string) $s)))
                ->filter()
                ->all();

            return array_values(array_unique(array_merge($defaults, $db)));
        } catch (\Throwable) {
            return $defaults;
        }
    }

    /**
     * @return list<string>
     */
    protected function loadAvailableWhatsappStatuses(): array
    {
        $defaults = ['new', 'read', 'replied', 'converted', 'closed'];
        if (! SchemaCache::hasTable('whatsapp_inquiries') || ! SchemaCache::hasColumn('whatsapp_inquiries', 'status')) {
            return $defaults;
        }
        try {
            $db = DB::table('whatsapp_inquiries')
                ->select('status')
                ->whereNotNull('status')
                ->where('status', '!=', '')
                ->distinct()
                ->pluck('status')
                ->map(static fn ($s) => strtolower(trim((string) $s)))
                ->filter()
                ->all();

            return array_values(array_unique(array_merge($defaults, $db)));
        } catch (\Throwable) {
            return $defaults;
        }
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    protected function loadAvailableTours(): array
    {
        if (! SchemaCache::hasTable('tours')) {
            return [];
        }
        try {
            return Tour::query()
                ->orderBy('priority')
                ->get(['id', 'name'])
                ->map(static fn (Tour $t): array => [
                    'id' => (int) $t->id,
                    'name' => (string) $t->name,
                ])
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }
}
