<?php

namespace App\Support\Security;

/** A crawl stays on the lead's own site: same host, ignoring a leading "www.". */
class HostScope
{
    public static function normalize(?string $host): string
    {
        return preg_replace('/^www\./', '', strtolower(rtrim((string) $host, '.'))) ?? '';
    }

    public static function same(string $urlA, string $urlB): bool
    {
        $a = self::normalize(parse_url($urlA, PHP_URL_HOST));
        $b = self::normalize(parse_url($urlB, PHP_URL_HOST));

        return $a !== '' && $a === $b;
    }
}
