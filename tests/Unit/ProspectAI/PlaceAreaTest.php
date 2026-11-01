<?php

namespace Tests\Unit\ProspectAI;

use App\Domain\Crawling\Services\AutoCrawlPlanner;
use App\Domain\Discovery\Services\PlaceArea;
use PHPUnit\Framework\TestCase;

class PlaceAreaTest extends TestCase
{
    private function bandung(): array
    {
        return [
            ['longText' => 'Bandung', 'shortText' => 'Bandung', 'types' => ['locality']],
            ['longText' => 'Kota Bandung', 'shortText' => 'Kota Bandung', 'types' => ['administrative_area_level_2']],
            ['longText' => 'Indonesia', 'shortText' => 'ID', 'types' => ['country']],
        ];
    }

    public function test_country_and_city_filters_use_structured_components(): void
    {
        $this->assertTrue(PlaceArea::matches($this->bandung(), null, 'ID', 'Bandung'));
        $this->assertTrue(PlaceArea::matches($this->bandung(), null, 'ID', 'Kota Bandung'));
        $this->assertFalse(PlaceArea::matches($this->bandung(), null, 'ID', 'Surabaya'));
        $this->assertFalse(PlaceArea::matches($this->bandung(), null, 'MY', null));
    }

    public function test_parent_city_matches_districts_but_not_sibling_cities(): void
    {
        $jaksel = [
            ['longText' => 'Kota Jakarta Selatan', 'shortText' => 'Kota Jakarta Selatan', 'types' => ['administrative_area_level_2']],
            ['longText' => 'Indonesia', 'shortText' => 'ID', 'types' => ['country']],
        ];
        $this->assertTrue(PlaceArea::matches($jaksel, null, 'ID', 'Jakarta'));
        $this->assertTrue(PlaceArea::matches($jaksel, null, 'ID', 'Jakarta Selatan'));
        $this->assertFalse(PlaceArea::matches($jaksel, null, 'ID', 'Jakarta Utara'));
    }

    public function test_falls_back_to_the_address_text_only_when_components_are_missing(): void
    {
        $this->assertTrue(PlaceArea::matches([], 'Jl. A, Bandung, Jawa Barat, Indonesia', 'ID', 'bandung'));
        $this->assertFalse(PlaceArea::matches([], 'Jl. A, Medan', 'ID', 'bandung'));
        $this->assertTrue(PlaceArea::matches([], null, null, null));
    }

    public function test_details_and_query_composition(): void
    {
        $this->assertSame(['country' => 'Indonesia', 'country_code' => 'ID', 'city' => 'Bandung'], PlaceArea::details($this->bandung()));
        $this->assertSame('klinik gigi di Bandung', PlaceArea::composeQuery('klinik gigi', 'Bandung'));
        $this->assertSame('klinik gigi di Bandung', PlaceArea::composeQuery('klinik gigi di Bandung', 'Bandung'));
    }

    public function test_auto_crawl_allowance_respects_run_day_and_eligible_caps(): void
    {
        $this->assertSame(10, AutoCrawlPlanner::allowance(10, 30, 0, 99));
        $this->assertSame(5, AutoCrawlPlanner::allowance(10, 30, 25, 99));
        $this->assertSame(0, AutoCrawlPlanner::allowance(10, 30, 30, 99));
        $this->assertSame(0, AutoCrawlPlanner::allowance(10, 30, 45, 99));
        $this->assertSame(3, AutoCrawlPlanner::allowance(10, 30, 0, 3));
    }
}
