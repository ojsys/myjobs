<?php
declare(strict_types=1);

namespace DjangoDesk;

use PDO;

/**
 * Thin data-access layer. No ORM — just SQL we own.
 */
final class JobRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * Insert-or-update a job. Returns ['id' => int, 'is_new' => bool].
     * Dedup is by (source_id, external_id) UNIQUE.
     * Updates only refresh description/score if the description hash changed —
     * stale "applied" status is preserved.
     */
    public function upsert(int $sourceId, Job $job): array
    {
        $row = $job->toArray();

        $stmt = $this->pdo->prepare(
            "SELECT id, description_hash, status FROM jobs
             WHERE source_id = :sid AND external_id = :eid"
        );
        $stmt->execute([':sid' => $sourceId, ':eid' => $row['external_id']]);
        $existing = $stmt->fetch();

        if ($existing) {
            // Refresh description + posted_at + tags only if description changed.
            if ($existing['description_hash'] !== $row['description_hash']) {
                $upd = $this->pdo->prepare(
                    "UPDATE jobs
                     SET title=:t, company=:c, location=:l, salary_text=:s,
                         description=:d, description_hash=:dh, tags=:tg,
                         posted_at=COALESCE(:pa, posted_at)
                     WHERE id=:id"
                );
                $upd->execute([
                    ':t'  => $row['title'],
                    ':c'  => $row['company'],
                    ':l'  => $row['location'],
                    ':s'  => $row['salary_text'],
                    ':d'  => $row['description'],
                    ':dh' => $row['description_hash'],
                    ':tg' => $row['tags'],
                    ':pa' => $row['posted_at'],
                    ':id' => $existing['id'],
                ]);
            }
            return ['id' => (int) $existing['id'], 'is_new' => false];
        }

        $ins = $this->pdo->prepare(
            "INSERT INTO jobs
             (source_id, external_id, url, title, company, location, salary_text,
              description, description_hash, tags, posted_at)
             VALUES
             (:sid, :eid, :url, :t, :c, :l, :s, :d, :dh, :tg, :pa)"
        );
        $ins->execute([
            ':sid' => $sourceId,
            ':eid' => $row['external_id'],
            ':url' => $row['url'],
            ':t'   => $row['title'],
            ':c'   => $row['company'],
            ':l'   => $row['location'],
            ':s'   => $row['salary_text'],
            ':d'   => $row['description'],
            ':dh'  => $row['description_hash'],
            ':tg'  => $row['tags'],
            ':pa'  => $row['posted_at'],
        ]);
        return ['id' => (int) $this->pdo->lastInsertId(), 'is_new' => true];
    }

    public function saveScore(int $jobId, float $score, array $components): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE jobs SET score=:s, score_components=:c WHERE id=:id"
        );
        $stmt->execute([
            ':s'  => $score,
            ':c'  => json_encode($components, JSON_UNESCAPED_SLASHES),
            ':id' => $jobId,
        ]);
    }

    public function getProfile(): array
    {
        $row = $this->pdo->query("SELECT * FROM profile ORDER BY id LIMIT 1")->fetch();
        if (!$row) {
            throw new \RuntimeException("No profile row. Run sql/seed.sql.");
        }
        // decode JSON columns
        foreach (['skills', 'domains', 'blocked_terms', 'blocked_companies'] as $k) {
            $row[$k] = json_decode((string) $row[$k], true) ?? [];
        }
        return $row;
    }

    public function enabledSources(): array
    {
        return $this->pdo
            ->query("SELECT * FROM sources WHERE enabled = 1 ORDER BY id")
            ->fetchAll();
    }

    public function markSourceFetched(int $sourceId, string $status, ?string $error = null): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE sources SET last_fetched_at = NOW(), last_status = :s, last_error = :e
             WHERE id = :id"
        );
        $stmt->execute([':s' => $status, ':e' => $error, ':id' => $sourceId]);
    }

    public function startRun(string $kind): int
    {
        $stmt = $this->pdo->prepare("INSERT INTO runs (kind) VALUES (:k)");
        $stmt->execute([':k' => $kind]);
        return (int) $this->pdo->lastInsertId();
    }

    public function finishRun(int $runId, int $seen, int $new, int $notified, ?string $error = null): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE runs
             SET finished_at = NOW(), jobs_seen = :s, jobs_new = :n,
                 jobs_notified = :nt, error = :e
             WHERE id = :id"
        );
        $stmt->execute([
            ':s' => $seen, ':n' => $new, ':nt' => $notified,
            ':e' => $error, ':id' => $runId
        ]);
    }

    /** Top unnotified jobs within the lookback window. */
    public function digestCandidates(float $minScore, int $lookbackDays, int $limit): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT j.*, s.code AS source_code, s.name AS source_name
             FROM jobs j
             JOIN sources s ON s.id = j.source_id
             WHERE j.status = 'new'
               AND j.notified_at IS NULL
               AND j.score >= :ms
               AND j.fetched_at >= DATE_SUB(NOW(), INTERVAL :days DAY)
             ORDER BY j.score DESC, j.posted_at DESC
             LIMIT :lim"
        );
        $stmt->bindValue(':ms', $minScore);
        $stmt->bindValue(':days', $lookbackDays, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $r['tags'] = json_decode($r['tags'] ?? '[]', true) ?? [];
            $r['score_components'] = json_decode($r['score_components'] ?? '{}', true) ?? [];
        }
        return $rows;
    }

    public function markNotified(array $jobIds): void
    {
        if (!$jobIds) return;
        $place = implode(',', array_fill(0, count($jobIds), '?'));
        $stmt = $this->pdo->prepare(
            "UPDATE jobs SET notified_at = NOW() WHERE id IN ($place)"
        );
        $stmt->execute(array_map('intval', $jobIds));
    }

    public function logEmail(int $runId, string $recipient, string $subject, array $jobIds, ?string $smtpResp): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO email_log (run_id, recipient, subject, job_ids, smtp_response)
             VALUES (:r, :to, :s, :ids, :resp)"
        );
        $stmt->execute([
            ':r'    => $runId,
            ':to'   => $recipient,
            ':s'    => $subject,
            ':ids'  => json_encode(array_map('intval', $jobIds)),
            ':resp' => $smtpResp,
        ]);
    }
}
