<?php
/**
 * Configuration template.
 * Copy to config.php and fill in real values. config.php is gitignored.
 */

return [
    // Database (cPanel MySQL credentials)
    'db' => [
        'host'     => 'localhost',
        'name'     => 'jonahonx_djdesk',
        'user'     => 'jonahonx_djdesk',
        'password' => 'CHANGE_ME',
        'charset'  => 'utf8mb4',
    ],

    // Brevo SMTP — you already use this for other projects
    'smtp' => [
        'host'     => 'smtp-relay.brevo.com',
        'port'     => 587,
        'username' => 'YOUR_BREVO_LOGIN',
        'password' => 'YOUR_BREVO_SMTP_KEY',
        'from'     => 'jobs@onahjonah.xyz',
        'from_name' => 'Django Desk',
        // One or more recipients. Accepts an array, or a comma-separated string.
        'to'       => ['jonah@onahjonah.xyz', 'onahjonah@gmail.com'],
    ],

    // Dashboard basic-auth — used by public/jobs/index.php
    'auth' => [
        'username' => 'jonah',
        // generate with: php -r "echo password_hash('your-pw', PASSWORD_BCRYPT);"
        'password_hash' => '$2y$10$REPLACE_ME_WITH_BCRYPT_HASH',
    ],

    // Behaviour knobs
    'digest' => [
        'top_n'           => 5,    // how many roles to email per day
        'min_score'       => 5.0,  // skip anything below this
        'priority_score'  => 8.0,  // anything ≥ this is "apply first"
        'lookback_days'   => 7,    // only include jobs fetched in last N days
    ],

    'app' => [
        'base_url'  => 'https://onahjonah.xyz/myjobs',
        'timezone'  => 'Africa/Lagos',
        'log_path'  => __DIR__ . '/../var/log/desk.log',
    ],
];
