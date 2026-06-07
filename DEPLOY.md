# Deploying Django Desk to onahjonah.xyz/myjobs (Hostinger)

Target outcome:
- Dashboard at **https://onahjonah.xyz/myjobs** (basic-auth gated)
- Daily 07:00 Africa/Lagos digest emailed to **jonah@onahjonah.xyz** and **onahjonah@gmail.com**
- Outbound mail via **Brevo SMTP**

> These steps use cPanel terminology (as on your plan). Where Hostinger's **hPanel**
> differs, a `hPanel:` note is given. Anything in `UPPER_CASE` is a placeholder —
> replace it. Find your home dir + user with `echo $HOME` and `whoami` over SSH.

---

## 0. Prerequisites checklist

- [ ] SSH or Terminal access (cPanel → Terminal, or hPanel → Advanced → SSH Access)
- [ ] PHP 8.0+ selected for the account (cPanel → MultiPHP Manager / hPanel → PHP Configuration)
- [ ] A Brevo account with a verified sender on `onahjonah.xyz` and an SMTP key
- [ ] Access to DNS for `onahjonah.xyz` (for SPF/DKIM — needed so Gmail accepts the mail)

---

## 1. Put the code on the server (above the web root)

Upload/clone the `django-desk/` folder **above** `public_html` so the source is never
web-served. Assuming home is `/home/USER`:

```bash
cd /home/USER
# via git:
git clone YOUR_REPO_URL django-desk
# …or upload the folder with cPanel File Manager / SFTP to /home/USER/django-desk
```

You should end up with `/home/USER/django-desk/` containing `src/`, `cron/`, `public/`, `sql/`, etc.

---

## 2. Install PHP dependencies

```bash
cd /home/USER/django-desk
composer install --no-dev --optimize-autoloader
```

