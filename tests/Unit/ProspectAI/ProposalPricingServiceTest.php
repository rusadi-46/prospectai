<?php

namespace Tests\Unit\ProspectAI;

use App\Domain\Sales\Services\ProposalPricingService;
use Tests\TestCase;

class ProposalPricingServiceTest extends TestCase
{
    public function test_it_calculates_subtotal_discount_tax_and_total(): void
    {
        $result = app(ProposalPricingService::class)->calculate([
            ['quantity' => 2, 'unit_price' => 150000],
            ['quantity' => 1, 'unit_price' => 50000],
        ], 25000, 11);

        $this->assertSame(350000.0, $result['subtotal']);
        $this->assertSame(25000.0, $result['discount_amount']);
        $this->assertSame(35750.0, $result['tax_amount']);
        $this->assertSame(360750.0, $result['total_amount']);
    }

    public function test_discount_cannot_exceed_subtotal(): void
    {
        $result = app(ProposalPricingService::class)->calculate([
            ['quantity' => 1, 'unit_price' => 100],
        ], 500, 0);

        $this->assertSame(100.0, $result['discount_amount']);
        $this->assertSame(0.0, $result['total_amount']);
    }

    public function test_negative_quantities_prices_discounts_and_tax_are_clamped(): void
    {
        $result = app(ProposalPricingService::class)->calculate([
            ['quantity' => -2, 'unit_price' => 100],
            ['quantity' => 2, 'unit_price' => -100],
        ], -10, -11);

        $this->assertSame(0.0, $result['subtotal']);
        $this->assertSame(0.0, $result['discount_amount']);
        $this->assertSame(0.0, $result['tax_amount']);
        $this->assertSame(0.0, $result['total_amount']);
    }

    public function test_rounds_tax_to_two_decimal_places(): void
    {
        $result = app(ProposalPricingService::class)->calculate([
            ['quantity' => 1, 'unit_price' => 99.99],
        ], 0, 11);

        $this->assertSame(11.0, $result['tax_amount']);
    }
}
