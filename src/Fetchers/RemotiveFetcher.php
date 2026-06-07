<?php
declare(strict_types=1);

namespace DjangoDesk\Fetchers;

use DjangoDesk\Job;

/**
 * Remotive public JSON API.
 *
 * Endpoint: https://remotive.com/api/remote-jobs?category=software-dev
 * Returns {"job-count": N, "jobs": [...]} where each job has fields:
 *   id, url, title, company_name, candidate_required_location,
 *   salary, description (HTML), tags[], publication_date
 */
final class RemotiveFetcher extends BaseFetcher
{
    public function fetch(): array
    {
        $body = $this->get($this->endpoint);
        if ($body === null) return [];

        $data = json_decode($body, true);
        if (!is_array($data) || !isset($data['jobs']) || !is_array($data['jobs'])) {
            return [];
        }

        $out = [];
        foreach ($data['jobs'] as $j) {
            if (!isset($j['url'], $j['title'])) continue;

            $postedAt = null;
            if (!empty($j['publication_date'])) {
                try {
                    $postedAt = new \DateTimeImmutable((string) $j['publication_date']);
                } catch (\Exception) { /* ignore bad dates */ }
            }

            $out[] = new Job(
                externalId: (string) ($j['id'] ?? sha1((string) $j['url'])),
                url:        (string) $j['url'],
                title:      (string) $j['title'],
                company:    (string) ($j['company_name'] ?? ''),
                location:   (string) ($j['candidate_required_location'] ?? ''),
                salaryText: (string) ($j['salary'] ?? ''),
                description: mb_substr($this->cleanText((string) ($j['description'] ?? '')), 0, 8000),
                tags:       is_array($j['tags'] ?? null) ? array_map('strval', $j['tags']) : [],
                postedAt:   $postedAt,
            );
        }

        return $out;
    }
}
