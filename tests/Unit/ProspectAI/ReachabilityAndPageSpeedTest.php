<?php

namespace Tests\Unit\ProspectAI;

use App\Domain\Crawling\Services\ReachabilityExtractor;
use App\Domain\Intelligence\Services\PageSpeedService;
use PHPUnit\Framework\TestCase;

class ReachabilityAndPageSpeedTest extends TestCase
{
    public function test_whatsapp_phone_and_socials_are_read_from_links(): void
    {
        $r = ReachabilityExtractor::fromLinks([
            'https://wa.me/6285182016877?text=Halo',
            'https://api.whatsapp.com/send?phone=6285182016877&text=promo',
            'tel:021-555-0199',
            'https://www.instagram.com/sozo.dental',
            'https://www.facebook.com/sozodental/',
            'https://www.facebook.com/sharer/sharer.php?u=x',   // share button, not the account
            'https://www.tiktok.com/@sozo',
            '/kontak',
        ]);

        $this->assertSame('6285182016877', $r['whatsapp']);
        $this->assertSame('6285182016877', $r['phone']);   // WhatsApp wins over a landline
        $this->assertSame('https://www.instagram.com/sozo.dental', $r['socials']['instagram']);
        $this->assertSame('https://www.facebook.com/sozodental/', $r['socials']['facebook']);
        $this->assertSame('https://www.tiktok.com/@sozo', $r['socials']['tiktok']);
    }

    public function test_numbers_are_normalised_to_international_form(): void
    {
        $this->assertSame('6281234567890', ReachabilityExtractor::normalize('0812-3456-7890'));
        $this->assertSame('6281234567890', ReachabilityExtractor::normalize('+62 812 3456 7890'));
        $this->assertNull(ReachabilityExtractor::normalize('123'));
        $this->assertSame('62215550199', ReachabilityExtractor::fromLinks(['tel:021 555 0199'])['phone']);
    }

    public function test_pagespeed_response_becomes_scores_metrics_and_screenshot(): void
    {
        $img = base64_encode('fake-jpeg-bytes');
        $out = PageSpeedService::parse(['lighthouseResult' => [
            'categories' => ['performance' => ['score' => 0.43], 'seo' => ['score' => 0.9], 'accessibility' => ['score' => null]],
            'audits' => [
                'largest-contentful-paint' => ['numericValue' => 5200.5, 'displayValue' => '5,2 dtk'],
                'final-screenshot' => ['details' => ['data' => 'data:image/jpeg;base64,'.$img]],
            ],
        ]]);

        $this->assertSame(43, $out['scores']['performance']);
        $this->assertSame(90, $out['scores']['seo']);
        $this->assertNull($out['scores']['accessibility']);
        $this->assertSame('5,2 dtk', $out['metrics']['lcp']);
        $this->assertSame('fake-jpeg-bytes', $out['screenshot']);
    }
}
