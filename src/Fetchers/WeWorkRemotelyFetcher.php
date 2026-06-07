<?php
declare(strict_types=1);

namespace DjangoDesk\Fetchers;

use DjangoDesk\Job;
use SimplePie\SimplePie;

/**
 * We Work Remotely back-end RSS feed.
 *
 * Feed structure: standard RSS 2.0, each <item> has title, link, description (HTML),
 * pubDate, and a category. Title is typically "Company: Role Title".
 */
final class WeWorkRemotelyFetcher extends BaseFetcher
{
    public function fetch(): array
    {
        $feed = new SimplePie();
        $feed->set_feed_url($this->endpoint);
        $feed->enable_cache(false);
        $feed->set_useragent('Django-Desk/1.0 (+https://onahjonah.xyz)');
        $feed->init();

        if ($feed->error()) {
            throw new \RuntimeException("WWR feed error: " . $feed->error());
        }

        $jobs = [];
        foreach ($feed->get_items() as $item) {
            $rawTitle = (string) $item->get_title();
            // "Acme Co: Senior Django Developer" → ['Acme Co', 'Senior Django Developer']
            [$company, $title] = array_pad(
                array_map('trim', explode(':', $rawTitle, 2)),
                2,
                ''
            );
            if ($title === '') {
                $title = $company;
                $company = '';
            }

            $link = (string) $item->get_permalink();
            if ($link === '') continue;

            $postedAt = null;
            if ($ts = $item->get_date('U')) {
                $postedAt = new \DateTimeImmutable('@' . $ts);
            }

            $description = $this->cleanText((string) $item->get_description());

            // WWR puts "Region: Anywhere in the World" or similar in the description.
            $location = '';
            if (preg_match('/Region:\s*([^\.|]+)/iu', $description, $m)) {
                $location = trim($m[1]);
            }

            $jobs[] = new Job(
                externalId: $this->extractExternalId($link),
                url:        $link,
                title:      $title,
                company:    $company,
                location:   $location,
                description: mb_substr($description, 0, 8000),
                tags:       array_map(
                    fn($c) => (string) $c->get_label(),
                    $item->get_categories() ?? []
                ),
                postedAt:   $postedAt,
            );
        }

        return $jobs;
    }

    private function extractExternalId(string $url): string
    {
        // WWR URLs end with a slug; the slug is stable per posting.
        $path = parse_url($url, PHP_URL_PATH) ?? '';
        $slug = basename(rtrim($path, '/'));
        return $slug !== '' ? $slug : sha1($url);
    }
}
