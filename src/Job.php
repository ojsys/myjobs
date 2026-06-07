<?php
declare(strict_types=1);

namespace DjangoDesk;

/**
 * Normalized job record. Every fetcher returns an array of these.
 * Use Job::fromArray() / ->toArray() at storage boundaries.
 */
final class Job
{
    public function __construct(
        public string $externalId,
        public string $url,
        public string $title,
        public string $company = '',
        public string $location = '',
        public string $salaryText = '',
        public string $description = '',
        public array  $tags = [],
        public ?\DateTimeImmutable $postedAt = null,
    ) {}

    public function descriptionHash(): string
    {
        // normalize whitespace + lowercase, hash for dedupe across sources
        $norm = preg_replace('/\s+/u', ' ', mb_strtolower($this->description ?? ''));
        return sha1(trim($norm ?? ''));
    }

    public function toArray(): array
    {
        return [
            'external_id'      => $this->externalId,
            'url'              => $this->url,
            'title'            => $this->title,
            'company'          => $this->company,
            'location'         => $this->location,
            'salary_text'      => $this->salaryText,
            'description'      => $this->description,
            'description_hash' => $this->descriptionHash(),
            'tags'             => json_encode($this->tags),
            'posted_at'        => $this->postedAt?->format('Y-m-d H:i:s'),
        ];
    }
}
