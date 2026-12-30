# UEMP System Architecture Reference

Deep technical blueprint of the **University Election Management Platform (UEMP)** — a zero-dependency PHP 8.2+ MVC application with multi-tenant PostgreSQL storage (Supabase-compatible), explicit SQLite dev mode, encrypted transactional email, RFC 6238 TOTP MFA, anonymized ballot receipts with Merkle roots, and a Full Neumorphism (Soft UI) frontend.

---

## 1. Request Lifecycle Diagram

```mermaid
flowchart TD
    A["Browser / API Client"] --> B["Web Server<br/>(.htaccess / Nginx / router.php)"]
    B -->|"Static /assets/*, security.txt, favicon.ico"| S["Direct File Response"]
    B -->|"Dynamic Route"| C["index.php Front Controller"]
    C --> D["Security Headers + X-Request-Id<br/>app_config.php (.env) + helpers.php"]
    D --> E{"config/install.lock<br/>exists?"}
    E -->|"No"| I["Redirect /install.php"]
    E -->|"Yes"| F["Hardened Session Init<br/>IP + UA Fingerprint + Timeout"]
    F --> G["Middleware<br/>(AuthMiddleware / AdminMiddleware / Policy)"]
    G --> H["MVC Controller<br/>(10 controllers)"]
    H --> M["13 Models<br/>(Database::getInstance)"]
    H --> SV["4 Services<br/>(Mail / Merkle / Totp / Upload)"]
    H --> V["Views + Partials + Soft UI<br/>(HTML) or JSON (API v1)"]
```

### Local Built-in Server Routing (`router.php`)
- Explicitly serves `/.well-known/security.txt` from `Public/.well-known/security.txt`.
- Explicitly serves `/favicon.ico` (falls back to `assets/images/logo.png`).
- Blocks dotfiles and internal source directories before forwarding clean routes to `index.php`.

---

## 2. Election Lifecycle State Machine

Matches the exact PostgreSQL `election_status` enum in [`database.sql`](../database.sql):

```mermaid
stateDiagram-v2
    [*] --> draft
    draft --> registration_open
    registration_open --> candidate_application
    candidate_application --> candidate_verification
    candidate_verification --> campaign_period
    campaign_period --> voting_period
    voting_period --> result_verification
    result_verification --> result_publication : Integrity Audit Passed + Commissioner Certifies
    result_publication --> archive
    archive --> [*]
```

- Automated time-window transitions execute via CLI worker `scripts/cron_update_elections.php` (never via web requests).
- Public API `/api/elections` returns only `campaign_period`, `voting_period`, `result_verification`, `result_publication`, and `archive`.
- Public API `/api/results` returns tallies strictly for `result_publication` and `archive`.

---

## 3. Atomic Ballot Casting & Privacy Flow

```mermaid
sequenceDiagram
    actor Voter as Student Voter
    participant VC as VoteController::cast()
    participant VM as Vote::castBallot()
    participant DB as PostgreSQL (Single TX)
    participant MS as MerkleService

    Voter->>VC: POST /vote/cast (CSRF + selections)
    VC->>VM: Validate status, window, eligibility, min/max, dupes
    VM->>DB: BEGIN TRANSACTION
    VM->>DB: INSERT vote_logs (UUIDv4, user_id, UTC day)
    Note over VM,DB: Multi-position ballot writes are shuffled<br/>to reduce heap-order correlation
    VM->>DB: INSERT votes (UUIDv4, NO user_id, NO receipt_token)
    VM->>DB: UPDATE candidates.votes_count cache
    VM->>DB: INSERT vote_receipts (UUIDv4, HMAC-SHA256 hash, UTC day)
    VM->>DB: COMMIT
    VC-->>Voter: Display one-time receipt token (NO audit log with user_id)
    Note over DB,MS: Post-close: Commissioner runs runIntegrityAudit()<br/>Admin calls publish_merkle_root -> election_merkle_roots
```

---

## 4. Multi-Tenancy Model

