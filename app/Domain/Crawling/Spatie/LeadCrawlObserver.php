<?php

namespace App\Domain\Crawling\Spatie;

use App\Domain\Crawling\Models\CrawlPage;
use App\Domain\Crawling\Models\CrawlRun;
use App\Domain\Crawling\Services\SafeWebsiteCrawler;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Str;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;
use Spatie\Crawler\CrawlObservers\CrawlObserver;

/** Stores what the Spatie engine finds in the same tables the built-in crawler uses, via the same extractor. */
class LeadCrawlObserver extends CrawlObserver
{
    /** @var array<int,string> */
    public array $visited = [];

    /** @var array<int,string> */
    public array $emails = [];

    public ?string $firstTitle = null;

    /** @var array<int,string> */
    public array $errors = [];

    public function __construct(private CrawlRun $run, private SafeWebsiteCrawler $helper) {}

    public function crawled(UriInterface $url, ResponseInterface $response, ?UriInterface $foundOnUrl = null, ?string $linkText = null): void
    {
        if (! $this->helper->isHtml($response->getHeaderLine('Content-Type'))) {
            return;
        }
        $page = $this->helper->extract((string) $url, $response->getStatusCode(), (string) $response->getBody());
        $this->firstTitle ??= $page['title'] ?? null;
        $this->emails = array_merge($this->emails, $page['_emails'] ?? []);
        unset($page['_emails']);
        $page['crawl_run_id'] = $this->run->id;
        CrawlPage::updateOrCreate(['crawl_run_id' => $this->run->id, 'url' => (string) $url], $page);
        $this->visited[] = (string) $url;
    }

    public function crawlFailed(UriInterface $url, RequestException $requestException, ?UriInterface $foundOnUrl = null, ?string $linkText = null): void
    {
        $this->errors[] = (string) $url.': '.Str::limit($requestException->getMessage(), 160);
    }
}
