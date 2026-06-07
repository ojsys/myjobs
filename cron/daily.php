<?php
declare(strict_types=1);

/**
 * Daily cron entry point.
 *
 * cPanel cron line:
 *   0 7 * * *  /usr/local/bin/php /home/jonahonx/django-desk/cron/daily.php >> /home/jonahonx/django-desk/var/log/cron.log 2>&1
 *
 * Adjust the PHP path and your home dir to match your cPanel account.
 */

require_once dirname(__DIR__) . '/src/Bootstrap.php';

use DjangoDesk\Bootstrap;
use DjangoDesk\JobRepository;
use DjangoDesk\Scorer;
use DjangoDesk\Email\DigestMailer;

Bootstrap::init();

$pdo  = Bootstrap::db();
$repo = new JobRepository($pdo);

// ---- 1. FETCH ----------------------------------------------------------
$fetchRun = $repo->startRun('fetch');
$seen = 0; $new = 0; $errors = [];

foreach ($repo->enabledSources() as $src) {
    $cls = $src['fetcher_class'];
    if (!class_exists($cls)) {
        $errors[] = "Missing fetcher class: $cls";
        $repo->markSourceFetched((int) $src['id'], 'error', "class not found: $cls");
        continue;
    }
    try {
        /** @var \DjangoDesk\Fetchers\BaseFetcher $fetcher */
        $fetcher = new $cls($src['endpoint'], $src['code']);
        $jobs = $fetcher->fetch();
        foreach ($jobs as $job) {
            $r = $repo->upsert((int) $src['id'], $job);
            $seen++;
            if ($r['is_new']) $new++;
        }
        $repo->markSourceFetched((int) $src['id'], 'ok');
        Bootstrap::log('info', "Fetched {$src['code']}", [
            'items' => count($jobs), 'new' => $new,
        ]);
    } catch (\Throwable $e) {
        $errors[] = "{$src['code']}: " . $e->getMessage();
        $repo->markSourceFetched((int) $src['id'], 'error', $e->getMessage());
        Bootstrap::log('error', "Fetcher failed: {$src['code']}", ['err' => $e->getMessage()]);
    }
}
$repo->finishRun($fetchRun, $seen, $new, 0, $errors ? implode(' | ', $errors) : null);
echo "Fetch: seen=$seen new=$new errors=" . count($errors) . "\n";

// ---- 2. SCORE ----------------------------------------------------------
$scoreRun = $repo->startRun('score');
$profile = $repo->getProfile();
$scorer  = new Scorer($profile);

// Score anything that's been touched recently and isn't already user-managed.
$stmt = $pdo->query(
    "SELECT id, title, company, location, salary_text, description
     FROM jobs
     WHERE status = 'new'
       AND fetched_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)"
);
$scored = 0;
while ($row = $stmt->fetch()) {
    $r = $scorer->score($row);
    $repo->saveScore((int) $row['id'], $r['score'], $r['components']);
    $scored++;
}
$repo->finishRun($scoreRun, $scored, 0, 0);
echo "Scored: $scored\n";

// ---- 3. DIGEST EMAIL ---------------------------------------------------
$digestRun = $repo->startRun('digest');
$candidates = $repo->digestCandidates(
    (float) Bootstrap::config('digest.min_score'),
    (int)   Bootstrap::config('digest.lookback_days'),
    (int)   Bootstrap::config('digest.top_n')
);

if (!$candidates) {
    echo "Digest: no new matches above threshold today.\n";
    $repo->finishRun($digestRun, 0, 0, 0);
    exit(0);
}

try {
    $mailer = new DigestMailer();
    $resp = $mailer->send($candidates);
    $jobIds = array_column($candidates, 'id');
    $repo->markNotified($jobIds);
    $repo->logEmail(
        $digestRun,
        implode(', ', DigestMailer::recipients(Bootstrap::config('smtp.to'))),
        sprintf('Django Desk — %d matches', count($candidates)),
        $jobIds,
        $resp
    );
    $repo->finishRun($digestRun, 0, 0, count($candidates));
    echo "Digest: emailed " . count($candidates) . " role(s).\n";
} catch (\Throwable $e) {
    $repo->finishRun($digestRun, 0, 0, 0, $e->getMessage());
    Bootstrap::log('error', "Digest failed", ['err' => $e->getMessage()]);
    fwrite(STDERR, "Digest send failed: " . $e->getMessage() . "\n");
    exit(1);
}
