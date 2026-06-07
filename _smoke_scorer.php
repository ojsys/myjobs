<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Job.php';
require_once __DIR__ . '/src/Scorer.php';

use DjangoDesk\Scorer;

// Fake profile mirroring what seed.sql installs
$profile = [
    'skills' => [
        'python' => 3.0, 'django' => 3.0, 'postgresql' => 2.5,
        'docker' => 2.0, 'rest api' => 2.0, 'react' => 1.5,
        'postgis' => 2.0, 'aws' => 1.5,
    ],
    'blocked_terms' => ['us only', 'us citizen', 'security clearance'],
    'blocked_companies' => [],
    'salary_floor' => 40000,
];

$scorer = new Scorer($profile);

$cases = [
    [
        'name' => 'Perfect EMEA match',
        'job' => [
            'title' => 'Senior Django Engineer',
            'company' => 'Acme EU',
            'location' => 'Remote, Europe',
            'salary_text' => '€60,000 — €80,000',
            'description' => 'We need a senior Python/Django engineer with PostgreSQL, Docker, REST API skills. PostGIS a plus. Fully remote anywhere in EMEA.',
        ],
    ],
    [
        'name' => 'US-only — should auto-block',
        'job' => [
            'title' => 'Senior Django Developer',
            'company' => 'US Corp',
            'location' => 'Remote',
            'salary_text' => '$120,000',
            'description' => 'Requires Python, Django, PostgreSQL. Must be a US citizen with security clearance. US only.',
        ],
    ],
    [
        'name' => 'Junior role — partial block',
        'job' => [
            'title' => 'Junior Python Developer',
            'company' => '',
            'location' => 'Worldwide',
            'salary_text' => '',
            'description' => 'Entry level role for Python. Junior position.',
        ],
    ],
    [
        'name' => 'Geospatial Django (mirrors Picterra-style fit)',
        'job' => [
            'title' => 'Backend Engineer',
            'company' => 'GeoCo',
            'location' => 'Remote (any timezone)',
            'salary_text' => '',
            'description' => 'Build a geospatial ML platform on Python/Django/PostgreSQL with Docker. PostGIS experience essential. Worldwide remote.',
        ],
    ],
    [
        'name' => 'Adjacent: Node/TypeScript',
        'job' => [
            'title' => 'Senior Backend Engineer (Node)',
            'company' => 'Whatever',
            'location' => 'Remote Europe',
            'salary_text' => '€70k',
            'description' => 'TypeScript, Node.js, Postgres. Microservices. We use AWS.',
        ],
    ],
];

foreach ($cases as $c) {
    $r = $scorer->score($c['job']);
    printf("%-50s  → %4.1f/10  %s\n",
        $c['name'],
        $r['score'],
        json_encode($r['components'], JSON_UNESCAPED_SLASHES)
    );
}