No Composer on the host? Run that command locally and upload the resulting `vendor/`
directory to `/home/USER/django-desk/vendor/`. (It is gitignored, so it won't come from git.)

Verify: `test -f vendor/autoload.php && echo OK`

---

## 3. Create the MySQL database

cPanel → **MySQL Databases** (hPanel → **Databases → Management**):

1. Create database: `USER_djdesk`
2. Create user: `USER_djdesk` with a strong password — **save it**
3. Add the user to the database with **ALL PRIVILEGES**

Then import schema + seed over SSH:

```bash
cd /home/USER/django-desk
mysql -u USER_djdesk -p USER_djdesk < sql/schema.sql
mysql -u USER_djdesk -p USER_djdesk < sql/seed.sql
```

> The seed installs your profile. Note: the block-list no longer excludes
> `junior` / `entry level` / `intern`, so internship and entry-level roles will
> now appear in the digest.

Sanity check:
```bash
mysql -u USER_djdesk -p USER_djdesk -e "SELECT full_name FROM profile; SELECT code,enabled FROM sources;"
```

---

## 4. Brevo SMTP + DNS (so Gmail doesn't junk it)

1. Brevo → **Senders, Domains & Dedicated IPs**:
   - Verify the sender `jobs@onahjonah.xyz`.
   - Authenticate the **domain** `onahjonah.xyz` — Brevo gives you DKIM + SPF records.
2. Add those records in your DNS (cPanel → Zone Editor / hPanel → DNS Zone):
   - **SPF** (TXT): include Brevo, e.g. `v=spf1 include:spf.brevo.com ~all`
     (merge with any existing SPF — you may only have one SPF record).
   - **DKIM** (TXT): the `mail._domainkey…` record Brevo provides.
3. Brevo → **SMTP & API → SMTP**: copy the **login** and generate an **SMTP key**.

> Sending the digest to the external address `onahjonah@gmail.com` is fine via Brevo.
> SPF+DKIM on `onahjonah.xyz` is what keeps it out of spam.

---

## 5. Create the config file

```bash
cd /home/USER/django-desk
cp config/config.example.php config/config.php
```

Edit `config/config.php` and fill in real values. It should look like:

```php
<?php
return [
    'db' => [
        'host'     => 'localhost',
        'name'     => 'USER_djdesk',
        'user'     => 'USER_djdesk',
        'password' => 'YOUR_DB_PASSWORD',
        'charset'  => 'utf8mb4',
    ],
    'smtp' => [
        'host'      => 'smtp-relay.brevo.com',
        'port'      => 587,
        'username'  => 'YOUR_BREVO_LOGIN',
        'password'  => 'YOUR_BREVO_SMTP_KEY',
        'from'      => 'jobs@onahjonah.xyz',
        'from_name' => 'Django Desk',
        // Both recipients — already wired for multi-recipient delivery:
        'to'        => ['jonah@onahjonah.xyz', 'onahjonah@gmail.com'],
    ],
    'auth' => [
        'username'      => 'jonah',
        'password_hash' => 'PASTE_BCRYPT_HASH_FROM_STEP_6',
    ],
    'digest' => [
        'top_n'          => 5,
        'min_score'      => 5.0,
        'priority_score' => 8.0,
        'lookback_days'  => 7,
    ],
    'app' => [
        'base_url' => 'https://onahjonah.xyz/myjobs',
        'timezone' => 'Africa/Lagos',
        'log_path' => __DIR__ . '/../var/log/desk.log',
    ],
];
```

`config.php` is gitignored — it stays only on the server.

---

## 6. Generate the dashboard password hash

```bash
php -r "echo password_hash('YOUR_DASHBOARD_PASSWORD', PASSWORD_BCRYPT) . PHP_EOL;"
```

Paste the output into `auth.password_hash` in `config/config.php`.

---

## 7. Expose the dashboard at /myjobs (symlink)

The dashboard lives at `public/jobs/` and finds the app two directories up, so it must
be reached through a **symlink** (don't copy the folder).

```bash
ln -s /home/USER/django-desk/public/jobs /home/USER/public_html/myjobs
```

Visit **https://onahjonah.xyz/myjobs** → you should get a browser auth prompt, then the dashboard.

**If symlinks are disabled on your plan** (some Hostinger shared plans):
copy the dashboard in and fix its include path:
```bash
mkdir -p /home/USER/public_html/myjobs
cp public/jobs/index.php public/jobs/.htaccess /home/USER/public_html/myjobs/
```
then edit the first `require_once` in `public_html/myjobs/index.php` to an absolute path:
```php
require_once '/home/USER/django-desk/src/Bootstrap.php';
```

> `public/jobs/.htaccess` force-redirects to HTTPS and blocks stray files; it travels with
> the symlink/copy automatically.

---

## 8. Test the cron manually (before scheduling)

```bash
php /home/USER/django-desk/cron/daily.php
```

Expected output (numbers vary):
```
Fetch: seen=64 new=64 errors=0
Scored: 64
Digest: emailed 5 role(s).
```

Then **check both inboxes** — jonah@onahjonah.xyz and onahjonah@gmail.com (look in
Gmail's Spam/Promotions on the first send). If something fails, see Troubleshooting.

---

## 9. Schedule the daily cron

⚠️ **Timezone:** cron fires on **server time**, but you want 07:00 **Africa/Lagos** (UTC+1).
Check the server clock first:

```bash
date
```

- If the server is **UTC**, schedule **06:00 UTC** (= 07:00 Lagos).
- If the server is already on Lagos time, use 07:00.

cPanel → **Cron Jobs** (hPanel → **Advanced → Cron Jobs**) → Add New:

```
0 6 * * *  /usr/local/bin/php /home/USER/django-desk/cron/daily.php >> /home/USER/django-desk/var/log/cron.log 2>&1
```

> Confirm the PHP binary path — it's often `/usr/local/bin/php`, sometimes
> `/usr/bin/php` or `/opt/cpanel/ea-php80/root/usr/bin/php`. Find it with `which php`.
> Adjust the `6` to match your server-vs-Lagos offset from `date` above.

---

## 10. Post-deploy verification

- [ ] `https://onahjonah.xyz/myjobs` prompts for auth and loads the dashboard
- [ ] Manual `cron/daily.php` run emails **both** addresses
- [ ] `var/log/desk.log` and `var/log/cron.log` are being written
- [ ] Source files are NOT web-reachable: `https://onahjonah.xyz/myjobs/../src/` etc. should 403/404
- [ ] Tomorrow morning: the scheduled digest arrives ~07:00 Lagos

---

## Troubleshooting

| Symptom | Likely cause / fix |
|---|---|
| `vendor/autoload.php missing` | Run `composer install` (Step 2) or upload `vendor/` |
| `config/config.php missing` | You skipped Step 5 |
| `No profile row` | Re-run `sql/seed.sql` (Step 3) |
| Dashboard 401 loops | Wrong `auth.username` or bad bcrypt hash — regenerate (Step 6) |
| Dashboard 500 | Path issue: confirm the symlink target, or the absolute `require_once` in the copy fallback |
| Email never arrives | Check `var/log/desk.log`; verify Brevo login/key; confirm SPF+DKIM (Step 4); check Gmail spam |
| Mail only to one address | Confirm `smtp.to` is the array form in `config.php` |
| Cron silent | Wrong PHP path or TZ offset — re-check Step 9; read `var/log/cron.log` |
| Empty digest daily | All jobs scored < 5.0 — lower `digest.min_score` or tune scorer weights |
```
