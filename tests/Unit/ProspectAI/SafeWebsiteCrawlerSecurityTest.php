<?php

namespace Tests\Unit\ProspectAI;

use App\Domain\Crawling\Services\SafeWebsiteCrawler;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

class SafeWebsiteCrawlerSecurityTest extends TestCase
{
    private function validate(string $url): string
    {
        $crawler = app(SafeWebsiteCrawler::class);
        $method = new ReflectionMethod($crawler, 'validatePublicUrl');
        $method->setAccessible(true);

        return $method->invoke($crawler, $url);
    }

    public function test_it_rejects_non_http_schemes(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Only valid public HTTP/HTTPS URLs are allowed.');
        $this->validate('file:///etc/passwd');
    }

    public function test_it_rejects_embedded_url_credentials(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Credentials in URLs are not allowed.');
        $this->validate('https://user:pass@example.com');
    }

    public function test_it_rejects_localhost_names(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Local hostnames are blocked.');
        $this->validate('http://service.localhost/path');
    }

    public function test_it_rejects_loopback_ip_addresses(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Private, reserved, or non-public IP targets are blocked.');
        $this->validate('http://127.0.0.1/admin');
    }

    public function test_it_rejects_private_network_ip_addresses(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Private, reserved, or non-public IP targets are blocked.');
        $this->validate('http://192.168.1.10/');
    }
}
