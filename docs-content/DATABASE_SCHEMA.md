# UEMP Database Schema & Data Dictionary

Complete reference for UEMP's **PostgreSQL 14+ / Supabase 17.6** schema — combining the baseline [`database.sql`](../database.sql) and idempotent migrations `001` through `006` under [`database/migrations/`](../database/migrations/).

> **SQLite note:** Local dev/testing supports SQLite only when explicitly enabled (`DB_DRIVER=sqlite`). Generate a matching schema file via `php scripts/init_sqlite.php database.sqlite`.

---

## 1. Core Entity-Relationship Diagram

```mermaid
erDiagram
    universities ||--o{ faculties : "has"
    faculties ||--o{ departments : "has"
    departments ||--o{ batches : "has"
    universities ||--o{ users : "registers"
    roles ||--o{ users : "assigns"
    departments ||--o{ users : "belongs"
    batches ||--o{ users : "belongs"

    universities ||--o{ elections : "hosts"
    elections ||--o{ positions : "defines"
    elections ||--o{ candidate_applications : "receives"
    positions ||--o{ candidate_applications : "targets"
    users ||--o{ candidate_applications : "submits"
    candidate_applications ||--o| candidates : "promotes"
    candidates ||--o| campaign_pages : "publishes"

    elections ||--o{ vote_logs : "records participation"
    users ||--o{ vote_logs : "voted"
    elections ||--o{ vote_receipts : "stores HMAC hash"
    elections ||--o{ votes : "stores anonymous choice"
    candidates ||--o{ votes : "receives"
    elections ||--o| election_merkle_roots : "anchors"

    elections ||--o{ debate_events : "schedules"
    debate_events ||--o{ debate_rsvps : "tracks"
    debate_events ||--o{ debate_questions : "collects"

    users ||--o| user_mfa : "secures"
    users ||--o{ email_verification_tokens : "verifies"
    users ||--o{ sessions : "holds"
    users ||--o{ api_tokens : "owns"
    users ||--o{ account_deactivation_requests : "requests"
    messages ||--o{ message_reports : "flagged by"
```

---

## 2. Custom PostgreSQL Enum Types

| Enum Name | Allowed Values | Added / Extended In |
| :--- | :--- | :--- |
| `user_status` | `'pending'`, `'verified'`, `'suspended'`, `'rejected'` | `database.sql` |
| `election_status` | `'draft'`, `'registration_open'`, `'candidate_application'`, `'candidate_verification'`, `'campaign_period'`, `'voting_period'`, `'result_verification'`, `'result_publication'`, `'archive'` | `database.sql` |
| `application_status` | `'pending'`, `'approved'`, `'rejected'`, `'withdrawn'`, `'disqualified'` | `database.sql` + Migration `003` |
| `announcement_type` | `'general'`, `'election'`, `'reminder'`, `'result'` | `database.sql` |
| `backup_status` | `'success'`, `'failed'` | `database.sql` |

---

## 3. Multi-Tenancy, Identity & Academic Tables

### `roles`
| Column | Type | Constraints | Notes |
| :--- | :--- | :--- | :--- |
| `id` | `SERIAL` | `PRIMARY KEY` | Resolved dynamically by `Policy::getRoleIdByName()`. |
| `name` | `VARCHAR(50)` | `UNIQUE NOT NULL` | `super_admin`, `election_commissioner`, `university_admin`, `student`. |

### `universities`
| Column | Type | Constraints / Default | Migration |
| :--- | :--- | :--- | :--- |
| `id` | `SERIAL` | `PRIMARY KEY` | baseline |
| `name` | `VARCHAR(150)` | `NOT NULL` | baseline |
| `slug` | `VARCHAR(100)` | `UNIQUE NOT NULL`, `CHECK universities_slug_not_reserved` (lowercase kebab, blocks route names) | baseline |
| `domain` | `VARCHAR(150)` | `UNIQUE` | baseline |
| `logo` | `VARCHAR(255)` | nullable | baseline |
| `status` | `VARCHAR(50)` | `NOT NULL DEFAULT 'active' CHECK IN ('active','suspended')` | baseline |
| `accent_color` | `VARCHAR(7)` | `CHECK ^#[0-9A-Fa-f]{6}$` | `003` |
| `timezone` | `VARCHAR(64)` | `NOT NULL DEFAULT 'UTC'` | `003` |
| `contact_email` | `VARCHAR(150)` | nullable | `003` |
| `academic_term` | `VARCHAR(100)` | nullable | `003` |
| `short_code` | `VARCHAR(24)` | indexed lowercase (`idx_universities_short_code_lower`) | `006` |
| `category` | `VARCHAR(32)` | indexed where active (`idx_universities_category`) | `006` |
| `created_at` / `updated_at` | `TIMESTAMPTZ` | `NOT NULL DEFAULT CURRENT_TIMESTAMP` | baseline |

