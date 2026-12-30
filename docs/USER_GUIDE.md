# UEMP User & Role Workflows Guide

Step-by-step operational guide for every role in the **University Election Management Platform (UEMP)**.

> **Quick navigation tip:** Press **`Ctrl+K`** (or `Cmd+K`) anywhere in the app to open the Command Palette and jump directly to pages, including `/api/v1`. Toggle **Light Satin Porcelain / Dark Velvet Obsidian** in the header anytime.

---

## 1. Student Voter Workflow

### Register & Verify Email
1. Open `/auth/register`.
2. Use the searchable **University** selector (supports full names, slugs, and acronyms such as `DU`, `BUET`, `GUB`, `NSU`).
3. Select your **Faculty → Department → Batch** (loaded dynamically for that university).
4. Enter your Student ID, full name, email, phone, and a strong password, accept the Terms, and submit.
5. Open the verification link sent to your inbox (`/auth/verify_email?token=...`), or request a new one via **Resend Verification**.
6. Wait for your Campus Admin to move your account status from `pending` to `verified`.

### Enroll Two-Factor Authentication (Optional, Strongly Recommended)
1. Go to **Profile** (`/user/profile`) → **Two-Factor Authentication (TOTP)**.
2. Click **Set Up 2FA** (`POST /user/mfa_setup`).
3. Scan/add the Base32 secret (`otpauth://totp/...`) in Google Authenticator, Authy, 1Password, or Bitwarden.
4. Enter the 6-digit code and confirm (`POST /user/mfa_enable`).
5. **Save your 8 single-use recovery codes** immediately in a safe place (shown only once).
6. Next login asks for a 6-digit TOTP code or one recovery code at `/auth/mfa_verify` (5-min expiry, 5-attempt lockout).

### Cast a Ballot & Verify Receipt
1. When an election enters `voting_period`, open **Voting Booth** (`/user/voting_booth`).
2. Select candidates within each position's `minimum_vote_limit`–`maximum_vote_limit`.
3. Confirm selections and submit (`POST /vote/cast`).
4. **Save your one-time receipt token** shown immediately after submission.
5. Visit **`/auth/verify_receipt`** (public, no login needed) to verify your receipt hash is recorded with its UTC date and positions summary. *(Note: it intentionally does **not** display who you voted for, preventing vote-selling/coercion.)*

### Explore Candidates, Debates, Messages & Privacy
- **Candidates & Campaigns:** Browse `/user/candidates`. If you are an approved candidate, edit your biography, vision, mission, manifesto, and banner at `/user/campaign_edit`.
- **Apply as Candidate:** Submit an application (with manifesto + optional photo/PDF) during `candidate_application` at `/user/apply_candidate` (withdraw via `POST /candidate/withdraw_application` if needed).
- **Debates:** View schedules with live countdown timers at `/user/debates`, click **RSVP**, submit moderated **Q&A questions**, or export `.ics` calendar invites (`export_debate_ics`).
- **Messages:** Message candidates/peers at `/user/messages` (`Ctrl+Enter` sends quickly) and flag abusive messages using **Report**.
- **Language & Privacy:** Switch English / Bengali (`en` / `bn`) via the locale selector; export your personal data JSON (`export_my_data`) or submit an account deactivation request from `/user/profile`.

---

## 2. University Admin Workflow

### Manage Academic Structure (`/admin/academics`)
- Create, edit, and soft-archive (`is_archived = TRUE`) **Faculties**, **Departments** (supports `founded_year` and `academic_term`), and **Batches**.
- Soft-archiving preserves historical user/election references without deleting past records.

### Verify Voters & Bulk CSV Import (`/admin/user_management`)
- Approve (`verified`), suspend, reject, create, or delete campus-scoped users; export rosters via `export_voters_csv` and turnout reports via `export_turnout_csv`.
- **Bulk CSV Voter Import** (`POST /admin/import_voters_csv`):
  - Max file size: **2 MB** · Max rows per upload: **500 data rows** · UTF-8 BOM stripped automatically.
  - Accepted headers (case-insensitive; spaces/hyphens converted to `_`):
    - **Required:** `student_id` (aliases: `studentid`, `id`, `roll`), `full_name` (`fullname`, `name`), `email` (`email_address`)
    - **Optional:** `phone` (`mobile`), `department` (`dept`), `batch` (`session`)
  - Options: **Dry Run** (preview duplicates/matches without writing), **Initial Status** (`pending` or `verified`), and **Send Welcome Email** (queues random-password reset notice via `email_queue`).
  - Example CSV:
    ```csv
    student_id,full_name,email,phone,department,batch
    241002001,Aisha Rahman,aisha@example.edu,+8801700000001,CSE,241
    241002002,Tariq Hasan,tariq@example.edu,+8801700000002,EEE,241
    ```

