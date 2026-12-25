<?php

namespace Tests\Unit;

use App\Services\CustomSafariPricingService;
use App\Services\QrCodeService;
use App\Services\SettingsService;
use App\Support\SchemaCache;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Mockery;
use ReflectionClass;
use Tests\TestCase;

class CustomSafariAndQrCodeUnitTest extends TestCase
{
    public function test_qr_code_service_generates_valid_svg_and_base64_data_uri(): void
    {
        $service = new QrCodeService;
        $payload = 'https://dunesdiscoverytourism.com/booking/DDT261222ABCDE/voucher';

        $svg = $service->generateSvg($payload, 140, 1);
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('width="140"', $svg);
        $this->assertStringContainsString('height="140"', $svg);
        $this->assertStringContainsString('<path', $svg);

        // Minimum size clamp (32px)
        $smallSvg = $service->generateSvg($payload, 8, -2);
        $this->assertStringContainsString('width="32"', $smallSvg);

        $dataUri = $service->generateDataUri($payload, 150, 1);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $dataUri);
        $decoded = base64_decode(substr($dataUri, strlen('data:image/svg+xml;base64,')), true);
        $this->assertIsString($decoded);
        $this->assertStringContainsString('<svg', $decoded);
        $this->assertStringContainsString('width="150"', $decoded);
    }

    public function test_schema_cache_detects_tables_columns_and_flushes_static_state(): void
    {
        $tableName = 'unit_schema_cache_probe_tmp';
        try {
            Schema::dropIfExists($tableName);
            $this->assertFalse(SchemaCache::hasTable($tableName));

            Schema::create($tableName, function (Blueprint $table) {
                $table->id();
                $table->string('probe_col')->nullable();
            });

            $this->assertTrue(SchemaCache::hasTable($tableName));
            $this->assertTrue(SchemaCache::hasColumn($tableName, 'probe_col'));
            $this->assertFalse(SchemaCache::hasColumn($tableName, 'nonexistent_col'));

            // Verify flush() clears internal memoized arrays
            $ref = new ReflectionClass(SchemaCache::class);
            $tablesProp = $ref->getProperty('tables');
            $columnsProp = $ref->getProperty('columns');
            $tablesProp->setValue(null, ['sqlite:'.$tableName => true]);
            $columnsProp->setValue(null, ['sqlite:'.$tableName.':probe_col' => true]);

            SchemaCache::flush();

            $this->assertSame([], $tablesProp->getValue());
            $this->assertSame([], $columnsProp->getValue());
        } finally {
            Schema::dropIfExists($tableName);
            SchemaCache::flush();
        }
    }

    public function test_custom_safari_pricing_service_calculates_sku_and_legacy_quotes_accurately(): void
    {
        $settingsMock = Mockery::mock(SettingsService::class);
        $settingsMock->shouldReceive('get')->andReturnUsing(function (string $key, mixed $default = null) {
            return $default;
        });
        $this->app->instance(SettingsService::class, $settingsMock);

        $service = new class extends CustomSafariPricingService
        {
            protected function loadLiveBaseTierPrices(): array
            {
                return [
                    'evening_classic' => ['price' => 79.0, 'old_price' => 99.0],
                    'evening_premium' => ['price' => 99.0, 'old_price' => 130.0],
                    'morning' => ['price' => 140.0, 'old_price' => 199.0],
                    'overnight' => ['price' => 399.0, 'old_price' => 500.0],
                ];
            }
        };

        // Explicit SKU quote: evening_premium (99) x 3 adults + 1 child (0.7 * 99 = 69.30) = 366.30
        // + private_4x4 (350) + buggy_1000 (550 * ceil(3/2) = 1100)
        // + addons: vip_table (60 * 4 = 240, deduped!) + shisha (50 flat) = 290
        // Total = 366.30 + 350 + 1100 + 290 = 2106.30
        $skuQuote = $service->calculateServerQuote(1, [
            'base_key' => 'evening_premium',
            'transfer_key' => 'private_4x4',
            'sports_key' => 'buggy_1000',
            'addons' => [
                ['key' => 'vip_table'],
                ['key' => 'vip_table'], // duplicate must be ignored
                ['key' => 'shisha'],
            ],
        ], 3, 1);

        $this->assertFalse($skuQuote['is_overnight']);
        $this->assertSame('evening_premium', $skuQuote['base_key']);
        $this->assertSame(99.0, $skuQuote['base_price']);
        $this->assertSame(350.0, $skuQuote['transfer_price']);
        $this->assertSame(1100.0, $skuQuote['sports_price']);
        $this->assertSame(290.0, $skuQuote['addons_total']);
        $this->assertSame(2106.3, $skuQuote['subtotal']);

        // Legacy English string fallback: Overnight (399 * 2 = 798) + Range Rover VIP SUV (750)
        // + 30-Min 250cc Quad (120 * 2 = 240) + Celebration Cake (80 flat) + Falcon (40 * 2 = 80) = 1948.00
        $legacyQuote = $service->calculateServerQuote(3, [
            'base_name' => 'Overnight Stargazing Safari',
            'transfer_name' => 'Range Rover VIP Luxury SUV',
            'sports_name' => '30-Min 250cc Quad Ride',
            'addons' => [
                ['name' => 'Celebration Cake Setup'],
                ['name' => 'Royal Falcon Photography'],
            ],
        ], 2, 0);

        $this->assertTrue($legacyQuote['is_overnight']);
        $this->assertSame('overnight', $legacyQuote['base_key']);
        $this->assertSame(399.0, $legacyQuote['base_price']);
        $this->assertSame(750.0, $legacyQuote['transfer_price']);
        $this->assertSame(240.0, $legacyQuote['sports_price']);
        $this->assertSame(160.0, $legacyQuote['addons_total']);
        $this->assertSame(1948.0, $legacyQuote['subtotal']);
    }
}
