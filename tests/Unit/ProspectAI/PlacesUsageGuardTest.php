<?php

namespace Tests\Unit\ProspectAI;

use App\Domain\Discovery\Services\PlacesUsageGuard;
use PHPUnit\Framework\TestCase;

class PlacesUsageGuardTest extends TestCase
{
    private function s(array $o = []): array
    {
        return $o + ['free_quota' => 1000, 'safety_margin' => 50, 'price_per_1000' => 35.0, 'allow_over_free' => false, 'max_extra_spend_usd' => 0.0];
    }

    public function test_default_limit_stays_inside_the_free_tier_with_a_margin(): void
    {
        $this->assertSame(950, PlacesUsageGuard::limitFor($this->s()));
    }

    public function test_over_free_limit_adds_only_what_the_spend_cap_buys(): void
    {
        // $7 at $35 per 1,000 requests = 200 extra requests.
        $this->assertSame(1200, PlacesUsageGuard::limitFor($this->s(['allow_over_free' => true, 'max_extra_spend_usd' => 7.0])));
        $this->assertSame(1000, PlacesUsageGuard::limitFor($this->s(['allow_over_free' => true, 'max_extra_spend_usd' => 0.0])));
    }

    public function test_spend_cap_is_ignored_while_over_free_is_disallowed(): void
    {
        $this->assertSame(950, PlacesUsageGuard::limitFor($this->s(['max_extra_spend_usd' => 500.0])));
    }

    public function test_limit_never_goes_negative_and_zero_price_adds_nothing(): void
    {
        $this->assertSame(0, PlacesUsageGuard::limitFor($this->s(['safety_margin' => 5000])));
        $this->assertSame(1000, PlacesUsageGuard::limitFor($this->s(['allow_over_free' => true, 'max_extra_spend_usd' => 50.0, 'price_per_1000' => 0.0])));
    }

    public function test_estimated_cost_counts_only_requests_beyond_the_free_quota(): void
    {
        $this->assertSame(0.0, PlacesUsageGuard::estimatedCost(900, $this->s()));
        $this->assertSame(7.0, PlacesUsageGuard::estimatedCost(1200, $this->s()));
    }

    public function test_worst_case_cost_equals_the_configured_spend_cap(): void
    {
        $s = $this->s(['allow_over_free' => true, 'max_extra_spend_usd' => 7.0]);
        $this->assertSame(7.0, PlacesUsageGuard::estimatedCost(PlacesUsageGuard::limitFor($s), $s));
    }
}
