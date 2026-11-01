<?php

namespace App\Domain\Sales\Services;

use App\Domain\Sales\Models\SalesDeal;
use Illuminate\Support\Collection;

class DealForecastService
{
    public function summarize(Collection $deals): array
    {
        $open = $deals->whereNotIn('stage', ['won', 'lost']);
        $won = $deals->where('stage', 'won');

        return [
            'open_pipeline' => round((float) $open->sum('deal_value'), 2),
            'weighted_forecast' => round((float) $open->sum(fn (SalesDeal $deal) => ((float) $deal->deal_value * (int) $deal->probability) / 100), 2),
            'won_revenue' => round((float) $won->sum('deal_value'), 2),
            'open_deals' => $open->count(),
            'won_deals' => $won->count(),
            'lost_deals' => $deals->where('stage', 'lost')->count(),
        ];
    }
}
