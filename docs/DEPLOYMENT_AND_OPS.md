# UEMP Deployment, Email Setup & Operations Guide

Complete setup, deployment, email delivery, database migration, testing, and CI reference for the **University Election Management Platform (UEMP)**.

---

## 1. Environment Variable Reference (`.env`)

Copy [`.env.example`](../.env.example) to `.env`. Real OS environment variables always take precedence over `.env` values. **Never commit `.env` to Git.**

| Variable | Default | Description |
| :--- | :--- | :--- |
| `APP_ENV` | `production` | Runtime environment (`production`, `development`). |
| `APP_DEBUG` | `false` | Shows PHP errors/exception details when `true` (**must be `false` in prod**). |
| `BASE_URL` | `""` | Subfolder prefix if not hosted at domain root (e.g., `/uemp`). |
| `APP_URL` | `http://127.0.0.1:8000` | Canonical origin used by `absolute_url()` for verification/reset email links. |
| `APP_TIMEZONE` | `Asia/Dhaka` | Default PHP timezone (`date_default_timezone_set`). |
| `APP_KEY` | `""` | **Required secret** (64-char hex). Derives keys for `vote_receipts`, `election_merkle_roots`, `user_mfa`, and `mail_config_enc`. Generate via `php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"`. |
| `DB_DRIVER` | `pgsql` | Explicit driver: `pgsql` or `sqlite` (never falls back silently). |
| `DB_HOST` | `localhost` | PostgreSQL / Supabase host. |
| `DB_PORT` | `5432` | PostgreSQL port. |
| `DB_NAME` | `postgres` | Database name (`uemp` locally, `postgres` on Supabase). |
| `DB_USER` | `""` | Database username. |
| `DB_PASS` | `""` | Database password. |
| `DB_SSLMODE` | `require` | `verify-full` recommended in prod (`require` / `disable` for local only). |
| `DB_SSLROOTCERT` | `""` | Optional path to CA certificate bundle for `verify-full`. |
| `DB_TIMEOUT` | `5` | Connection timeout in seconds. |
| `TRUSTED_PROXIES` | `""` | Comma-separated reverse proxy IPs allowed to supply `X-Forwarded-For` (empty = trust `REMOTE_ADDR` only). |
| `SESSION_LIFETIME` | `900` | Default inactivity timeout in seconds (overridden by global setting, clamped `60`–`86400`). |
| `HASH_COST` | `12` | `bcrypt` cost factor (clamped `10`–`14`). |
| `MAIL_DRIVER` | `log` | `smtp`, `resend`, `mail`, or `log`. Overridden when encrypted DB config is saved in `/superadmin/settings`. |
| `SMTP_HOST` | `""` | e.g., `smtp-relay.brevo.com`, `smtp.gmail.com`, `smtp.office365.com`. |
| `SMTP_PORT` | `587` | `587` (STARTTLS), `465` (SSL/TLS), or `2525`. |
| `SMTP_USER` | `""` | SMTP login / username. |
| `SMTP_PASS` | `""` | SMTP key / 16-character App Password. |
| `SMTP_ENCRYPTION` | `tls` | `tls` (STARTTLS), `ssl` (implicit TLS), or `none` (local Mailpit only). |
| `SMTP_ALLOW_SELF_SIGNED` | `false` | Keep `false` in production (TLS peer verification stays enforced). |
| `RESEND_API_KEY` | `""` | API key when `MAIL_DRIVER=resend`. |
| `MAIL_FROM` | `no-reply@uemp.edu` | Verified sender email address. |
| `MAIL_FROM_NAME` | `UEMP Electoral Portal` | Sender display name. |

---

## 2. Email Delivery Setup

UEMP supports configuring email **either** via `.env` **or** directly in **`/superadmin/settings` → Email Delivery Setup (SMTP / Resend)** (encrypted in PostgreSQL with **AES-256-GCM** as `settings.mail_config_enc`, taking precedence over `.env`).

### Free-Tier Provider Comparison (No Credit Card Required)

