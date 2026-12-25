<?php

namespace Tests\Unit;

use App\Models\Coupon;
use App\Services\DynamicPricingTokenService;
use Tests\TestCase;

class PricingAndCouponMathTest extends TestCase
{
    public function test_percentage_coupon_calculates_discount_and_respects_caps(): void
    {
        $coupon = new Coupon([
            'discount_type' => 'percentage',
            'discount_value' => 20.00,
        ]);
        $this->assertSame(100.0, $coupon->calculateDiscount(500.0, 2));

        $capped = new Coupon([
            'discount_type' => 'percentage',
            'discount_value' => 25.00,
            'max_discount' => 150.00,
        ]);
        $this->assertSame(150.0, $capped->calculateDiscount(1000.0, 4));

        $overHundred = new Coupon([
            'discount_type' => 'percentage',
            'discount_value' => 120.00,
        ]);
        $this->assertSame(200.0, $overHundred->calculateDiscount(200.0, 1));

        $fractional = new Coupon([
            'discount_type' => 'percentage',
            'discount_value' => 15.00,
        ]);
        $this->assertSame(15.0, $fractional->calculateDiscount(99.99, 1));
    }

    public function test_fixed_coupon_respects_max_discount_and_never_exceeds_subtotal(): void
    {
        $fixed = new Coupon([
            'discount_type' => 'fixed',
            'discount_value' => 75.00,
        ]);
        $this->assertSame(75.0, $fixed->calculateDiscount(300.0, 2));
        $this->assertSame(50.0, $fixed->calculateDiscount(50.0, 1));

        $capped = new Coupon([
            'discount_type' => 'fixed',
            'discount_value' => 100.00,
            'max_discount' => 60.00,
        ]);
        $this->assertSame(60.0, $capped->calculateDiscount(500.0, 2));
    }

    public function test_per_person_coupon_multiplies_by_guests_with_floor_and_caps(): void
    {
        $perPerson = new Coupon([
            'discount_type' => 'per_person',
            'discount_value' => 25.00,
        ]);
        $this->assertSame(100.0, $perPerson->calculateDiscount(500.0, 4));
        $this->assertSame(25.0, $perPerson->calculateDiscount(500.0, 0));
        $this->assertSame(80.0, $perPerson->calculateDiscount(80.0, 5));

        $capped = new Coupon([
            'discount_type' => 'per_person',
            'discount_value' => 30.00,
            'max_discount' => 75.00,
        ]);
        $this->assertSame(75.0, $capped->calculateDiscount(500.0, 4));
    }

    public function test_unknown_discount_type_yields_zero(): void
    {
        $unknown = new Coupon([
            'discount_type' => 'bogo_invalid',
            'discount_value' => 50.00,
        ]);
        $this->assertSame(0.0, $unknown->calculateDiscount(400.0, 2));
    }

    public function test_dynamic_pricing_token_service_formats_numbers_and_aed(): void
    {
        $this->assertSame('0', DynamicPricingTokenService::formatNumber(0.0));
        $this->assertSame('79', DynamicPricingTokenService::formatNumber(79.0));
        $this->assertSame('1,299', DynamicPricingTokenService::formatNumber(1299.004));
        $this->assertSame('79.50', DynamicPricingTokenService::formatNumber(79.5));
        $this->assertSame('1,299.95', DynamicPricingTokenService::formatNumber(1299.95));

        $this->assertSame('AED 79', DynamicPricingTokenService::formatAed(79.0));
        $this->assertSame('AED 1,299', DynamicPricingTokenService::formatAed(1299.0));
        $this->assertSame('AED 99.50', DynamicPricingTokenService::formatAed(99.5));
    }
}
