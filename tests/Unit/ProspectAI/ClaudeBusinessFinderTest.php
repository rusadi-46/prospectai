<?php

namespace Tests\Unit\ProspectAI;

use App\Domain\Discovery\Services\ClaudeBusinessFinder;
use PHPUnit\Framework\TestCase;

class ClaudeBusinessFinderTest extends TestCase
{
    public function test_business_site_is_reduced_to_its_homepage(): void
    {
        $this->assertSame(
            ['url' => 'https://www.fdcdentalclinic.co.id', 'domain' => 'fdcdentalclinic.co.id', 'name' => 'FDC Dental Clinic'],
            ClaudeBusinessFinder::normalize('https://www.fdcdentalclinic.co.id/cabang/buah-batu?x=1', 'FDC Dental Clinic | Bandung'),
        );
        $this->assertSame('gigiku.co', ClaudeBusinessFinder::normalize('gigiku.co', '')['domain']);   // scheme added
        $this->assertSame('gigiku.co', ClaudeBusinessFinder::normalize('gigiku.co', '')['name']);     // domain as fallback name
    }

    public function test_directories_social_and_invalid_urls_are_dropped(): void
    {
        foreach ([
            'https://www.alodokter.com/klinik-gigi-terbaik-di-bandung', 'https://idalamat.com/alamat/1060642', 'https://instagram.com/klinik',
            'https://m.facebook.com/klinik', 'https://shopee.co.id/toko', 'https://wa.me/62812', 'https://klinik.blogspot.com',
            'ftp://klinik.id', 'http://192.168.1.10', 'localhost', '',
        ] as $url) {
            $this->assertNull(ClaudeBusinessFinder::normalize($url, 'x'), $url);
        }
    }
}
