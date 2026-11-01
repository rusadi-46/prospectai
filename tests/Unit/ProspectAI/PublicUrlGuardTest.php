<?php

namespace Tests\Unit\ProspectAI;

use App\Support\Security\PublicUrlGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class PublicUrlGuardTest extends TestCase
{
    public static function blockedIps(): array
    {
        return array_map(fn ($ip) => [$ip], [
            '127.0.0.1', '10.0.0.1', '172.16.0.1', '192.168.1.10', '169.254.169.254',
            '100.64.0.1', '100.100.100.200', '198.18.0.1', '0.0.0.0', '224.0.0.1', '255.255.255.255',
            '::1', 'fd00::1', 'fe80::1', '::ffff:127.0.0.1', '::ffff:169.254.169.254',
            '64:ff9b::7f00:1', '2001:db8::1', '2002:7f00:1::1', 'not-an-ip',
        ]);
    }

    public static function publicIps(): array
    {
        return array_map(fn ($ip) => [$ip], ['8.8.8.8', '1.1.1.1', '172.32.0.1', '100.128.0.1', '2606:4700:4700::1111', '::ffff:8.8.8.8']);
    }

    #[DataProvider('blockedIps')]
    public function test_non_public_addresses_are_blocked(string $ip): void
    {
        $this->assertFalse(PublicUrlGuard::isPublicIp($ip), "{$ip} must be blocked");
    }

    #[DataProvider('publicIps')]
    public function test_public_addresses_are_allowed(string $ip): void
    {
        $this->assertTrue(PublicUrlGuard::isPublicIp($ip), "{$ip} must be allowed");
    }

    public function test_ip_literal_urls_to_private_ranges_are_rejected(): void
    {
        foreach (['http://100.100.100.200/latest/meta-data', 'http://[::ffff:7f00:1]/', 'http://169.254.169.254/'] as $url) {
            try {
                (new PublicUrlGuard)->validate($url);
                $this->fail("Expected rejection for {$url}");
            } catch (RuntimeException $e) {
                $this->assertSame('Private, reserved, or non-public IP targets are blocked.', $e->getMessage());
            }
        }
    }

    public function test_non_standard_ports_and_credentials_are_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Non-standard ports are blocked.');
        (new PublicUrlGuard)->validate('http://8.8.8.8:8080/');
    }

    public function test_public_ip_literal_passes_without_dns(): void
    {
        $v = (new PublicUrlGuard)->validate('https://8.8.8.8/');
        $this->assertSame(443, $v['port']);
        $this->assertSame(['8.8.8.8'], $v['ips']);
    }
}
