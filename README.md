# 🏛️ University Election Management Platform (UEMP)

[![PHP Version](https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net)
[![Live Demo](https://img.shields.io/badge/Live%20Prototype-GitHub%20Pages-0F766E?style=for-the-badge&logo=githubpages&logoColor=white)](https://mohit007jahan.github.io/University-Election-Management-Portal/)
[![Database](https://img.shields.io/badge/Database-PostgreSQL%2014%2B%20%7C%20Supabase-4169E1?style=for-the-badge&logo=postgresql&logoColor=white)](https://www.postgresql.org)
[![OpenAPI](https://img.shields.io/badge/OpenAPI-3.1.0-6BA539?style=for-the-badge&logo=openapiinitiative&logoColor=white)](docs/API_REFERENCE.md)
[![UI System](https://img.shields.io/badge/UI-Neumorphism%20Soft%20UI-1D4E89?style=for-the-badge)](docs/ARCHITECTURE.md#8-frontend-architecture--pwa)
[![License: Proprietary](https://img.shields.io/badge/License-Proprietary%20%7C%20All%20Rights%20Reserved-F43F5E?style=for-the-badge)](LICENSE)

> **🚀 Live Interactive Prototype (No Login Required):** **[https://mohit007jahan.github.io/University-Election-Management-Portal/](https://mohit007jahan.github.io/University-Election-Management-Portal/)**
> Click through **37 real UEMP views** (Public, Student Voting Booth, University Admin, Election Commissioner & Super Admin) rendered as a static `gh-pages` preview using demo data — zero password or backend needed.

> **Multi-Tenant, Security-Hardened Digital Electoral Platform for Higher Education Institutions** — zero external PHP runtime dependencies, PostgreSQL / Supabase storage, explicit SQLite dev mode, encrypted transactional email (Brevo / Gmail / Outlook / Resend), RFC 6238 TOTP MFA, anonymized ballot receipts with a Merkle-root bulletin board, and a Public Read-Only REST API (`OpenAPI 3.1.0`).

---

## Documentation Suite

| Guide | Audience | What It Covers |
| :--- | :--- | :--- |
| **[`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md)** | Engineers | Mermaid request lifecycle, election state machine, atomic ballot sequence, `Policy.php` RBAC matrix, full 10-controller route catalog, helpers, services, models, Soft UI & PWA. |
| **[`docs/DATABASE_SCHEMA.md`](docs/DATABASE_SCHEMA.md)** | Engineers / DBAs | Mermaid ER diagram, custom PostgreSQL enums, full table/column/constraint dictionary, triggers, indexes & migrations `001`–`006`. |
| **[`docs/SECURITY_MODEL.md`](docs/SECURITY_MODEL.md)** | Security / Auditors | Mermaid trust-boundary diagram, `APP_KEY` derivation table, threat/mitigation matrix, TOTP MFA, uploads, Merkle proofs, and honest non-guarantees. |
| **[`docs/API_REFERENCE.md`](docs/API_REFERENCE.md)** | Integrators | Public REST API v1 endpoints, status codes, rate limits, `ETag`/`304`, CORS, OpenAPI 3.1.0, and cURL / JS / Python examples. |
| **[`docs/USER_GUIDE.md`](docs/USER_GUIDE.md)** | Voters / Staff | Step-by-step workflows for Students, Campus Admins (incl. Bulk CSV Import format + sample), Commissioners, and Super Admins. |
| **[`docs/DEPLOYMENT_AND_OPS.md`](docs/DEPLOYMENT_AND_OPS.md)** | DevOps | `.env` reference, free-tier **Brevo / Gmail / Resend** setup guides, Docker Compose, Nginx/Apache parity, cron jobs, CI, PHPStan & Gitleaks. |
| **[`docs/DEVELOPER_GUIDE.md`](docs/DEVELOPER_GUIDE.md)** | Contributors | Coding invariants, step-by-step recipes (routes, migrations, capabilities, settings, i18n, icons), Windows/PowerShell tips & testing guide. |
| **[`docs/INCIDENT_RUNBOOK.md`](docs/INCIDENT_RUNBOOK.md)** | Ops On-Call | Election-day playbooks for DB outages, tally anomalies, email failures, MFA lockouts, `APP_KEY` rotation, and post-election archiving. |
| **[`docs/TROUBLESHOOTING.md`](docs/TROUBLESHOOTING.md)** | Everyone | Symptom → cause → fix table for Supabase/SSL, SMTP errors, CSRF/sessions, uploads, CSV, PWA cache & Windows XAMPP. |

---

## Architecture at a Glance

```mermaid
flowchart LR
    U["Voters / Admins / API"] --> W["Apache / Nginx / router.php<br/>(HTTPS, CSP, Upload Guard)"]
    W --> F["index.php<br/>(Session, CSRF, X-Request-Id)"]
    F --> P["Policy.php<br/>(RBAC + Tenant Scope)"]
    P --> C["10 MVC Controllers"]
    C --> M["13 Models + 4 Services<br/>(Mail / Merkle / TOTP / Upload)"]
    M --> D["PostgreSQL 14+ / Supabase<br/>(Identity Plane + Anonymous Tally Plane)"]
```

---

## Key Capabilities

- **Multi-Tenant University Engine:** **184 active Bangladesh universities** (`103` private, `42` public, `13` college, `11` agricultural, `6` medical, `6` engineering, `3` specialized), **807 active faculties**, and **2,492 active departments** (`0` orphans) with acronym-aware searchable selector (`DU`, `BUET`, `GUB`, `NSU`, etc.).
- **Full 9-Stage Election Lifecycle:** `draft` → `registration_open` → `candidate_application` → `candidate_verification` → `campaign_period` → `voting_period` → `result_verification` → `result_publication` → `archive` (automated via `scripts/cron_update_elections.php`).
- **Atomic Anonymous Voting & Merkle Transparency:** `Vote::castBallot()` separates identity (`vote_logs`, UUIDv4, UTC day bucket) from shuffled choices (`votes`, no `user_id` or receipt) and keyed HMAC receipts (`vote_receipts`). Commissioners run live SQL reconciliation before certification; published canonical SHA-256 roots live at `/pages/audit_registry` and `GET /api/bulletin_board`.
- **RBAC + RFC 6238 TOTP MFA:** Capability-based [`middleware/Policy.php`](middleware/Policy.php) (department-scoped commissioners fail **closed**), AES-256-GCM encrypted TOTP secrets, 8 single-use recovery codes, 5-min login challenge TTL, 5-attempt lockout, and optional `require_staff_mfa` policy.
- **Encrypted Transactional Email:** Pure-PHP RFC 5321 SMTP (`STARTTLS` 587 / `SSL` 465) + Resend HTTPS API + **in-app AES-256-GCM setup** in `/superadmin/settings` with quick-fill presets (**Brevo SMTP**, **Gmail App Password**, **Outlook / M365**, **Resend API**), persistent `email_queue`, retries, and `absolute_url()` links.
- **Bulk Operations & Campus Engagement:** Bulk CSV voter import (`2 MB` / `500 rows`, BOM strip, dry-run, aliases), academic soft-archiving, candidate campaign uploads (`UploadService` + GD re-encoding), debates with `.ics` export, RSVP & moderated Q&A, peer messaging moderation, bilingual `en`/`bn` i18n, and data retention cron (`--dry-run` default).
- **Full Neumorphism (Soft UI) & PWA:** Light Satin Porcelain (`#E8EDF3`) default & Dark Velvet Obsidian (`#1E222A`) toggle, `Ctrl+K` Command Palette, `UEMPToast`, `UEMPModal`, reusable partials, optimized `logo_512.png` (~19 KB), and `sw.js` (`uemp-assets-v5`, Network-First CSS/JS, Network-Only HTML/sensitive routes).
- **Public Read-Only REST API v1:** `/api/health`, `/api/v1`, `/api/openapi` (`3.1.0`), `/api/elections`, `/api/results`, `/api/bulletin_board` with per-IP rate limiting, CORS, and `ETag`/`304`.

---

## 3-Minute Local Quickstart

```bash
# 1. Configure environment (never commit .env!)
cp .env.example .env
php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"   # paste into APP_KEY

# 2. Load PostgreSQL schema + idempotent migrations (001..006)
psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" -d "$DB_NAME" -f database.sql
php scripts/migrate.php

# 3. Start local server (Windows XAMPP: & 'C:\xampp\php\php.exe' -S 127.0.0.1:8000 router.php)
php -S 127.0.0.1:8000 router.php
```

Open `http://127.0.0.1:8000`. Configure email delivery in **`/superadmin/settings` → Email Delivery Setup** (recommended free no-card options: **Brevo SMTP** 300/day or **Gmail App Password** ~500/day — see [`docs/DEPLOYMENT_AND_OPS.md`](docs/DEPLOYMENT_AND_OPS.md#2-email-delivery-setup)).

> **Security note:** UEMP does not embed default plaintext passwords in documentation. Provision accounts via `install.php` or the seeders (`database/seed_dev.php` / `database/seed_prod.php`) and enable TOTP MFA under **Profile**.

---

## Project Layout

```text
UEMP/
├── .github/workflows/ci.yml        # PHP lint, security regression, JS syntax CI
├── .env.example / .gitleaks.toml / phpstan.neon.dist / Dockerfile / docker-compose.yml
├── index.php / router.php / helpers.php / install.php / sw.js
├── assets/         # css/ (6 files), js/main.js, images/ (logo*.png)
├── config/         # app_config.php (.env loader), database.php (fail-closed driver)
├── controllers/    # 10 MVC controllers (Admin, Api, Auth, Candidate, Commissioner, Election, Pages, SuperAdmin, User, Vote)
├── database/       # migrations/ (001..006), seed_dev.php, seed_prod.php
├── deploy/         # nginx-uemp.conf.example
├── docs/           # 9 deep reference guides (Architecture, Schema, Security, API, User, Dev, Ops, Runbook, Troubleshooting)
├── lang/           # en.php, bn.php
├── middleware/     # AuthMiddleware.php, AdminMiddleware.php, Policy.php
├── models/         # 13 domain models
├── Public/         # .well-known/security.txt, manifest.json, offline.html
├── scripts/        # 7 CLI-only workers & utilities (cron_*, migrate, init_sqlite)
├── services/       # MailService, MerkleService, TotpService, UploadService
├── tests/          # security_regression (45), integration_security (18), models/ (71), e2e/
└── views/          # admin, auth, commissioner, errors, pages, partials, superadmin, templates, user
```

---

## Testing & Verification

| Check | Command | Latest Verified |
| :--- | :--- | :--- |
| PHP syntax lint | `find . -name '*.php' -not -path './.git/*' -print0 \| xargs -0 -n1 php -l` | `95/95` clean |
| JS syntax check | `node --check assets/js/main.js && node --check sw.js` | `2/2` clean |
| Security regression | `php tests/security_regression.php` | `45 passed, 0 failed` |
| DB integration & security | `php tests/integration_security.php` | `18 passed, 0 failed` |
| Model unit suites | `php tests/php_runner.php tests/models/test_<name>.php` | `71 passed, 0 failed` |
| Static analysis | `phpstan analyse -c phpstan.neon.dist` | Level 5 configured |
| Secret scan | `gitleaks detect --source . --config .gitleaks.toml` | Configured |

---

## License & Copyright

**STRICT PROPRIETARY & CLOSED-SOURCE LICENSE**

Designed, engineered, and owned exclusively by **MD. MOHIT JAHAN SHUVO**. Copyright (c) 2026 MD. MOHIT JAHAN SHUVO. All Rights Reserved.

> **NOTICE:** No person, organization, educational institution, or third party is granted permission to use, copy, modify, host, deploy, distribute, sublicense, or commercialize this software without prior explicit written permission directly from MD. MOHIT JAHAN SHUVO.

For licensing inquiries: **MD. MOHIT JAHAN SHUVO** (`mohitjahan000@gmail.com`).
