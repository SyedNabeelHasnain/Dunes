<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class HelpersAndSanitizationTest extends TestCase
{
    public function test_normalize_e164_phone_handles_prefixes_dial_codes_and_edge_cases(): void
    {
        $this->assertSame('+971502456056', normalize_e164_phone('+971 50-245 6056'));
        $this->assertSame('+971502456056', normalize_e164_phone('00971 50 245 6056'));
        $this->assertSame('+971502456056', normalize_e164_phone('050 245 6056', '971'));
        $this->assertSame('+971502456056', normalize_e164_phone('971502456056', '971'));
        $this->assertSame('+923452335376', normalize_e164_phone('0345-2335376', '+92'));
        $this->assertSame('+971501234567', normalize_e164_phone('<b>+971 50 123 4567</b>'));

        $this->assertSame('', normalize_e164_phone(''));
        $this->assertSame('', normalize_e164_phone(null));
        $this->assertSame('N/A', normalize_e164_phone('N/A'));
        $this->assertSame('n/a', normalize_e164_phone('  n/a  '));
    }

    public function test_sanitize_csv_cell_and_row_neutralize_formula_injection_while_preserving_e164_phones(): void
    {
        $this->assertSame("'=SUM(A1:A5)", sanitize_csv_cell('=SUM(A1:A5)'));
        $this->assertSame("'+cmd|' /C calc'!A0", sanitize_csv_cell("+cmd|' /C calc'!A0"));
        $this->assertSame("'-2+3", sanitize_csv_cell('-2+3'));
        $this->assertSame("'@SUM(1+1)", sanitize_csv_cell('@SUM(1+1)'));
        $this->assertSame("'\t=1+1", sanitize_csv_cell("\t=1+1"));
        $this->assertSame("'\r=1+1", sanitize_csv_cell("\r=1+1"));
        $this->assertSame("'  =HYPERLINK(\"http://evil.test\")", sanitize_csv_cell('  =HYPERLINK("http://evil.test")'));
        $this->assertSame("'+123-4567890", sanitize_csv_cell('+123-4567890'));

        // Legitimate E.164 international phone numbers remain readable
        $this->assertSame('+971 50 245 6056', sanitize_csv_cell('+971 50 245 6056'));
        $this->assertSame('+447911123456', sanitize_csv_cell('+447911123456'));

        // Normal strings and scalar non-strings pass through untouched
        $this->assertSame('Evening Desert Safari', sanitize_csv_cell('Evening Desert Safari'));
        $this->assertSame(199, sanitize_csv_cell(199));
        $this->assertSame('', sanitize_csv_cell(''));

        $sanitizedRow = sanitize_csv_row(['=1+1', '+971 50 245 6056', null, 'Safe Text', '@evil']);
        $this->assertSame(["'=1+1", '+971 50 245 6056', '', 'Safe Text', "'@evil"], $sanitizedRow);
    }

    public function test_normalize_google_ads_id_formats_variants(): void
    {
        $this->assertSame('', normalize_google_ads_id(null));
        $this->assertSame('', normalize_google_ads_id('   '));
        $this->assertSame('AW-7927294548', normalize_google_ads_id('7927294548'));
        $this->assertSame('AW-7927294548', normalize_google_ads_id('792-729-4548'));
        $this->assertSame('AW-17859624049', normalize_google_ads_id('aw 178-596-24049'));
        $this->assertSame('AW-17859624049', normalize_google_ads_id('AW-17859624049'));
    }

    public function test_google_ads_conversion_label_normalization_and_validation(): void
    {
        $this->assertSame('AbCdEfGhIj12345', normalize_google_ads_conversion_label('AW-17859624049/AbCdEfGhIj12345'));
        $this->assertSame(
            'XyZ_123456-abc',
            normalize_google_ads_conversion_label("gtag('event', 'conversion', {'send_to': 'AW-17859624049/XyZ_123456-abc'});")
        );

        $this->assertTrue(is_valid_google_ads_conversion_label('AbCdEfGhIj12345'));
        $this->assertTrue(is_valid_google_ads_conversion_label('AW-17859624049/XyZ_123456-abc'));
        $this->assertFalse(is_valid_google_ads_conversion_label('Booking'));
        $this->assertFalse(is_valid_google_ads_conversion_label('WhatsApp Inquiry'));
        $this->assertFalse(is_valid_google_ads_conversion_label('short123'));
        $this->assertFalse(is_valid_google_ads_conversion_label(''));
        $this->assertFalse(is_valid_google_ads_conversion_label(null));
    }

    public function test_is_video_media_url_and_mime_type(): void
    {
        $this->assertTrue(is_video_media_url('videos/reviews/safari.mp4'));
        $this->assertTrue(is_video_media_url('https://cdn.example.com/clip.WEBM?v=123'));
        $this->assertTrue(is_video_media_url('/videos/demo.mov'));
        $this->assertTrue(is_video_media_url('clip.ogv'));
        $this->assertTrue(is_video_media_url('clip.m4v'));

        $this->assertFalse(is_video_media_url('images/safari.avif'));
        $this->assertFalse(is_video_media_url('images/safari.webp'));
        $this->assertFalse(is_video_media_url(''));
        $this->assertFalse(is_video_media_url(null));

        $this->assertSame('video/webm', video_media_mime_type('clip.webm?t=1'));
        $this->assertSame('video/quicktime', video_media_mime_type('clip.mov'));
        $this->assertSame('video/ogg', video_media_mime_type('clip.ogg'));
        $this->assertSame('video/mp4', video_media_mime_type('clip.mp4'));
    }
}