### `faculties`, `departments`, `batches`
| Table | Key Columns | Archive Flag (`003`) | Extra Metadata (`006`) |
| :--- | :--- | :--- | :--- |
| `faculties` | `id`, `university_id` FK→`universities`, `name`, `created_at` | `is_archived BOOLEAN DEFAULT FALSE` | — |
| `departments` | `id`, `faculty_id` FK→`faculties`, `name`, `created_at` | `is_archived BOOLEAN DEFAULT FALSE` | `founded_year INT`, `academic_term VARCHAR(24)` |
| `batches` | `id`, `department_id` FK→`departments`, `name`, `created_at` | `is_archived BOOLEAN DEFAULT FALSE` | — |

### `users`
| Column | Type | Constraints / Default |
| :--- | :--- | :--- |
| `id` | `SERIAL` | `PRIMARY KEY` |
| `university_id` | `INT` | `NOT NULL REFERENCES universities(id) ON DELETE CASCADE` |
| `student_id` | `VARCHAR(50)` | `NOT NULL`, `UNIQUE (university_id, student_id)` |
| `full_name` | `VARCHAR(150)` | `NOT NULL` |
| `email` | `VARCHAR(150)` | `NOT NULL`, `UNIQUE (university_id, email)` |
| `phone` | `VARCHAR(20)` | nullable |
| `department_id` | `INT` | `REFERENCES departments(id) ON DELETE SET NULL` |
| `batch_id` | `INT` | `REFERENCES batches(id) ON DELETE SET NULL` |
| `photo` | `VARCHAR(255)` | nullable |
| `password_hash` | `VARCHAR(255)` | `NOT NULL` (`bcrypt`) |
| `role_id` | `INT` | `NOT NULL REFERENCES roles(id)` |
| `status` | `user_status` | `NOT NULL DEFAULT 'pending'` |
| `email_verified` | `BOOLEAN` | `NOT NULL DEFAULT FALSE` |
| `commissioner_scope` | `VARCHAR(50)` | `DEFAULT 'university' CHECK IN ('university','department','combined')` |
| `commissioner_departments` | `TEXT` | legacy CSV fallback (normalized via `commissioner_departments` table) |
| `terms_accepted_at` | `TIMESTAMPTZ` | Migration `005` |
| `locale` | `VARCHAR(10)` | `NOT NULL DEFAULT 'en'` (`en` / `bn`, Migration `005`) |
| `created_at` / `updated_at` | `TIMESTAMPTZ` | `NOT NULL DEFAULT CURRENT_TIMESTAMP` |

---

## 4. Elections, Candidates & Anonymous Voting Tables

### `elections`
| Column | Type | Constraints / Default |
| :--- | :--- | :--- |
| `id` | `SERIAL` | `PRIMARY KEY` |
| `university_id` | `INT` | `NOT NULL REFERENCES universities(id) ON DELETE CASCADE` |
| `title` | `VARCHAR(150)` | `NOT NULL` |
| `description` | `TEXT` | nullable |
| `start_time` / `end_time` | `TIMESTAMPTZ` | `NOT NULL`, `CHECK (end_time > start_time)` |
| `status` | `election_status` | `NOT NULL DEFAULT 'draft'` |
| `scope` | `VARCHAR(50)` | `NOT NULL DEFAULT 'university' CHECK IN ('university','faculty','department','batch')` |
| `allowed_faculties` / `allowed_departments` / `allowed_batches` | `TEXT` | legacy CSV columns |
| `prevent_dummy_votes` | `BOOLEAN` | `NOT NULL DEFAULT TRUE` |
| `created_by` | `INT` | `NOT NULL REFERENCES users(id)` |
| `created_at` / `updated_at` | `TIMESTAMPTZ` | `NOT NULL DEFAULT CURRENT_TIMESTAMP` |

