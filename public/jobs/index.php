<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/Bootstrap.php';

use DjangoDesk\Bootstrap;

Bootstrap::init();

// ---- Basic auth ----
$auth = Bootstrap::config('auth');
if (
    !isset($_SERVER['PHP_AUTH_USER']) ||
    $_SERVER['PHP_AUTH_USER'] !== $auth['username'] ||
    !password_verify((string) ($_SERVER['PHP_AUTH_PW'] ?? ''), $auth['password_hash'])
) {
    header('WWW-Authenticate: Basic realm="Django Desk"');
    http_response_code(401);
    exit('Authentication required.');
}

$pdo = Bootstrap::db();

// ---- Handle status updates ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['action'])) {
    $id = (int) ($_POST['id'] ?? 0);
    $allowed = ['new','saved','applied','interview','rejected','closed','hidden'];
    $newStatus = in_array($_POST['action'], $allowed, true) ? $_POST['action'] : null;
    if ($id > 0 && $newStatus !== null) {
        $stmt = $pdo->prepare("UPDATE jobs SET status = :s WHERE id = :id");
        $stmt->execute([':s' => $newStatus, ':id' => $id]);
    }
    header('Location: ' . $_SERVER['REQUEST_URI']);
    exit;
}

// ---- Filters ----
$status   = $_GET['status']   ?? 'new';
$minScore = isset($_GET['min']) ? (float) $_GET['min'] : 0;
$query    = trim((string) ($_GET['q'] ?? ''));

$where = ['1=1'];
$bind  = [];
if ($status !== 'all') { $where[] = 'j.status = :st'; $bind[':st'] = $status; }
if ($minScore > 0)      { $where[] = 'j.score >= :ms'; $bind[':ms'] = $minScore; }
if ($query !== '') {
    $where[] = '(j.title LIKE :q OR j.company LIKE :q OR j.description LIKE :q)';
    $bind[':q'] = '%' . $query . '%';
}
$sql = "SELECT j.*, s.name AS source_name
        FROM jobs j JOIN sources s ON s.id = j.source_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY j.score DESC, j.fetched_at DESC
        LIMIT 200";
$stmt = $pdo->prepare($sql);
$stmt->execute($bind);
$rows = $stmt->fetchAll();

// ---- Counts for the status tabs ----
$counts = [];
foreach ($pdo->query("SELECT status, COUNT(*) c FROM jobs GROUP BY status") as $r) {
    $counts[$r['status']] = (int) $r['c'];
}