- Every university is a row in `universities` identified by numeric `id` and URL-safe `slug` (e.g., `gub`, `du`, `buet`, `bandarban-university`).
- **Active Academic Footprint (Live Verified):**
  - **184 active universities:** `103` private, `42` public, `13` college, `11` agricultural, `6` medical, `6` engineering, `3` specialized.
  - **807 active faculties** and **2,492 active departments** (`0` orphan departments).
  - Migration `006_dept_overrides_and_university_meta.sql` added `universities.short_code`, `universities.category`, `departments.founded_year`, and `departments.academic_term`, indexed for fast lookup.
- **Context Isolation:**
  - `student`, `university_admin`, and `election_commissioner` accounts are strictly pinned to `$_SESSION['auth_university_id']` / `university_id`.
  - `super_admin` operates globally (`$_SESSION['global_mode']`) or switches tenant context explicitly via `SuperAdminController::switch_context()`.
  - Sidebar header displays the active university name when present (`!empty($_SESSION['university_name'])`).
- **Cascading Academic Lookups & Caching:**
  - `AuthController::get_faculties()`, `get_departments()`, and `get_batches()` drive registration and admin forms with file-backed catalog caching (`uemp_catalog_cache_*` in `helpers.php`).
  - Frontend `window.uempBindUniversitySearch()` filters by name, slug, and `short_code` acronyms (`DU`, `BUET`, `GUB`, `NSU`, etc.) with `aria-live` match counts.

---

## 5. Centralized RBAC Capability Matrix (`middleware/Policy.php`)

Role IDs are resolved dynamically via `Policy::getRoleIdByName()` (request-cached) rather than hardcoded integers.

| Capability | `super_admin` | `election_commissioner` | `university_admin` | `student` |
| :--- | :---: | :---: | :---: | :---: |
| `tenants.manage` | ✅ | — | — | — |
| `system.settings` | ✅ | — | — | — |
| `system.backups` | ✅ | — | — | — |
| `system.monitoring` | ✅ | — | — | — |
| `global.users` | ✅ | — | — | — |
| `global.analytics` | ✅ | — | — | — |
| `context.switch` | ✅ | — | — | — |
| `users.view` | ✅ | ✅ | ✅ | — |
| `users.manage` | ✅ | — | ✅ | — |
| `elections.view` | ✅ | ✅ | ✅ | — |
| `elections.setup` | ✅ | — | ✅ | — |
| `elections.transition` | ✅ | ✅ | ✅ | — |
| `positions.manage` | ✅ | — | ✅ | — |
| `candidates.review` | ✅ | ✅ | ✅ | — |
| `candidates.create` | ✅ | — | ✅ | — |
| `debates.manage` | ✅ | ✅ | ✅ | — |
| `announcements.view` | ✅ | ✅ | ✅ | — |
| `announcements.manage` | ✅ | — | ✅ | — |
| `results.publish` | ✅ | ✅ | — | — |
| `audit.view` | ✅ | ✅ | ✅ | — |
| `sessions.view` | ✅ | ✅ | ✅ | — |
| `sessions.revoke` | ✅ | — | ✅ | — |
| `analytics.view` | ✅ | ✅ | ✅ | — |
| `profile.self` | — | — | — | ✅ |
| `candidates.apply` | — | — | — | ✅ |
| `candidates.view` | — | — | — | ✅ |
| `campaign.self` | — | — | — | ✅ |
| `debates.view` | — | — | — | ✅ |
| `results.view` | — | — | — | ✅ |
| `messages.use` | — | — | — | ✅ |
| `vote.cast` | — | — | — | ✅ |

**Department-Scoped Commissioner Rule (`Policy::canAccessElection()`):**
If `commissioner_scope === 'department'`, the election must have `scope === 'department'`, **both** `commissioner_departments` and `allowed_departments` must be non-empty (**fails closed** if either is empty), and every election department must be in the commissioner's assigned list.

---

## 6. Complete Controller & Route Catalog

All routes follow `/<controller>/<method>` (verified against `controllers/*.php`). All state-changing actions require `POST` + CSRF token validation.

