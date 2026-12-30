# UEMP Election-Day & Operations Incident Runbook

Actionable procedures for diagnosing and resolving production incidents during university elections.

---

## 1. Database Outage
- **Expected behavior:** `config/database.php` fails closed with HTTP `503` (never falls back to SQLite).
- **Check:**
  - `GET /api/health` returns `503` (`"status": "degraded"`) while DB is down and `200` (`"status": "healthy"`) once recovered.
  - Inspect `storage/logs/php_errors.log` using the `X-Request-Id` response header.
- **Action:**
  1. Verify PostgreSQL / Supabase reachability, connection pooler limits, TLS CA cert (`DB_SSLROOTCERT`), and credentials in `.env`.
  2. Do **not** restore stale backups over live votes.
  3. Confirm recovery via `GET /api/health` and `GET /api/elections`.

---

## 2. Suspected Vote or Tally Anomaly
- **Check:** Run the live SQL integrity audit at `/commissioner/dashboard?verify_election_id=<ID>`.
- **Action:**
  1. Result certification is automatically blocked if `votes`, `vote_logs`, `vote_receipts`, or `candidates.votes_count` drift.
  2. Inspect `/admin/audit_logs` for unauthorized transitions, role changes, or suspicious IP clusters.
  3. Compare the published Merkle root (`GET /api/bulletin_board?election_id=<ID>`) against the archived root recorded after poll closure.
  4. Never run manual `UPDATE`/`DELETE` queries on `votes`, `vote_logs`, or `vote_receipts`.

---

## 3. Email Delivery Outage (Brevo / Gmail / Outlook / Resend)
- **Check:**
  1. Open `/superadmin/settings` → **Email Delivery Setup (SMTP / Resend)**.
  2. Check the status badge (`SMTP (...)`, `Resend HTTPS API`, or `Log-Only (Not Sending)`).
  3. Inspect **Pending / Sent / Failed** counters and the recent `email_queue` error column.
- **Common Causes & Fixes:**
  - **Still `Log-Only`:** No SMTP or Resend credentials saved yet (`.env` defaults to `log`). Select a preset (**Brevo SMTP**, **Gmail**, **Outlook / M365**, or **Resend API**), enter credentials, and click **Save Mail Settings**.
  - **Brevo SMTP auth/sender error:** Verify you used the **SMTP Login** + generated **SMTP Key** (from *SMTP & API → SMTP tab*, **not** an API key and **not** your account password) and that `From Email Address` is verified under *Senders, Domains & Dedicated IPs*. Check Brevo's dashboard for any new-account activation banner.
  - **Gmail auth error:** Confirm 2-Step Verification is enabled and you entered a 16-character **App Password** (spaces are stripped automatically).
  - **Resend `403` / unverified recipient:** Without verifying a custom domain, Resend free tier only delivers to your own signup email address.
  - **Port 587 blocked by host firewall:** Switch to port `465` (`SSL/TLS`) or switch Transport Driver to **Resend HTTPS API** (`443`).
  - **Backlogged queue:** Click **Process Queue** or run `php scripts/cron_send_emails.php` via CLI.

---

## 4. Credential, MFA, or Session Compromise
- **Single-user compromise:**
  1. Revoke the affected user's active sessions via `/admin/sessions`.
  2. Trigger a password reset via `/auth/forgot_password`.
  3. Have the user re-enroll TOTP MFA under **Profile → Two-Factor Authentication**.
- **MFA lockout (lost authenticator device):**
  1. User can consume one of their 8 single-use **recovery codes** on `/auth/mfa_verify`.
  2. If 5 wrong codes occur, the login challenge locks out — wait for the 5-minute TTL to expire and start a fresh login.
  3. If all recovery codes are lost, a verified DB/system administrator may clear the user's `user_mfa` row **only** after out-of-band identity verification, then require immediate re-enrollment.
- **Server secret exposure (`.env` / `APP_KEY` / DB password):**
  1. Rotate database passwords and SMTP/Resend keys immediately.
  2. **Important `APP_KEY` caveat:** Rotating `APP_KEY` invalidates verification of previously issued `vote_receipts` (`:receipt`), invalidates stored `election_merkle_roots` HMAC signatures (`:merkle`), breaks decryption of existing `user_mfa` secrets (`:mfa`), and requires re-entering SMTP/Resend credentials (`:mail_config`). Plan rotation carefully during maintenance windows and re-publish affected config.

---

## 5. Emergency Maintenance / Pause
- **Action:** Set `maintenance_mode` to `on` in `/superadmin/settings` and set a clear `maintenance_message`.
  - `super_admin` and `/auth/login?portal=admin` remain accessible so staff can investigate and recover safely.
- **Verify:** Non-admin routes display the maintenance banner while `/api/health` continues returning DB status.

---

## 6. Post-Election Archiving
1. Verify integrity audit passes on `/commissioner/dashboard?verify_election_id=<ID>`.
2. Export the Certified Result Sheet CSV from `/commissioner/export_certified_results?election_id=<ID>` (records canonical SHA-256 hash).
3. Publish the Merkle root via `POST /admin/publish_merkle_root` and archive the root + `leaf_count` externally from `GET /api/bulletin_board?election_id=<ID>` (also visible on `/pages/audit_registry`).
4. Transition election status to `result_publication` and later `archive`.
5. Run retention cleanup in **dry-run** first:
   ```bash
   php scripts/cron_anonymize_retention.php
   # Only after reviewing eligible counts:
   php scripts/cron_anonymize_retention.php --apply
   ```

---

## 7. Scheduled CLI Cron Jobs
All scripts under `scripts/` enforce `PHP_SAPI === 'cli'` and return HTTP `403` if requested over the web.

```cron
# Election lifecycle window transitions (every minute)
* * * * * php /var/www/html/scripts/cron_update_elections.php

# Email queue dispatcher & retries (every 2 minutes)
*/2 * * * * php /var/www/html/scripts/cron_send_emails.php

# 24h & 1h poll open/close reminders (every 15 minutes)
*/15 * * * * php /var/www/html/scripts/cron_send_reminders.php

# Prune expired audit_logs per audit_log_retention setting (daily 03:00)
0 3 * * * php /var/www/html/scripts/cron_cleanup_logs.php

# Data retention & token hygiene — review dry-run before enabling --apply (weekly Sun 04:00)
0 4 * * 0 php /var/www/html/scripts/cron_anonymize_retention.php --apply
```

---

## 8. Pre-Election Readiness Checklist
- [ ] `GET /api/health` returns `200` (`healthy`) with `DB_DRIVER=pgsql` and `APP_DEBUG=false`.
- [ ] Test email succeeds from `/superadmin/settings` (`email_queue` shows `sent`).
- [ ] `cron_update_elections.php` and `cron_send_emails.php` are active and running cleanly.
- [ ] `php tests/security_regression.php` passes (`45/45`) and `php tests/integration_security.php` passes (`18/18`).
- [ ] HTTPS + HSTS active, `POST` body logging disabled, and `/Public/uploads/` PHP execution denied.
- [ ] `/.well-known/security.txt` and `/favicon.ico` return `200`.
- [ ] Backup of DB and `APP_KEY` verified offline prior to poll opening.
