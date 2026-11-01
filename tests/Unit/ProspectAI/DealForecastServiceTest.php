<?php

namespace Tests\Unit\ProspectAI;

use App\Domain\Sales\Models\SalesDeal;
use App\Domain\Sales\Services\DealForecastService;
use Illuminate\Support\Collection;
use Tests\TestCase;

class DealForecastServiceTest extends TestCase
{
    public function test_it_summarizes_open_weighted_won_and_lost_deals(): void
    {
        $deals = new Collection([
            new SalesDeal(['stage' => 'proposal', 'deal_value' => 1000, 'probability' => 50]),
            new SalesDeal(['stage' => 'negotiation', 'deal_value' => 500, 'probability' => 80]),
            new SalesDeal(['stage' => 'won', 'deal_value' => 300, 'probability' => 100]),
            new SalesDeal(['stage' => 'lost', 'deal_value' => 200, 'probability' => 0]),
        ]);

        $result = app(DealForecastService::class)->summarize($deals);

        $this->assertSame(1500.0, $result['open_pipeline']);
        $this->assertSame(900.0, $result['weighted_forecast']);
        $this->assertSame(300.0, $result['won_revenue']);
        $this->assertSame(2, $result['open_deals']);
        $this->assertSame(1, $result['won_deals']);
        $this->assertSame(1, $result['lost_deals']);
    }

    public function test_it_returns_zeroes_for_an_empty_pipeline(): void
    {
        $result = app(DealForecastService::class)->summarize(collect());
        $this->assertSame(0.0, $result['open_pipeline']);
        $this->assertSame(0.0, $result['weighted_forecast']);
        $this->assertSame(0, $result['open_deals']);
    }
}
