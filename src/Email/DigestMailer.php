<?php
declare(strict_types=1);

namespace DjangoDesk\Email;

use DjangoDesk\Bootstrap;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

final class DigestMailer
{
    /**
     * @param array $jobs rows from JobRepository::digestCandidates()
     * @return string|null SMTP response on success, throws on failure
     */
    public function send(array $jobs): ?string
    {
        if (!$jobs) return null;

        $cfg      = Bootstrap::config('smtp');
        $priority = (float) Bootstrap::config('digest.priority_score');

        $subject = sprintf(
            'Django Desk — %d new match%s · %s',
            count($jobs),
            count($jobs) === 1 ? '' : 'es',
            date('D j M')
        );

        $html = $this->renderHtml($jobs, $priority);
        $text = $this->renderPlainText($jobs);

        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = $cfg['host'];
            $mail->SMTPAuth   = true;
            $mail->Username   = $cfg['username'];
            $mail->Password   = $cfg['password'];
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = (int) $cfg['port'];
            $mail->CharSet    = 'UTF-8';

            $mail->setFrom($cfg['from'], $cfg['from_name']);
            foreach (self::recipients($cfg['to']) as $addr) {
                $mail->addAddress($addr);
            }
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $html;
            $mail->AltBody = $text;

            $mail->send();
            return 'OK · ' . substr($mail->ErrorInfo ?: 'sent', 0, 200);
        } catch (Exception $e) {
            throw new \RuntimeException(
                "SMTP failure: " . ($mail->ErrorInfo ?: $e->getMessage())
            );
        }
    }

    /**
     * Normalize the configured recipient(s) to a list of addresses.
     * Accepts an array of addresses or a comma-separated string.
     *
     * @return string[]
     */
    public static function recipients(array|string $to): array
    {
        $list = is_array($to) ? $to : explode(',', $to);
        $list = array_filter(array_map('trim', $list), fn($a) => $a !== '');
        return array_values($list);
    }

    private function renderHtml(array $jobs, float $priority): string
    {
        ob_start();
        $base = htmlspecialchars(Bootstrap::config('app.base_url'), ENT_QUOTES);
        ?>
<!doctype html>
<html><body style="margin:0;padding:0;background:#faf8f4;font-family:Georgia,serif;color:#0f1419">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#faf8f4;padding:32px 0">
<tr><td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="background:#fff;border:1px solid #d8d3c7">
<tr><td style="padding:24px 28px;border-bottom:3px solid #0f1419">
  <div style="font:11px/1 'Courier New',monospace;letter-spacing:.1em;color:#5a5549;text-transform:uppercase">Edition · <?= date('D j M Y') ?></div>
  <div style="font:700 28px/1 Georgia,serif;letter-spacing:-.02em;margin-top:6px">The <em style="color:#8a2a1e">Django</em> Desk</div>
  <div style="font:13px/1.4 Georgia,serif;color:#5a5549;margin-top:8px">
    <?= count($jobs) ?> new role<?= count($jobs) === 1 ? '' : 's' ?> match your profile this morning.
  </div>
</td></tr>
<?php foreach ($jobs as $i => $j):
    $isPriority = ((float) $j['score']) >= $priority;
    $url = htmlspecialchars($j['url'], ENT_QUOTES);
    $title = htmlspecialchars($j['title']);
    $company = htmlspecialchars($j['company']);
    $location = htmlspecialchars($j['location']);
    $sal = htmlspecialchars($j['salary_text']);
    $source = htmlspecialchars($j['source_name']);
    $matched = $j['score_components']['matched_skills'] ?? [];
    $posted = $j['posted_at'] ? date('j M', strtotime($j['posted_at'])) : '—';
?>
<tr><td style="padding:18px 28px;border-bottom:1px solid #d8d3c7">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
    <td style="vertical-align:top;width:36px;font:italic 18px Georgia,serif;color:#5a5549">
      <?= sprintf('%02d', $i + 1) ?>
    </td>
    <td style="vertical-align:top;padding-left:8px">
      <div style="font:500 16px/1.3 Georgia,serif;margin-bottom:4px">
        <a href="<?= $url ?>" style="color:#0f1419;text-decoration:none;border-bottom:1px solid #8a2a1e"><?= $title ?></a>
      </div>
      <div style="font:12px/1.4 'Helvetica Neue',Arial,sans-serif;color:#5a5549;margin-bottom:8px">
        <?= $company ?: '<em>company not stated</em>' ?>
        <?php if ($location): ?> · <?= $location ?><?php endif; ?>
        <?php if ($sal): ?> · <?= $sal ?><?php endif; ?>
        · <?= $source ?> · posted <?= $posted ?>
      </div>
      <?php if ($matched): ?>
      <div style="font:11px/1.4 'Courier New',monospace;color:#8a2a1e;margin-bottom:10px">
        Matches: <?= htmlspecialchars(implode(' · ', array_slice($matched, 0, 6))) ?>
      </div>
      <?php endif; ?>
      <div>
        <a href="<?= $url ?>" style="display:inline-block;font:600 11px/1 'Helvetica Neue',Arial,sans-serif;letter-spacing:.06em;text-transform:uppercase;padding:8px 14px;background:<?= $isPriority ? '#8a2a1e' : '#0f1419' ?>;color:#fff;text-decoration:none">
          <?= $isPriority ? 'Apply →' : 'Open →' ?>
        </a>
        <span style="font:italic 13px/1 Georgia,serif;color:#5a5549;margin-left:12px">
          fit <?= number_format((float) $j['score'], 1) ?>/10
        </span>
      </div>
    </td>
  </tr></table>
</td></tr>
<?php endforeach; ?>
<tr><td style="padding:18px 28px;background:#f2efe8;font:11px/1.5 'Helvetica Neue',Arial,sans-serif;color:#5a5549">
  See the full backlog at <a href="<?= $base ?>/" style="color:#8a2a1e">onahjonah.xyz/myjobs</a> · Manage profile + sources from the dashboard
</td></tr>
</table>
</td></tr>
</table>
</body></html>
        <?php
        return (string) ob_get_clean();
    }

    private function renderPlainText(array $jobs): string
    {
        $out = "THE DJANGO DESK — " . date('D j M Y') . "\n";
        $out .= str_repeat('=', 50) . "\n\n";
        $out .= count($jobs) . " new role(s) match your profile.\n\n";
        foreach ($jobs as $i => $j) {
            $out .= sprintf("%02d. %s\n", $i + 1, $j['title']);
            $out .= "    " . trim($j['company'] . ' · ' . $j['location'], ' ·') . "\n";
            $out .= "    fit " . number_format((float) $j['score'], 1) . "/10";
            if ($j['salary_text']) $out .= " · " . $j['salary_text'];
            $out .= "\n    " . $j['url'] . "\n\n";
        }
        $out .= "—\nManage at " . Bootstrap::config('app.base_url') . "/\n";
        return $out;
    }
}