### `AuthController` (18 methods — public & auth)
| Group | Routes |
| :--- | :--- |
| Entry & Verifier | `GET /auth/index` (`/`), `GET/POST /auth/verify_receipt` |
| Sign In & MFA | `GET /auth/login`, `POST /auth/login_submit`, `GET /auth/mfa_verify`, `POST /auth/mfa_verify_submit`, `GET/POST /auth/logout` |
| Registration | `GET /auth/register`, `POST /auth/register_submit`, `GET /auth/verify_email`, `POST /auth/resend_verification` |
| Password Recovery | `GET /auth/forgot_password`, `POST /auth/forgot_password_submit`, `GET /auth/reset_password`, `POST /auth/reset_password_submit` |
| Academic JSON | `GET /auth/get_faculties`, `GET /auth/get_departments`, `GET /auth/get_batches` |

### `UserController` (25 methods — authenticated portal)
| Group | Routes |
| :--- | :--- |
| Profile & Privacy | `profile`, `update_profile`, `change_password`, `set_locale`, `export_my_data`, `request_deactivation` |
| TOTP MFA | `POST mfa_setup`, `POST mfa_cancel_setup`, `POST mfa_enable`, `POST mfa_disable` |
| Voting & Results | `voting_booth`, `results`, `candidates`, `apply_candidate`, `campaign_edit`, `campaign_update` |
| Comms & Debates | `messages`, `send_message`, `report_message`, `debates`, `rsvp_debate`, `submit_debate_question`, `export_debate_ics`, `mark_notification_read`, `mark_all_notifications_read` |

### `VoteController` (2 methods) · `CandidateController` (5) · `ElectionController` (3)
- `VoteController`: `booth`, `POST cast`
- `CandidateController`: `index`, `get_positions`, `POST apply`, `POST update_application`, `POST withdraw_application`
- `ElectionController`: `index`, `POST create`, `POST transition`

### `AdminController` (48 methods — campus admin / staff capabilities)
- **Dashboard & Audit:** `dashboard`, `analytics`, `audit_logs`, `sessions`, `POST revoke_session`
- **Users & CSV:** `user_management`, `POST create_user`, `POST verify_user`, `POST suspend_user`, `POST reject_user`, `POST delete_user`, `POST import_voters_csv`, `export_voters_csv`, `export_turnout_csv`
- **Elections & Candidates:** `election_management`, `POST create_election`, `POST delete_election`, `POST transition_election`, `POST update_election_rules`, `POST add_position`, `POST update_position`, `POST delete_position`, `POST create_candidate`, `POST approve_candidate`, `POST reject_candidate`, `POST disqualify_candidate`, `POST publish_merkle_root`
- **Academics:** `academics`, `create/update/archive_faculty`, `create/update/archive_department`, `create/update/archive_batch`
- **Debates & Notices:** `announcements`, `POST create_announcement`, `POST delete_announcement`, `POST create_debate`, `POST update_debate`, `POST delete_debate`, `POST moderate_debate_question`
- **Backups:** `backups`, `download_db_backup`, `download_uploads_backup`, `POST restore_backup`

### `CommissionerController` (4) · `SuperAdminController` (24) · `ApiController` (6) · `PagesController` (4)
- `CommissionerController`: `dashboard` (accepts `?verify_election_id=`), `POST approve_results`, `export_certified_results`, `POST resolve_message_report`
- `SuperAdminController`: `universities`, `create_university`, `toggle_university_status`, `update_university`, `switch_context`, `commissioners`, `create_commissioner`, `users`, `get_depts_and_batches`, `create_user`, `edit_user`, `change_password`, `delete_user`, `verify_user`, `suspend_user`, `reject_user`, `settings`, `save_settings`, `save_mail_config`, `send_test_email`, `process_email_queue`, `analytics`, `monitoring`
- `ApiController`: `health`, `v1`, `openapi`, `elections`, `results`, `bulletin_board` (full spec in [`API_REFERENCE.md`](API_REFERENCE.md))
- `PagesController`: `privacy_policy`, `terms`, `audit_registry`, `security`

---

## 7. Services, Models & Helpers

