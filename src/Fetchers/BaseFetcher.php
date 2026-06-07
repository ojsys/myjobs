<?php
declare(strict_types=1);

namespace DjangoDesk\Fetchers;

use DjangoDesk\Bootstrap;
use DjangoDesk\Job;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

abstract class BaseFetcher
{
    protected Client $http;

    public function __construct(
        protected string $endpoint,
        protected string $sourceCode,
    ) {
        $this->http = new Client([
            'timeout'         => 20,
            'connect_timeout' => 8,
            'headers' => [
                'User-Agent' => 'Django-Desk/1.0 (+https://onahjonah.xyz)',
                'Accept'     => 'application/json, text/xml, application/rss+xml;q=0.9, */*;q=0.5',
            ],
        ]);
    }

    /**
     * Return an array of Job objects. Subclasses implement.
     */
    abstract public function fetch(): array;

    /**
     * Helper: GET with retry-once-on-5xx. Returns body string or null on failure.
     */
    protected function get(string $url): ?string
    {
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $resp = $this->http->get($url);
                if ($resp->getStatusCode() === 200) {
                    return (string) $resp->getBody();
                }
                if ($resp->getStatusCode() >= 500 && $attempt === 1) {
                    sleep(2);
                    continue;
                }
                Bootstrap::log('warn', "HTTP {$resp->getStatusCode()} from {$url}");
                return null;
            } catch (GuzzleException $e) {
                if ($attempt === 1) { sleep(2); continue; }
                Bootstrap::log('error', "Fetch failed: {$url}", ['err' => $e->getMessage()]);
                return null;
            }
        }
        return null;
    }

    /** Strip HTML tags + collapse whitespace. Used by every subclass on descriptions. */
    protected function cleanText(?string $html): string
    {
        if ($html === null) return '';
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text) ?? '';
        return trim($text);
    }
}
