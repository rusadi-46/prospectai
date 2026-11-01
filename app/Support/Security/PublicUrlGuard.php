<?php

namespace App\Support\Security;

use RuntimeException;

/**
 * Single SSRF guard shared by every component that fetches user-supplied URLs.
 *
 * - http/https only, ports 80/443 only, no embedded credentials, no local hostnames
 * - every A/AAAA record must be a public address (CGNAT, benchmarking, multicast, IPv4-mapped
 *   and NAT64/6to4/Teredo IPv6 forms are rejected, not just RFC1918/loopback)
 * - returns the validated IPs plus cURL options that pin the connection to them, so a second
 *   DNS answer (DNS rebinding) cannot redirect the real request. Pinning only works with the
 *   cURL handler; with another handler the option is ignored and the residual risk must be
 *   covered by network egress rules.
 */
class PublicUrlGuard
{
    private const V4_BLOCKED = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16',
        '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24', '192.168.0.0/16', '198.18.0.0/15',
        '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
    ];

    private const V6_BLOCKED = [
        '::/128', '::1/128', '64:ff9b::/96', '64:ff9b:1::/48', '100::/64', '2001::/32',
        '2001:db8::/32', '2002::/16', 'fc00::/7', 'fe80::/10', 'fec0::/10', 'ff00::/8',
    ];

    /** @return array{url:string,host:string,port:int,ips:array<int,string>,curl:array<int,mixed>} */
    public function validate(string $url): array
    {
        $url = trim($url);
        $parts = parse_url($url);
        if (! $parts || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])) {
            throw new RuntimeException('Only valid public HTTP/HTTPS URLs are allowed.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('Credentials in URLs are not allowed.');
        }

        $scheme = strtolower($parts['scheme']);
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        if (! in_array($port, [80, 443], true)) {
            throw new RuntimeException('Non-standard ports are blocked.');
        }

        $host = strtolower(rtrim($parts['host'], '.'));
        $host = trim($host, '[]');
        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            throw new RuntimeException('Local hostnames are blocked.');
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->resolve($host);
        if (! $ips) {
            throw new RuntimeException('Unable to resolve target host.');
        }
        foreach ($ips as $ip) {
            if (! self::isPublicIp($ip)) {
                throw new RuntimeException('Private, reserved, or non-public IP targets are blocked.');
            }
        }

        // Prefer IPv4: cURL does not fall back from a pinned IPv6 address on hosts without IPv6 connectivity.
        usort($ips, fn (string $a, string $b) => (int) str_contains($a, ':') <=> (int) str_contains($b, ':'));

        $curl = [];
        if (! filter_var($host, FILTER_VALIDATE_IP) && defined('CURLOPT_RESOLVE')) {
            // One entry with comma-separated addresses: separate entries for the same host:port overwrite each other in cURL.
            $curl[CURLOPT_RESOLVE] = [$host.':'.$port.':'.implode(',', $ips)];
        }

        return ['url' => $url, 'host' => $host, 'port' => $port, 'ips' => $ips, 'curl' => $curl];
    }

    /** @return array<int,string> */
    protected function resolve(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];
        $ips = [];
        foreach ($records as $record) {
            if (! empty($record['ip'])) {
                $ips[] = $record['ip'];
            }
            if (! empty($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        return array_values(array_unique($ips));
    }

    public static function isPublicIp(string $ip): bool
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return false;
        }

        if (strlen($packed) === 16) {
            // IPv4-mapped (::ffff:a.b.c.d): judge the embedded IPv4 address.
            if (str_starts_with($packed, "\0\0\0\0\0\0\0\0\0\0\xff\xff")) {
                return self::isPublicIp(inet_ntop(substr($packed, 12)));
            }
            foreach (self::V6_BLOCKED as $cidr) {
                if (self::inCidr($packed, $cidr)) {
                    return false;
                }
            }

            return true;
        }

        foreach (self::V4_BLOCKED as $cidr) {
            if (self::inCidr($packed, $cidr)) {
                return false;
            }
        }

        return true;
    }

    private static function inCidr(string $packed, string $cidr): bool
    {
        [$net, $bits] = explode('/', $cidr);
        $netPacked = inet_pton($net);
        if ($netPacked === false || strlen($netPacked) !== strlen($packed)) {
            return false;
        }
        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        if ($bytes > 0 && substr($packed, 0, $bytes) !== substr($netPacked, 0, $bytes)) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($packed[$bytes]) & $mask) === (ord($netPacked[$bytes]) & $mask);
    }
}
