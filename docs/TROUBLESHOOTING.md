# UEMP Troubleshooting & FAQ

Fast symptom → cause → fix index for real errors encountered in local development (Windows/XAMPP, Linux, Docker) and production (Supabase / PostgreSQL).

---

## 1. Database & Supabase Issues

| Symptom | Likely Cause | Fix |
| :--- | :--- | :--- |
| **`HTTP 503` / `GET /api/health` returns `"status": "degraded"`** | `DB_DRIVER=pgsql` cannot reach PostgreSQL/Supabase (UEMP fails closed by design). | Check `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, firewall/internet access, and Supabase pooler status. |
| **SSL verification error against Supabase** | Missing CA bundle on Windows/PHP or wrong `DB_SSLMODE`. | Verify `DB_SSLROOTCERT` points to a valid CA bundle (on XAMPP, e.g., `C:\xampp\apache\bin\curl-ca-bundle.crt`), or confirm Supabase pooler TLS settings. |
| **SQLite dev mode fails on missing tables** | `database.sqlite` not initialized. | Run `php scripts/init_sqlite.php database.sqlite` and verify `DB_DRIVER=sqlite` in `.env`. |
| **Migration fails with duplicate object** | Old partial schema without `IF NOT EXISTS`. | Run `php scripts/migrate.php` — migrations `001`–`006` are idempotent and safe to re-run. |

---

## 2. Email Delivery Issues (Brevo, Gmail, Outlook, Resend)

| Symptom | Likely Cause | Fix |
| :--- | :--- | :--- |
| **Status badge says `Log-Only (Not Sending)`** | No active SMTP or Resend config saved in `/superadmin/settings` or `.env`. | Choose **Brevo SMTP**, **Gmail (App Password)**, **Outlook / M365**, or **Resend API** in `/superadmin/settings`, save credentials, and click **Send Test**. |
| **Brevo SMTP authentication failed (`535` / `AUTH failed`)** | Used Brevo account password or REST **API key** instead of **SMTP Key**, or wrong SMTP login email. | Open Brevo → **SMTP & API → SMTP tab**. Copy the unique **SMTP Login** and generate a new **SMTP Key** (not API key). |
| **Brevo accepts message but inbox never receives it / sender rejected** | `From Email Address` not verified in Brevo, or new free account still pending activation. | Verify sender under **Senders, Domains & Dedicated IPs → Senders** and check Brevo dashboard banners + recipient Spam/Junk folder. |
| **Gmail `SMTP authentication failed`** | Using regular Gmail password instead of an App Password, or 2-Step Verification off. | Enable 2-Step Verification and generate a 16-character **App Password** (spaces are stripped automatically by `MailService`). |
| **Resend HTTP `403` when sending to other users** | Free tier without a verified custom domain. | Either verify a domain in Resend, test with your own signup email, or switch to **Brevo SMTP** / **Gmail App Password**. |
| **SMTP connect timeout on port `587`** | ISP/host blocks outbound port `587`. | Try port `465` with **SSL/TLS**, or switch Transport Driver to **Resend HTTPS API** (`443`). |
| **Verification/reset email link uses wrong host** | `APP_URL` in `.env` not set to real origin. | Set `APP_URL=https://your-domain.edu` (or `http://127.0.0.1:8000` locally). |

---

## 3. Authentication, Sessions, CSRF & MFA

| Symptom | Likely Cause | Fix |
| :--- | :--- | :--- |
| **Redirected to `/auth/login?error=session_compromised`** | Client IP or `User-Agent` shifted mid-session (e.g., behind load balancer or VPN switch). | Add your reverse proxy IP(s) to `TRUSTED_PROXIES` in `.env`, then sign in again. |
| **Redirected to `/auth/login?error=session_expired`** | Exceeded `session_lifetime` inactivity limit (or 5-min MFA challenge TTL). | Sign in again; adjust `session_lifetime` (`60`–`86400` s) in `/superadmin/settings` if needed. |
| **`invalid_request` after form submission** | Expired/missing CSRF token or accidental `GET` request to a `POST` route. | Refresh the form page and submit via its button. |
| **Locked out of `/auth/mfa_verify`** | 5 failed TOTP/recovery attempts. | Wait for the 5-min pending login TTL to expire, then log in again with a valid 6-digit code (check device clock drift!) or one of the 8 single-use recovery codes. |
| **Redirected to `/install.php` unexpectedly** | `config/install.lock` is missing. | Restore/create `config/install.lock` once DB is configured (never leave `install.php` unlocked in production). |

---

## 4. Uploads, CSV Import & UI / Cache

| Symptom | Likely Cause | Fix |
| :--- | :--- | :--- |
| **Image upload returns `invalid_file_type`** | Disallowed MIME type (only JPEG/PNG/WebP accepted), corrupt image, or >`4096×4096`. | Upload a real JPEG, PNG, or WebP under `2 MB` and `4096×4096`. |
| **CSV import fails with `missing_csv_columns`** | Header row missing required columns (`student_id`, `full_name`, `email`). | Match header aliases listed in [`USER_GUIDE.md`](USER_GUIDE.md#verify-voters--bulk-csv-import-adminuser_management); cap uploads at `500` rows / `2 MB`. |
| **Old CSS/JS still showing after update** | Browser cache or older Service Worker (`uemp-assets-v1..v4`). | Hard refresh (`Ctrl+Shift+R`) or unregister old SW in DevTools → Application → Service Workers. `sw.js` `uemp-assets-v5` uses Network-First for CSS/JS. |
| **Ctrl+K Command Palette doesn't list a page** | Custom route not linked in nav or internal footer. | Verify the link is rendered inside header/sidebar nav or internal `footer a[href]` (starts with `/`). |

---

## 5. Local Windows / XAMPP Specific Issues

| Symptom | Likely Cause | Fix |
| :--- | :--- | :--- |
| **`'php' is not recognized`** | XAMPP PHP isn't on system `PATH`. | Use `& 'C:\xampp\php\php.exe'` in PowerShell. |
| **Port `8000` already in use** | Existing PHP dev server still running. | Stop the old process or run on another port (`-S 127.0.0.1:8080 router.php`). |
| **`404` on `/assets/*` or clean routes** | Started built-in server without `router.php`. | Always pass `router.php`: `php -S 127.0.0.1:8000 router.php`. |
| **GD extension warning on local upload test** | `extension=gd` disabled in local XAMPP `php.ini`. | Local fallback still rejects script tags; production [`Dockerfile`](../Dockerfile) compiles GD with JPEG & WebP enabled. |
| **PowerShell `&&` / `foreach` syntax error** | Windows PowerShell 5.1 doesn't support Bash syntax. | Use `;` and check `$LASTEXITCODE`; write quick PHP checks to a `.php` file and run with `-f` (avoids UTF-8 BOM stdin bugs). |
