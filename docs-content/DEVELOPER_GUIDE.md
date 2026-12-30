# UEMP Developer & Contributor Guide

Conventions, security invariants, and step-by-step extension recipes for working safely inside **UEMP** (zero-dependency PHP 8.2+ MVC).

---

## 1. Non-Negotiable Engineering Invariants

1. **Direct-access guard on every included PHP file:**
   ```php
   if (!defined('UEMP_ALLOWED')) {
       exit('No direct script access allowed');
   }
   ```
2. **CLI guard on every script under `scripts/`:**
   ```php
   if (PHP_SAPI !== 'cli') {
       http_response_code(403);
       exit('CLI only');
   }
   ```
3. **Never hardcode role IDs:** Always use `Policy::can($role, 'capability')` / `Policy::require('capability')` / `Policy::getRoleIdByName('role_name')`.
4. **Always enforce tenant scoping (`university_id`):** Filter reads and writes by `(int)$_SESSION['university_id']` (except explicit global `super_admin` actions).
5. **State-changing routes = `POST` + CSRF:** Verify `$_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf_token($_POST['csrf_token'] ?? '')`.
6. **Output escaping & URLs:** Escape all dynamic HTML with `esc()`, escape CSV cells with `csv_escape_cell()`, build internal routes with `url()`, uploaded media/assets with `asset_url()` (**never** raw `/Public/uploads/...`), and email links with `absolute_url()`.
7. **Prepared statements only:** Never interpolate user input into SQL strings.
8. **Fail closed on security & DB:** Never add silent SQLite fallbacks, empty-department commissioner bypasses, or unverified TLS defaults.
9. **No plaintext secrets in views, logs, or docs:** Mask secrets in UI (`has_smtp_pass`, `has_resend_key`) and never log passwords, tokens, OTPs, or vote choices.

---

## 2. Common Extension Recipes

### Add a New Controller Action / Route
1. Add a `public function my_action(): void` method to the matching controller in `controllers/`.
2. Gate it with `AuthMiddleware::handle()`, `AdminMiddleware::handle('capability')`, or `Policy::require('capability')`.
3. For `POST` handlers, check method + CSRF token, validate inputs, execute model/DB work, call `log_audit(...)` (**never** on ballot choices!), and redirect with a query status or `flash_set()`.
4. Add a view under `views/<area>/` if rendering HTML (wrap with `header.php` / `footer.php` or rely on the controller pattern).
5. Clean URL `/<controller>/my_action` works automatically via `index.php` dispatch.

### Add a New Database Migration
1. Create `database/migrations/NNN_short_description.sql` (next sequential number after `006`).
2. Make it **100% idempotent** (`IF NOT EXISTS`, `DO $$ BEGIN IF NOT EXISTS ... END $$;`, `ADD VALUE IF NOT EXISTS`).
3. Never drop or truncate live tables inside migrations.
4. Run `php scripts/migrate.php` and verify on PostgreSQL (and update `scripts/init_sqlite.php` if SQLite parity is needed).
5. Document schema changes in [`docs/DATABASE_SCHEMA.md`](DATABASE_SCHEMA.md).

### Add a New `Policy` Capability
1. Add the capability string to the exact roles in `Policy::PERMISSIONS` inside [`middleware/Policy.php`](../middleware/Policy.php).
2. Enforce it in controllers via `AdminMiddleware::handle('my.cap')` or `Policy::require('my.cap')`.
3. Add a negative test verifying unauthorized roles receive `403` in `tests/security_regression.php` or `tests/integration_security.php`.

### Add a New Global Setting
1. Read via `get_global_setting('setting_key', 'default')` (uses `settings` where `university_id IS NULL`).
2. Add the input to [`views/superadmin/settings.php`](../views/superadmin/settings.php) and allowlist/validate it inside `SuperAdminController::save_settings()`.
3. For secrets, encrypt with `AES-256-GCM` using a domain-separated key derived from `APP_KEY` (follow `MailService::encryptJson()` / `TotpService::encryptSecret()`).

### Add Icons, Reusable Partials & Translations
- **SVG icons:** Add new icon keys to `uemp_icon()` in `helpers.php` (never scatter duplicate inline `<svg>` paths).
- **UI partials:** Reuse `views/partials/alert_banner.php`, `empty_state.php`, `pagination.php`, and `status_badge.php`.
- **i18n strings:** Add matching keys to **both** [`lang/en.php`](../lang/en.php) and [`lang/bn.php`](../lang/bn.php) and render with `t('key')`.
- **CSS/JS changes:** Follow Neumorphism CSS custom properties in `assets/css/styles.css` so both Light Satin Porcelain and Dark Velvet Obsidian work seamlessly. `sw.js` (`uemp-assets-v5`) already serves `/assets/css/*` & `/assets/js/*` Network-First.

---

## 3. Code Quality & Verification Workflow

Before committing or opening a PR, run all local checks:

```bash
# 1. Lint PHP (Windows PowerShell example: C:\xampp\php\php.exe -l <file>)
find . -name '*.php' -not -path './.git/*' -print0 | xargs -0 -n1 php -l

# 2. Check JS syntax
node --check assets/js/main.js
node --check sw.js

# 3. Standalone security & static hygiene suite (45 checks)
php tests/security_regression.php

# 4. Self-cleaning DB-backed integration suite (18 checks)
php tests/integration_security.php

# 5. Model unit suites (71 checks)
for f in tests/models/test_*.php; do php tests/php_runner.php "$f"; done

# 6. Static analysis (if PHPStan installed)
phpstan analyse -c phpstan.neon.dist

# 7. Secret scan (if Gitleaks installed)
gitleaks detect --source . --config .gitleaks.toml
```

### Windows PowerShell Note
PowerShell 5.1 does not support `&&` / `||` or bash `foreach` syntax, and piping strings into PHP stdin can prepend a UTF-8 BOM. Write throwaway checks to a `.php` file and invoke `& 'C:\xampp\php\php.exe' -f script.php`.

### Writing New Tests
- **Standalone/static checks:** add assertions to `tests/security_regression.php` (must run with zero DB required, just like CI).
- **DB-backed checks:** add assertions to `tests/integration_security.php` and always clean up created test rows inside a `finally` block so zero mock data remains.
- **Model unit tests:** create/extend `tests/models/test_*.php` using `assert_true()`, `assert_equals()`, `assert_not_null()` from `tests/php_runner.php`.
