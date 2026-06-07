<?php
declare(strict_types=1);

namespace DjangoDesk\Fetchers;

use DjangoDesk\Job;
use SimplePie\SimplePie;

/**
 * Python.org Jobs feed.
 * Item title format: "Role Title (Company)" or sometimes plain.
 * Description includes company, location, requirements.
 */
final class PythonOrgFetcher extends BaseFetcher
{
    public function fetch(): array
    {
        $feed = new SimplePie();
        $feed->set_feed_url($this->endpoint);
        $feed->enable_cache(false);
        $feed->set_useragent('Django-Desk/1.0 (+https://onahjonah.xyz)');
        $feed->init();

        if ($feed->error()) {
            throw new \RuntimeException("python.org feed error: " . $feed->error());
        }

        $jobs = [];
        foreach ($feed->get_items() as $item) {
            $rawTitle = trim((string) $item->get_title());
            $title = $rawTitle;
            $company = '';

            // "Role (Company)" → split
            if (preg_match('/^(.+?)\s*\(([^)]+)\)\s*$/u', $rawTitle, $m)) {
                $title   = trim($m[1]);
                $company = trim($m[2]);
            }

            $link = (string) $item->get_permalink();
            if ($link === '') continue;

            $postedAt = null;
            if ($ts = $item->get_date('U')) {
                $postedAt = new \DateTimeImmutable('@' . $ts);
            }

            $description = $this->cleanText((string) $item->get_description());

            // Python.org commonly lists location in the title category or description.
            $location = '';
            if (preg_match('/Location:\s*([^\.|]+)/iu', $description, $m2)) {
                $location = trim($m2[1]);
            }

            // Path id: /jobs/8059/ → 8059
            $path = parse_url($link, PHP_URL_PATH) ?? '';
            $extId = '';
            if (preg_match('#/jobs/(\d+)/?#', $path, $m3)) {
                $extId = $m3[1];
            } else {
                $extId = sha1($link);
            }

            $jobs[] = new Job(
                externalId: $extId,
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
}