### `positions`
`id`, `election_id` (FK), `name VARCHAR(100)`, `minimum_vote_limit INT DEFAULT 1`, `maximum_vote_limit INT DEFAULT 1`, `created_at`.
- **Constraint:** `positions_valid_vote_limits CHECK (minimum_vote_limit >= 0 AND maximum_vote_limit >= minimum_vote_limit AND maximum_vote_limit >= 1)`.

### `candidate_applications`
`id`, `user_id`, `election_id`, `position_id`, `manifesto TEXT NOT NULL`, `photo VARCHAR(255)`, `manifesto_pdf VARCHAR(255)` (`005`), `status application_status DEFAULT 'pending'`, `rejected_reason TEXT`, `created_at`, `updated_at`.
- **Unique:** `unique_candidate_application UNIQUE (user_id, election_id, position_id)`.

### `candidates`
`id`, `application_id` (`UNIQUE` FK), `user_id`, `election_id`, `position_id`, `votes_count INT DEFAULT 0`, `disqualified BOOLEAN DEFAULT FALSE` (`003`), `disqualification_reason VARCHAR(500)` (`003`).
- **Unique:** `(user_id, election_id, position_id)` and composite key `(id, position_id, election_id)` (referenced by `votes_candidate_race_fk`).

### `campaign_pages`
`id`, `candidate_id` (`UNIQUE` FK), `banner`, `biography`, `experience`, `manifesto`, `achievements`, `vision`, `mission`, `created_at`, `updated_at`.

### Anonymous Voting Separation Tables (`UUIDv4` PKs)
| Table | Columns | Privacy Design |
| :--- | :--- | :--- |
| **`vote_logs`** | `id UUID PK`, `user_id INT`, `election_id INT`, `position_id INT`, `voted_at TIMESTAMPTZ` (UTC day-truncated) | Tracks *who* participated (`UNIQUE (user_id, election_id, position_id)`); stores **no candidate choice**. |
| **`vote_receipts`** | `id UUID PK`, `election_id INT`, `receipt_hash VARCHAR(64) UNIQUE`, `positions_summary TEXT`, `created_date DATE`, `created_at TIMESTAMPTZ` (UTC day-truncated) | Keyed HMAC-SHA256 hash; stores **no `user_id` and no `candidate_id`**. |
| **`votes`** | `id UUID PK`, `election_id INT`, `position_id INT`, `candidate_id INT`, `created_date DATE` | Anonymous ballot choice (`votes_candidate_race_fk` ensures candidate belongs to exact election & position); stores **no `user_id` and no `receipt_token`**. |
| **`election_merkle_roots`** (`004`) | `election_id INT PK`, `merkle_root VARCHAR(64)`, `leaf_count INT`, `signature_hmac VARCHAR(64)`, `published_at TIMESTAMPTZ` | Public tamper-evidence anchor for `/api/bulletin_board`. |

### Scope Junction Tables (Migration `001`)
- `election_allowed_departments (election_id, department_id)` PK
- `election_allowed_batches (election_id, batch_id)` PK
- `commissioner_departments (user_id, department_id)` PK

---

## 5. Security, Communication, Operations & Governance Tables

