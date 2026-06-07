# Django Desk

Daily job-match digest for [onahjonah.xyz](https://onahjonah.xyz). Fetches remote Python/Django roles from RSS feeds and public APIs, scores them against your profile, and emails the top picks at 07:00 Africa/Lagos.

## Stack

- PHP 8.0+ with Composer
- MySQL 5.7+ (cPanel default)
- Brevo SMTP for outbound email
- cPanel cron for scheduling

## Project layout

```
django-desk/
├── composer.json
├── .htaccess                 # blocks src/, sql/, cron/, vendor/ from web
├── config/
│   ├── config.example.php    # template — copy to config.php
│   └── config.php            # gitignored
├── cron/
│   └── daily.php             # cron entry point
├── public/
│   └── jobs/
│       ├── index.php         # dashboard (basic-auth gated)
│       └── .htaccess
├── sql/
│   ├── schema.sql            # tables
│   └── seed.sql              # profile + initial sources
├── src/
│   ├── Bootstrap.php         # autoload + config + DB + log
│   ├── Job.php               # value object
│   ├── JobRepository.php     # data access
│   ├── Scorer.php            # job-vs-profile scoring
│   ├── Email/
│   │   └── DigestMailer.php
│   └── Fetchers/
│       ├── BaseFetcher.php
│       ├── WeWorkRemotelyFetcher.php
│       ├── PythonOrgFetcher.php
│       └── RemotiveFetcher.php
└── var/                      # gitignored; logs land here
```

## Deployment to cPanel

1. **Upload.** Copy the whole `django-desk/` directory somewhere *above* `public_html`. For a cPanel user `jonahonx`, that's typically `/home/jonahonx/django-desk/`. The dashboard lives at `public/jobs/` which we'll symlink into `public_html`.

2. **Install dependencies.** From SSH (or the cPanel Terminal):
   ```bash
   cd /home/jonahonx/django-desk
   composer install --no-dev --optimize-autoloader
   ```
   If your cPanel host doesn't allow SSH, run `composer install` locally and upload the resulting `vendor/` directory.

3. **Create the database.** In cPanel → MySQL Databases:
   - New DB: `jonahonx_djdesk`
   - New user: `jonahonx_djdesk` with a strong password
   - Grant all privileges on the DB to the user
   - Import: `mysql -u jonahonx_djdesk -p jonahonx_djdesk < sql/schema.sql`
   - Then: `mysql -u jonahonx_djdesk -p jonahonx_djdesk < sql/seed.sql`

4. **Configure.**
   ```bash
   cp config/config.example.php config/config.php
   nano config/config.php   # fill in DB creds, Brevo SMTP, basic-auth password hash
   ```
   For the basic-auth hash:
   ```bash
   php -r "echo password_hash('your-password', PASSWORD_BCRYPT) . PHP_EOL;"
   ```

5. **Wire up the dashboard URL.** In cPanel → File Manager, create a symlink:
   ```
   /home/jonahonx/public_html/jobs  →  /home/jonahonx/django-desk/public/jobs
   ```
   (Or use cPanel's "Domains → Document Root" to map a subdomain. If symlinks are disabled on your host, copy `public/jobs/*` into `public_html/jobs/` and edit the `require_once` path in `index.php` to point at the right absolute path.)

   Verify: visit `https://onahjonah.xyz/jobs/` — you should get a browser auth prompt.

6. **Test the cron manually first.**
   ```bash
   php /home/jonahonx/django-desk/cron/daily.php
   ```
   Expected output:
   ```
   Fetch: seen=37 new=37 errors=0
   Scored: 37
   Digest: emailed 5 role(s).
   ```
   Check your inbox. If the email arrived, you're good.

7. **Add the cron job.** cPanel → Cron Jobs → Add New Cron Job:
   ```
   0 7 * * *  /usr/local/bin/php /home/jonahonx/django-desk/cron/daily.php >> /home/jonahonx/django-desk/var/log/cron.log 2>&1
   ```
   Adjust the PHP binary path if your host uses something different (often `/usr/bin/php` or `/opt/cpanel/ea-php82/root/usr/bin/php`).

## Daily operation

- 07:00 Africa/Lagos: cron runs `daily.php`. Logs to `var/log/cron.log`.
- Email arrives in your inbox with top 5 matches scoring ≥ 5.0/10 from the last 7 days.
- Visit `/jobs/` to triage: mark applied, save for later, hide irrelevant. Status updates persist.
- Add or disable sources by editing the `sources` table directly (or build a settings page in Phase 4).

## Tuning the scorer

Open `sql/seed.sql` to see how skill weights are set. To boost or demote a skill:
```sql
UPDATE profile SET skills = JSON_SET(skills, '$.fastapi', 3.0) WHERE id = 1;
```
The next cron run will rescore.

## Roadmap

- **Phase 1 (you are here)**: 3 sources, scoring, email, dashboard.
- **Phase 2**: enable the 3 disabled sources in `sources` table (Django Project, Built with Django, Working Nomads).
- **Phase 3**: add a profile-edit form to the dashboard so you stop editing SQL by hand.
- **Phase 4 (optional)**: send high-scoring (≥9.0) jobs to Claude API for a richer fit analysis + auto-drafted cover-letter intro.

## What it explicitly does NOT do

- **No LinkedIn / Indeed / Glassdoor / Wellfound scraping.** Those boards block scrapers and prohibit it in their ToS. Use them manually via the live search links from the original dashboard.
- **No auto-submitting applications.** Bot-submitted applications have near-zero response rates; the value is in tailored cover letters you write yourself.
- **No headless browser.** Shared cPanel can't run Chromium reliably. All sources are pure HTTP + RSS/JSON.

## Troubleshooting

| Symptom | Likely cause |
|---|---|
| `vendor/autoload.php missing` | Run `composer install` |
| `config/config.php missing` | Copy `config.example.php` and fill in |
| `No profile row` | Run `sql/seed.sql` |
| Cron silent, no email | Check `var/log/cron.log` and `var/log/desk.log`; verify Brevo SMTP creds; check spam folder |
| Dashboard 500 | Check PHP error log via cPanel; most often a path issue with the autoloader |
| Empty digest every morning | All fetched jobs scoring below 5.0 — lower `digest.min_score` in config, or tune scorer weights |
