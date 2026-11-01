<?php

namespace Tests\Feature;

use App\Domain\Leads\Models\Lead;
use App\Domain\Sales\Models\SalesDeal;
use App\Domain\Sales\Services\DealForecastService;
use App\Domain\Sales\Services\ProposalPricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesPipelineTest extends TestCase
{
    use RefreshDatabase;

    public function test_weighted_forecast_is_calculated_from_open_deals(): void
    {
        $lead = Lead::create([
            'business_name' => 'Forecast Test',
            'slug' => 'forecast-test',
            'workspace_key' => 'internal',
            'status' => 'new',
        ]);

        SalesDeal::create([
            'lead_id' => $lead->id,
            'workspace_key' => 'internal',
            'title' => 'SEO retainer',
            'stage' => 'proposal',
            'deal_value' => 10000000,
            'currency' => 'IDR',
            'probability' => 50,
        ]);

        $summary = app(DealForecastService::class)->summarize(SalesDeal::where('workspace_key', 'internal')->get());

        $this->assertSame(10000000.0, $summary['open_pipeline']);
        $this->assertSame(5000000.0, $summary['weighted_forecast']);
    }

    public function test_proposal_pricing_caps_discount_and_calculates_tax(): void
    {
        $result = app(ProposalPricingService::class)->calculate([
            ['quantity' => 2, 'unit_price' => 100],
        ], 50, 11);

        $this->assertSame(200.0, $result['subtotal']);
        $this->assertSame(50.0, $result['discount_amount']);
        $this->assertSame(16.5, $result['tax_amount']);
        $this->assertSame(166.5, $result['total_amount']);
    }
}