| Table | Purpose | Notable Columns / Constraints | Migration |
| :--- | :--- | :--- | :--- |
| `user_mfa` | RFC 6238 TOTP state | `user_id PK`, `secret_enc`, `recovery_hashes` (JSON array), `enabled`, `enabled_at` | `004` |
| `email_verification_tokens` | Single-use email verify | `user_id`, `email`, `token_hash UNIQUE`, `expires_at`, `used_at` | `005` |
| `password_resets` | OTP/token reset | `university_id`, `email`, `token UNIQUE`, `attempts`, `used_at`, `expires_at` | baseline |
| `sessions` | DB-backed sessions | `id VARCHAR(128) PK`, `user_id`, `ip_address`, `user_agent`, `last_activity`, `session_data` | baseline |
| `api_tokens` | Future token auth table | `token_hash UNIQUE`, `label`, `last_used_at`, `expires_at`, `revoked_at` | `004` |
| `account_deactivation_requests` | Privacy requests | `user_id`, `university_id`, `reason`, `status IN ('pending','approved','rejected')` | `004` |
| `email_queue` | Async mail & retries | `to_email`, `subject`, `body_text`, `body_html`, `status IN ('pending','sent','failed')`, `attempts`, `max_attempts=3`, `last_error`, `scheduled_at`, `sent_at` | `002` |
| `election_reminders_sent` | Idempotent reminder guard | `PK (election_id, reminder_type)` (`start_24h`, `start_1h`, `end_24h`, `end_1h`) | `004` |
| `announcements` | Campus notices | `university_id`, `title`, `content`, `type announcement_type`, `created_by` | baseline |
| `notifications` | User inbox alerts | `user_id`, `title`, `message`, `is_read` | baseline |
| `messages` | Peer messaging | `university_id`, `sender_id`, `receiver_id`, `message_text`, `is_read` | baseline |
| `message_reports` | Moderation queue | `university_id`, `message_id`, `reporter_id`, `reason`, `status IN ('open','reviewed','dismissed')`, `UNIQUE (message_id, reporter_id)` | `002` |
| `debate_events` | Election debates | `election_id`, `title`, `description`, `event_date`, `location`, `livestream_url` (`CHECK ^https://`) | baseline + `002` |
| `debate_rsvps` | Debate attendance | `PK (debate_id, user_id)` | `005` |
| `debate_questions` | Q&A moderation | `debate_id`, `user_id`, `question_text`, `status IN ('pending','approved','answered','dismissed')` | `005` |
| `audit_logs` | Security event ledger | `university_id`, `user_id`, `action`, `details`, `ip_address`, `user_agent`, `prev_hash`, `entry_hash`, `created_at` | baseline + `001` |
| `admin_activity_logs` | Legacy unused table | Retained for compatibility; application writes to `audit_logs`. | baseline |
| `backup_logs` | Export history | `university_id`, `file_name`, `file_size`, `status backup_status`, `created_by` | baseline |
| `settings` | Tenant & global KV | `university_id` (nullable = global), `setting_key`, `setting_value`, `UNIQUE NULLS NOT DISTINCT` + partial index `idx_settings_global_key` | baseline + `001` |

---

## 6. Database Triggers

1. **Timestamp triggers (`update_updated_at_column()`):** `BEFORE UPDATE` on `universities`, `users`, `elections`, `candidate_applications`, `campaign_pages`, `announcements`, `settings`.
2. **Audit triggers (Migration `001`):** `log_user_status_change()`, `log_election_status_change()`, `log_candidate_application_status_change()` automatically insert into `audit_logs`, attributing the actor via session GUC `app.current_user_id` when set.

---

## 7. Key Performance Indexes

- **Users & Auth:** `idx_users_student_id`, `idx_users_email`, `idx_users_status`, `idx_users_uni_role_status`, `idx_users_department_id`, `idx_users_batch_id`, `idx_sessions_user_id`, `idx_sessions_last_activity`, `idx_email_verif_user`, `idx_api_tokens_user`.
- **Elections & Votes:** `idx_elections_status`, `idx_elections_uni_status`, `idx_elections_start_time`, `idx_positions_election_id`, `idx_candidates_election_position`, `idx_candidate_applications_status`, `idx_cand_apps_election_status`, `idx_vote_logs_election_user`, `idx_votes_election_pos_cand`.
- **Comms & Audit:** `idx_audit_logs_action`, `idx_audit_logs_uni_created`, `idx_audit_logs_rate_limit`, `idx_messages_read`, `idx_messages_uni_recv_read`, `idx_messages_thread_created`, `idx_notifications_read`, `idx_notifications_user_read_created`, `idx_announcements_uni_created`, `idx_debate_events_elec_date`, `idx_debate_questions_debate_status`, `idx_email_queue_status_sched`, `idx_message_reports_uni_status`.
- **Universities (`006`):** `idx_universities_category`, `idx_universities_short_code_lower`.
