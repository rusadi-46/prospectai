<?php

namespace App\Domain\Crawling\Services;

use App\Support\Security\PublicUrlGuard;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Spatie\Robots\RobotsTxt;
use Throwable;

/**
 * Honors robots.txt for every crawl engine. robots.txt itself is fetched through PublicUrlGuard (DNS-pinned, size-capped,
 * no redirects), never with file_get_contents, so it cannot be used to reach internal hosts.
 * Per RFC 9309: 4xx = no rules (allowed), 5xx = treated as fully disallowed for this run.
 */
class RobotsGate
{
    private const MAX_BYTES = 524288;

    /** @var array<string, RobotsTxt|false|null> origin => rules (false = disallow all, null = allow all) */
    private array $cache = [];

    public function allows(string $url): bool
    {
        if (! config('prospectai.crawler.respect_robots', true)) {
            return true;
        }
        $p = parse_url($url);
        if (! $p || empty($p['host'])) {
            return false;
        }
        $origin = strtolower(($p['scheme'] ?? 'https').'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : ''));
        if (! array_key_exists($origin, $this->cache)) {
            $this->cache[$origin] = $this->load($origin);
        }
        $rules = $this->cache[$origin];
        if ($rules === false) {
            return false;
        }

        return $rules === null || $rules->allows($url, self::agentToken());
    }

    public static function agentToken(): string
    {
        return 'ProspectAIResearchBot';
    }

    private function load(string $origin): RobotsTxt|false|null
    {
        try {
            $v = app(PublicUrlGuard::class)->validate($origin.'/robots.txt');
            $options = ['allow_redirects' => false, 'verify' => true, 'progress' => function ($total, $now) {
                if ($now > self::MAX_BYTES || $total > self::MAX_BYTES) {
                    throw new RuntimeException('robots.txt too large');
                }
            }];
            if (! empty($v['curl'])) {
                $options['curl'] = $v['curl'];
            }
            $res = Http::timeout(8)->connectTimeout(4)->withUserAgent((string) config('prospectai.crawler.user_agent'))
                ->withOptions($options)->get($v['url']);
        } catch (Throwable) {
            return null;
        }

        if ($res->status() >= 500) {
            return false;
        }
        if ($res->status() !== 200) {
            return null;
        }

        return new RobotsTxt(substr($res->body(), 0, self::MAX_BYTES));
    }
}