| Provider | Free Cost | Credit Card? | Free Limit | Custom Domain Needed? | Notes |
| :--- | :--- | :---: | :--- | :---: | :--- |
| **Brevo SMTP** | Free forever | **No** | 300 / day | No (optional) | Dedicated SMTP relay (`smtp-relay.brevo.com:587`). Adds `"Sent with Brevo"` footer on free plan. |
| **Gmail (App Password)** | Free | **No** | ~500 / day | No | Fastest setup; sends to any inbox immediately. Requires 2-Step Verification + 16-char App Password. |
| **Resend API** | Free | **No** | 100 / day (3,000 / mo) | Yes (for external recipients) | Uses HTTPS port `443` (works when SMTP ports are blocked). Without a verified domain, sends only to your signup email. |
| **Outlook / M365** | Free (personal) | **No** | Consumer quota | No | Less reliable due to Microsoft restrictions on basic SMTP auth. |

### Option A — Brevo SMTP (Recommended Free Transactional Relay)
1. In Brevo (`app.brevo.com`), click your **account profile / name** (top-right) → **SMTP & API** (or **Settings → SMTP & API**).
2. Stay on the **SMTP** tab (do **not** use the *API Keys* tab).
3. Copy your **SMTP Login** (unique address assigned by Brevo).
4. Click **+ Generate a new SMTP key**, name it (e.g., `UEMP Local`), click **Generate**, and **copy it immediately** (shown only once).
5. Confirm your **From Email Address** is verified under **Senders, Domains & Dedicated IPs → Senders** (your signup email is normally verified by default).
6. In UEMP `/superadmin/settings` → **Email Delivery Setup**, click **Brevo SMTP** (`smtp-relay.brevo.com`, port `587`, `STARTTLS`), enter your **SMTP Login**, **SMTP Key**, verified **From Email Address**, and optional test recipient, then click **Save Mail Settings**.

### Option B — Gmail (App Password)
1. Enable **2-Step Verification** on your Google Account.
2. Create a 16-character **App Password** for `UEMP`.
3. In `/superadmin/settings`, click **Gmail (App Password)** (`smtp.gmail.com`, port `587`, `STARTTLS`), enter your Gmail address for **SMTP Username** and **From Email Address**, paste the 16-char App Password (spaces are stripped automatically), and click **Save Mail Settings**.

### Option C — Resend HTTPS API
1. Create an API key in Resend (`re_...`) and verify your sending domain (or test with your own signup email).
2. In `/superadmin/settings`, click **Resend API**, paste the key, set **From Email Address**, and click **Save Mail Settings**.

### Testing & Queue Verification
- Use **Send Test** on `/superadmin/settings` to send an immediate verification message.
- Check **Pending / Sent / Failed** counters and recent `email_queue` error rows.
- Click **Process Queue** or run `php scripts/cron_send_emails.php` to flush pending/retryable emails.
- Local Docker dev stack includes **Mailpit** (`http://localhost:8025`, SMTP `mailpit:1025`).

---

## 3. Database Setup, Migrations & Seeding

### PostgreSQL / Supabase (Primary)
```bash
psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" -d "$DB_NAME" -f database.sql
php scripts/migrate.php
```
Idempotent migrations in `database/migrations/` run sequentially (`001` through `006`):
1. `001_phase8_baseline_hardening.sql`
2. `002_phase16_email_queue_and_enhancements.sql`
3. `003_phase17_university_edit_and_disqualification.sql`
4. `004_phase18_enterprise_foundation.sql`
5. `005_missing_page_features.sql`
6. `006_dept_overrides_and_university_meta.sql`

### Seeders
- `php database/seed_prod.php` — minimal production baseline.
- `php database/seed_dev.php` — local development seed data (never run in production).

### Explicit SQLite Dev/Test Mode
```bash
php scripts/init_sqlite.php database.sqlite
# Then set DB_DRIVER=sqlite in .env
```

---

## 4. Running Locally & With Docker

### Built-In PHP Dev Server
```bash
php -S 127.0.0.1:8000 router.php
```
Windows XAMPP (if `php` is not on `PATH`):
```powershell
& 'C:\xampp\php\php.exe' -S 127.0.0.1:8000 router.php
```

### Docker Compose (`app` + `postgres:16-alpine` + `mailpit`)
```bash
cp .env.example .env   # set APP_KEY and DB_PASS=change_me_local_only (or customize both)
docker compose up --build -d
```
- Web App: `http://localhost:8000` (Apache + PHP 8.2 with `pdo_pgsql`, `pgsql`, `gd` with JPEG/WebP, `zip`, `intl`, `mbstring`, `opcache`, hardened `uemp-security.ini`)
- Mailpit UI: `http://localhost:8025` (set `MAIL_DRIVER=smtp`, `SMTP_HOST=mailpit`, `SMTP_PORT=1025`, `SMTP_ENCRYPTION=none` to inspect emails locally)

