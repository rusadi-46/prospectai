<?php

namespace App\Domain\Crawling\Spatie;

use App\Domain\Crawling\Services\RobotsGate;
use App\Support\Security\HostScope;
use Psr\Http\Message\UriInterface;
use Spatie\Crawler\CrawlProfiles\CrawlProfile;

/**
 * Which URLs the Spatie engine may visit: same site only, http(s) only, robots.txt respected,
 * no binary assets, and no links that look state-changing (logout, delete, cart, …) since a crawler issues GET requests.
 */
class SafeCrawlProfile extends CrawlProfile
{
    private const SKIP_EXT = '/\.(?:pdf|zip|rar|7z|gz|tar|exe|dmg|apk|jpe?g|png|gif|webp|svg|ico|bmp|mp[34]|mov|avi|webm|woff2?|ttf|eot|css|js|map|xml|json|docx?|xlsx?|pptx?)$/i';

    private const SKIP_PATH = '~/(?:log-?out|sign-?out|unsubscribe|delete|remove|cart|checkout|wp-admin|wp-login|wp-json|admin|cgi-bin)(?:/|$|\?)~i';

    public function __construct(private string $startUrl, private RobotsGate $robots) {}

    public function shouldCrawl(UriInterface $url): bool
    {
        $u = (string) $url;
        if (! in_array(strtolower($url->getScheme()), ['http', 'https'], true)) {
            return false;
        }
        if (! HostScope::same($u, $this->startUrl)) {
            return false;
        }
        $path = $url->getPath();
        if (preg_match(self::SKIP_EXT, $path) || preg_match(self::SKIP_PATH, $path.'/')) {
            return false;
        }

        return $this->robots->allows($u);
    }
}