### Configure & Run Elections (`/admin/election_management`)
1. Create an election with `title`, `description`, `start_time`, `end_time` (`end_time > start_time`), and `scope` (`university`, `faculty`, `department`, or `batch`).
2. Add **Positions** with exact `minimum_vote_limit` and `maximum_vote_limit`.
3. Advance statuses manually (or let `scripts/cron_update_elections.php` transition automatically by time window).
4. Review `candidate_applications` (**Approve**, **Reject** with reason, or **Disqualify** promoted candidates with reason).
5. Manage **Announcements** (`/admin/announcements`) and **Debates** (`/admin/election_management` / Q&A moderation via `moderate_debate_question`).
6. After poll closure and commissioner verification, click **Publish Merkle Root** (`POST /admin/publish_merkle_root`) so the canonical root appears on `/pages/audit_registry` and `GET /api/bulletin_board`.

### Oversight, Sessions & Backups
- `/admin/audit_logs`: inspect tenant security events.
- `/admin/sessions`: revoke active user sessions immediately.
- `/admin/backups`: download DB/uploads backups or restore (admin-only).

---

## 3. Election Commissioner Workflow (`/commissioner/dashboard`)

- **Scope:** Either full-university (`university`) or department-restricted (`department` — fails closed if no departments are assigned).
- **Pre-Certification Integrity Audit:** Open `/commissioner/dashboard?verify_election_id=<ID>`. UEMP reconciles `votes`, `vote_logs`, `vote_receipts`, and per-candidate cached counts. Certification is **blocked** if any check fails.
- **Certify & Publish Results:** Approve results (`POST /commissioner/approve_results`) to move an election to `result_publication`.
- **Certified Result Sheet CSV:** Export via `/commissioner/export_certified_results?election_id=<ID>` (includes canonical SHA-256 hash).
- **Message Moderation:** Review and resolve/dismiss flagged peer messages (`POST /commissioner/resolve_message_report`).

---

## 4. Super Admin Workflow (`/superadmin/*`)

- **Universities (`/superadmin/universities`):** Create, edit metadata (`short_code`, `category`, `accent_color`, `timezone`, `contact_email`, `academic_term`), suspend/reactivate tenants, and **Switch Context** to inspect any campus portal.
- **Commissioners & Global Users (`/superadmin/commissioners`, `/superadmin/users`):** Provision university- or department-scoped commissioners and manage accounts across all tenants.
- **Global Config (`/superadmin/settings`):**
  - `maintenance_mode` / `maintenance_message` (keeps `super_admin` and `/auth/login?portal=admin` open)
  - `session_lifetime` (`60`–`86400` s)
  - `email_verification` (`on` / `off`)
  - `require_staff_mfa` (`off` default → turn `on` **only after** enrolling TOTP MFA on your own account!)
  - `allowed_commissioner_domains` (comma-separated, e.g., `gov.bd,edu.bd,gov,edu`)
  - `audit_log_retention` (`7`–`365` days)
  - `public_turnout_metrics` (`on` / `off`)
- **Email Delivery Setup (`/superadmin/settings#email-diagnostics`):** Quick-fill **Brevo SMTP**, **Gmail (App Password)**, **Outlook / M365**, or **Resend API**, save (AES-256-GCM encrypted), click **Send Test**, inspect queue counts/errors, or click **Process Queue**. See [`DEPLOYMENT_AND_OPS.md`](DEPLOYMENT_AND_OPS.md#2-email-delivery-setup).
- **Monitoring & Analytics (`/superadmin/monitoring`, `/superadmin/analytics`):** Cross-tenant health and turnout overview.