### Services (`services/*.php`)
| Service | Responsibility |
| :--- | :--- |
| **`MailService.php`** | Pure-PHP RFC 5321 SMTP (`STARTTLS` 587 / `SSL` 465 / `AUTH LOGIN` & `PLAIN`), Resend HTTPS API, AES-256-GCM DB config override (`settings.mail_config_enc`), secret-free `getPublicConfig()`, Base64 UTF-8 `multipart/alternative` MIME, `email_queue` persistence & retries, `getQueueSummary()`. |
| **`MerkleService.php`** | Canonical sorted SHA-256 Merkle tree (`computeRoot()`), inclusion proofs (`buildProof()` / `verifyProof()`), HMAC-SHA256 signing & upsert to `election_merkle_roots`. |
| **`TotpService.php`** | Pure-PHP RFC 6238 TOTP (Base32, 30 s step, ±1 skew), `otpauth://` URI, 8 single-use hashed recovery codes, AES-256-GCM secret encryption. |
| **`UploadService.php`** | `finfo` byte MIME check, `getimagesize()` dimension cap (`4096×4096`), MIME-derived extension, random filename, GD re-encoding (strips EXIF/GPS & destroys polyglots), script-tag fallback check. |

### Models (`models/*.php` — 13 files)
`Announcement`, `AuditLog`, `Backup`, `CampaignPage`, `Candidate`, `DebateEvent`, `Election`, `Message`, `Notification`, `Position`, `Result`, `User`, `Vote`.

### Global Helpers (`helpers.php` — key functions)
- **URLs & Output:** `base_url()`, `url()`, `absolute_url()`, `asset_url()`, `esc()`, `json_response()`, `csv_escape_cell()`, `uemp_format_dt()`, `uemp_icon()`
- **Security:** `generate_csrf_token()`, `regenerate_csrf_token()`, `verify_csrf_token()`, `hash_otp()`, `hash_receipt_token()`, `is_strong_password()`, `get_client_ip()`, `is_safe_redirect_path()`, `validate_phone()`, `is_valid_tenant_academic_unit()`
- **Auth & Audit:** `is_authenticated()`, `has_role()`, `log_audit()`, `get_global_setting()`, `get_department_names_by_ids()`
- **UX & Cache:** `flash_set()`, `flash_get()`, `flash_old()`, `old()`, `t()` (i18n), `uemp_catalog_cache_{dir,get,set,clear}()`

---

## 8. Frontend Architecture & PWA

- **Full Neumorphism (Soft UI) CSS Stack (`assets/css/`):** `styles.css`, `ux-polish.css`, `home.css`, `auth.css`, `sidebar.css`, `admin.css`.
  - Default theme: **Light Satin Porcelain (`#E8EDF3`)**; toggle: **Dark Velvet Obsidian (`#1E222A`)**.
  - Accents: Sapphire (`#1D4E89` / `#4C8BF5`) and Emerald-Teal (`#0F766E` / `#34D399`).
  - Fonts: `Plus Jakarta Sans`, `Inter`, `JetBrains Mono`.
- **Reusable Partials (`views/partials/`):** `alert_banner.php`, `empty_state.php`, `pagination.php`, `status_badge.php`.
- **JavaScript (`assets/js/main.js`):** `UEMPToast`, `UEMPModal`, `Ctrl+K` Command Palette (indexes nav + internal `footer a[href]`), `uempCopyText()`, `uempBindUniversitySearch()`, `#uemp-top-progress`, unsaved-changes guard, `[data-countdown-to]` timer, zero-flicker `uemp-theme-switching`.
- **Service Worker (`sw.js` — `uemp-assets-v5`):**
  - Network-First: `/assets/css/*`, `/assets/js/*`
  - Cache-First: static images/icons under `/assets/` (`logo_512.png` ~19 KB)
  - Network-Only: HTML navigations and `/auth/`, `/vote/`, `/votes/`, `/admin/`, `/superadmin/`, `/commissioner/`, `/user/` (offline fallback: `/Public/offline.html`).
- **Internationalization (`lang/`):** `lang/en.php` and `lang/bn.php`, toggled via `UserController::set_locale()`.