$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
?><!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Django Desk · Dashboard</title>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@500;700&family=Inter+Tight:wght@400;500;600&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet">
<style>
  :root{--ink:#0f1419;--paper:#faf8f4;--paper2:#f2efe8;--rule:#d8d3c7;--muted:#5a5549;--accent:#8a2a1e;--hi:#2d5a3d;--mid:#b8751a}
  *{box-sizing:border-box;margin:0;padding:0}
  body{font:14px/1.5 'Inter Tight',sans-serif;color:var(--ink);background:var(--paper);padding:24px}
  .page{max-width:1380px;margin:0 auto}
  h1{font:700 28px 'Fraunces',serif;letter-spacing:-.02em}
  h1 em{font-style:italic;color:var(--accent)}
  .masthead{border-top:3px solid var(--ink);border-bottom:1px solid var(--ink);padding:18px 0 14px;margin-bottom:18px;display:flex;justify-content:space-between;align-items:baseline}
  .meta{font:500 11px 'JetBrains Mono',monospace;letter-spacing:.08em;text-transform:uppercase;color:var(--muted)}
  .tabs{display:flex;gap:0;border-bottom:1px solid var(--ink);margin-bottom:16px;flex-wrap:wrap}
  .tabs a{font:500 12px 'JetBrains Mono',monospace;letter-spacing:.06em;text-transform:uppercase;padding:10px 14px;text-decoration:none;color:var(--muted);border-bottom:2px solid transparent}
  .tabs a.active{color:var(--ink);border-bottom-color:var(--accent)}
  .tabs a span{font-family:'Fraunces',serif;font-style:italic;text-transform:none;letter-spacing:0;margin-left:4px;color:var(--muted)}
  form.filters{display:flex;gap:8px;margin-bottom:18px;align-items:center}
  form.filters input,form.filters select{font:14px/1 'Inter Tight',sans-serif;padding:8px 10px;border:1px solid var(--rule);background:var(--paper)}
  form.filters button{font:600 11px 'JetBrains Mono',monospace;letter-spacing:.08em;text-transform:uppercase;padding:9px 14px;background:var(--ink);color:#fff;border:none;cursor:pointer}
  table{width:100%;border-collapse:collapse;font-size:13px}
  th{text-align:left;font:500 10px 'JetBrains Mono',monospace;letter-spacing:.08em;text-transform:uppercase;color:var(--muted);padding:10px 8px 10px 0;border-bottom:1.5px solid var(--ink)}
  td{padding:12px 8px 12px 0;vertical-align:top;border-bottom:1px solid var(--rule)}
  tr:hover{background:var(--paper2)}
  .title{font:500 14px 'Fraunces',serif;line-height:1.3;margin-bottom:3px}
  .title a{color:var(--ink);text-decoration:none;border-bottom:1px solid transparent}
  .title a:hover{border-bottom-color:var(--accent);color:var(--accent)}
  .sub{font-size:12px;color:var(--muted)}
  .fit{font:500 16px 'Fraunces',serif}
  .fit.hi{color:var(--hi)} .fit.mid{color:var(--mid)} .fit.lo{color:var(--muted)}
  .actions{display:flex;gap:4px;flex-wrap:wrap}
  .actions button{font:500 10px 'JetBrains Mono',monospace;letter-spacing:.04em;text-transform:uppercase;padding:5px 8px;background:var(--paper2);border:1px solid var(--rule);cursor:pointer;color:var(--ink)}
  .actions button:hover{background:var(--ink);color:#fff}
  .actions form{display:inline}
  .tag{display:inline-block;font:500 10px 'JetBrains Mono',monospace;padding:2px 6px;background:var(--paper2);border:1px solid var(--rule);margin:0 2px 2px 0}
  .empty{padding:40px;text-align:center;color:var(--muted);font-style:italic;font-family:'Fraunces',serif}
</style></head><body><div class="page">

<div class="masthead">
  <h1>The <em>Django</em> Desk</h1>
  <div class="meta">Dashboard · <?= date('D j M Y H:i') ?></div>
</div>

<div class="tabs">
  <?php foreach (['new','saved','applied','interview','rejected','hidden','all'] as $t):
    $count = $t === 'all' ? array_sum($counts) : ($counts[$t] ?? 0); ?>
    <a class="<?= $status === $t ? 'active' : '' ?>"
       href="?status=<?= $t ?>"><?= $t ?><span><?= $count ?></span></a>
  <?php endforeach; ?>
</div>

<form class="filters" method="get">
  <input type="hidden" name="status" value="<?= $h($status) ?>">
  <input type="text" name="q" placeholder="Search title, company, description…" value="<?= $h($query) ?>">
  <select name="min">
    <option value="0">All scores</option>
    <option value="5" <?= $minScore == 5 ? 'selected' : '' ?>>≥ 5.0</option>
    <option value="7" <?= $minScore == 7 ? 'selected' : '' ?>>≥ 7.0</option>
    <option value="8" <?= $minScore == 8 ? 'selected' : '' ?>>≥ 8.0 (apply first)</option>
  </select>
  <button type="submit">Filter</button>
</form>

<?php if (!$rows): ?>
  <div class="empty">No roles match the current filters.</div>
<?php else: ?>
<table>
  <thead><tr>
    <th style="width:48px">Fit</th>
    <th>Role &amp; Company</th>
    <th style="width:160px">Location</th>
    <th style="width:120px">Source</th>
    <th style="width:90px">Posted</th>
    <th style="width:200px">Actions</th>
  </tr></thead>
  <tbody>
  <?php foreach ($rows as $r):
    $score = (float) $r['score'];
    $cls = $score >= 8 ? 'hi' : ($score >= 7 ? 'mid' : 'lo');
    $tags = json_decode($r['tags'] ?? '[]', true) ?? [];
  ?>
  <tr>
    <td><span class="fit <?= $cls ?>"><?= number_format($score, 1) ?></span></td>
    <td>
      <div class="title"><a href="<?= $h($r['url']) ?>" target="_blank" rel="noopener"><?= $h($r['title']) ?></a></div>
      <div class="sub"><?= $h($r['company'] ?: '—') ?><?= $r['salary_text'] ? ' · ' . $h($r['salary_text']) : '' ?></div>
      <?php if ($tags): ?><div style="margin-top:4px"><?php foreach (array_slice($tags, 0, 5) as $t): ?><span class="tag"><?= $h($t) ?></span><?php endforeach; ?></div><?php endif; ?>
    </td>
    <td class="sub"><?= $h($r['location'] ?: '—') ?></td>
    <td class="sub"><?= $h($r['source_name']) ?></td>
    <td class="sub"><?= $r['posted_at'] ? date('j M', strtotime($r['posted_at'])) : '—' ?></td>
    <td><div class="actions">
      <?php foreach (['saved','applied','rejected','hidden'] as $next): if ($next === $r['status']) continue; ?>
        <form method="post"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="action" value="<?= $next ?>"><button type="submit"><?= $next ?></button></form>
      <?php endforeach; ?>
    </div></td>
  </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>

</div></body></html>