---

## 5. Production Web Server Parity

### Apache
Uses root [`.htaccess`](../.htaccess) plus per-directory `.htaccess` guards in `config/`, `controllers/`, `models/`, `middleware/`, and `views/`.

### Nginx
Nginx ignores `.htaccess`. Start from [`deploy/nginx-uemp.conf.example`](../deploy/nginx-uemp.conf.example) and verify:
- TLS 1.2/1.3 + HTTP→HTTPS `301` redirect + `Strict-Transport-Security`.
- Dotfiles denied (`location ~ /\.`).
- **All internal directories denied** — note: add `database|scripts|docs|lang|deploy` to the internal-directory deny regex alongside `config|controllers|models|middleware|services|views|tests|storage|Logo`!
- Script execution strictly blocked inside `/Public/uploads/`.
- Only `index.php` executed by PHP-FPM (`location ~ \.php$ { deny all; }`).
- `/.well-known/security.txt` and `/favicon.ico` served with `200`.

---

## 6. CLI Workers & Cron Jobs

Every script in `scripts/` enforces `PHP_SAPI === 'cli'` (web requests get `403`):

| Script | Purpose | Recommended Schedule |
| :--- | :--- | :--- |
| `scripts/cron_update_elections.php` | Automated lifecycle window transitions. | `* * * * *` |
| `scripts/cron_send_emails.php` | Dispatches pending/retryable `email_queue` entries. | `*/2 * * * *` |
| `scripts/cron_send_reminders.php` | 24 h and 1 h poll open/close reminders. | `*/15 * * * *` |
| `scripts/cron_cleanup_logs.php` | Prunes `audit_logs` older than `audit_log_retention` days. | `0 3 * * *` |
| `scripts/cron_anonymize_retention.php` | Token/session/sent-email cleanup (`--dry-run` default; pass `--apply`). | `0 4 * * 0` |
| `scripts/migrate.php` | Applies idempotent PostgreSQL migrations. | On deploy |
| `scripts/init_sqlite.php` | Creates clean local SQLite schema file. | On demand |

---

## 7. Automated Testing, Static Analysis & CI

### GitHub Actions ([`.github/workflows/ci.yml`](../.github/workflows/ci.yml))
Runs on pushes to `main`/`master` and pull requests:
1. PHP 8.2 syntax lint across all `*.php` files (`php -l`).
2. Standalone security regression suite: `php tests/security_regression.php` (**45 checks**).
3. JS syntax checks: `node --check assets/js/main.js` and `node --check sw.js`.

### Additional Local Verification Suites
```bash
# DB-backed integration & security suite (self-cleaning; 18 checks)
php tests/integration_security.php

# Model unit suites (71 checks total across 5 files)
php tests/php_runner.php tests/models/test_academic.php
php tests/php_runner.php tests/models/test_user.php
php tests/php_runner.php tests/models/test_election.php
php tests/php_runner.php tests/models/test_message.php
php tests/php_runner.php tests/models/test_notification.php

# Static analysis (PHPStan Level 5 starter — phpstan.neon.dist)
phpstan analyse -c phpstan.neon.dist

# Secret scan (.gitleaks.toml)
gitleaks detect --source . --config .gitleaks.toml

# Python Playwright E2E browser tests
python tests/run_all.py
```

---

## 8. Production Secret & Git Hygiene Checklist
- Rotate database credentials, SMTP/API keys, and privileged account passwords before production launch.
- Ensure `.env`, `credentials.txt`, `database.sqlite`, `config/install.lock`, and `storage/logs/*` remain git-ignored and untracked.
- **Legacy history note:** Early commit `0c41b2c` contained historical local artifacts (`credentials.txt`, `database.sqlite`, `config/install.lock`). Before making any repository public or mirroring it externally, take a verified backup, rotate all exposed secrets, and scrub history with `git-filter-repo` (never force-push without explicit owner approval).
- Back up PostgreSQL and `APP_KEY` separately in encrypted offline storage before every election cycle.
