<?php
declare(strict_types=1);

namespace DjangoDesk;

/**
 * Job-vs-profile scoring.
 *
 * Score = weighted sum of components, normalized to 0..10:
 *   - skills:   how many profile skills appear in title+description, weighted (cap 6.0)
 *   - location: remote/EMEA-friendly match (cap 1.5)
 *   - seniority: senior/lead/principal terms match (cap 1.0)
 *   - salary:   floor cleared if extractable (cap 1.0)
 *   - blocker:  any blocked_term in title/desc → score = 0
 */
final class Scorer
{
    public function __construct(private array $profile) {}

    /**
     * @return array{score: float, components: array}
     */
    public function score(array $jobRow): array
    {
        $haystack = mb_strtolower(
            ($jobRow['title'] ?? '') . ' ' .
            ($jobRow['company'] ?? '') . ' ' .
            ($jobRow['location'] ?? '') . ' ' .
            ($jobRow['salary_text'] ?? '') . ' ' .
            ($jobRow['description'] ?? '')
        );

        // Hard block first — auto-zero.
        // Match on word boundaries (like skills below) so "intern" doesn't
        // block "international"/"internal", etc.
        foreach ($this->profile['blocked_terms'] ?? [] as $bad) {
            $bad = mb_strtolower((string) $bad);
            if ($bad === '') continue;
            $pattern = '/\b' . preg_quote($bad, '/') . '\b/u';
            if (preg_match($pattern, $haystack)) {
                return [
                    'score' => 0.0,
                    'components' => ['blocked_by' => $bad],
                ];
            }
        }
        foreach ($this->profile['blocked_companies'] ?? [] as $bad) {
            if (stripos((string) $jobRow['company'], (string) $bad) !== false) {
                return [
                    'score' => 0.0,
                    'components' => ['blocked_company' => $bad],
                ];
            }
        }

        // 1. Skills (cap 6.0)
        $skillScore = 0.0;
        $matched    = [];
        foreach ($this->profile['skills'] ?? [] as $skill => $weight) {
            // word-boundary match on the skill (case-insensitive)
            $pattern = '/\b' . preg_quote(mb_strtolower($skill), '/') . '\b/u';
            if (preg_match($pattern, $haystack)) {
                $skillScore += (float) $weight;
                $matched[]   = $skill;
            }
        }
        $skillScore = min(6.0, $skillScore);

        // 2. Location (cap 1.5)
        $locScore = 0.0;
        $locTerms = [
            'remote'               => 0.7,
            'anywhere'             => 0.8,
            'worldwide'            => 1.0,
            'work from home'       => 0.5,
            'distributed'          => 0.6,
            'emea'                 => 1.5,
            'europe'               => 1.2,
            'africa'               => 1.5,
            'nigeria'              => 1.5,
            'remote-friendly'      => 0.7,
        ];
        foreach ($locTerms as $term => $w) {
            if (str_contains($haystack, $term)) {
                $locScore = max($locScore, $w);
            }
        }
        // Penalise US-only signals that we didn't already auto-block on
        if (preg_match('/\b(us\s+based|united states only|americas only)\b/u', $haystack)) {
            $locScore = max(0.0, $locScore - 1.0);
        }

        // 3. Seniority (cap 1.0)
        $senScore = 0.0;
        foreach (['senior', 'sr.', 'lead', 'staff', 'principal'] as $term) {
            if (str_contains($haystack, $term)) { $senScore = 1.0; break; }
        }

        // 4. Salary (cap 1.0). We don't try to parse — just look for any $ figure.
        // If salary_text is non-empty OR description mentions salary above floor, give credit.
        $salScore = 0.0;
        $floor = (int) ($this->profile['salary_floor'] ?? 0);
        $combined = ($jobRow['salary_text'] ?? '') . ' ' . ($jobRow['description'] ?? '');
        if (preg_match_all('/\$?\s?(\d{2,3})(?:[,\.]?(\d{3}))?\s?(?:k|K|usd|USD|EUR|€|£)?/u', $combined, $m)) {
            foreach ($m[0] as $i => $whole) {
                // Build the number
                $num = (int) $m[1][$i];
                if (!empty($m[2][$i])) {
                    $num = $num * 1000 + (int) $m[2][$i];
                } elseif (stripos($whole, 'k') !== false) {
                    $num *= 1000;
                }
                if ($num >= $floor && $num < 1_000_000) {
                    $salScore = 1.0;
                    break;
                }
            }
        }

        $score = $skillScore + $locScore + $senScore + $salScore;
        // Clamp to 10.0 (we cap components but be defensive)
        $score = round(min(10.0, max(0.0, $score)), 2);

        return [
            'score' => $score,
            'components' => [
                'skills'    => round($skillScore, 2),
                'location'  => round($locScore, 2),
                'seniority' => round($senScore, 2),
                'salary'    => round($salScore, 2),
                'matched_skills' => $matched,
            ],
        ];
    }
}
