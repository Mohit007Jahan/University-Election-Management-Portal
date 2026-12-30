# UEMP Election Security & Threat Model

Honest reference describing the **actual** cryptographic, authentication, transport, and privacy guarantees implemented in UEMP — alongside its **explicit non-guarantees and residual risks**. UEMP intentionally avoids marketing claims such as "zero-knowledge" where no zero-knowledge proof protocol is executed.

---

## 1. Trust Boundaries & Data Separation

```mermaid
flowchart LR
    subgraph Untrusted["Untrusted Zone"]
        U["Voter Browser / Client Device"]
        E["External API Consumer"]
    end

    subgraph Edge["TLS & HTTP Boundary"]
        W["HTTPS + HSTS<br/>Apache / Nginx / CSP / Rate Limit"]
    end

    subgraph App["Trusted Application Host (PHP 8.2)"]
        I["index.php<br/>CSRF + Session Fingerprint"]
        P["Policy.php<br/>Least-Privilege RBAC"]
        S["TotpService / MailService<br/>MerkleService / UploadService"]
        V["Vote::castBallot()<br/>Single Transaction"]
    end

    subgraph DB["PostgreSQL / Supabase"]
        ID["Identity Plane<br/>users, vote_logs (UTC day),<br/>user_mfa, sessions"]
        AN["Anonymous Tally Plane<br/>votes (NO user_id / NO receipt),<br/>vote_receipts (HMAC hash),<br/>election_merkle_roots"]
    end

    U --> W --> I --> P --> V
    E -->|"GET /api/* (read-only)"| W --> I
    I --> S
    V -->|"user_id + election_id"| ID
    V -->|"shuffled UUIDv4 rows"| AN
```

---

## 2. Cryptographic Key Derivation (`APP_KEY`)

All symmetric encryption and HMAC signing derive domain-separated 256-bit keys from `APP_KEY` using `SHA-256`:

| Subsystem | Derivation | Algorithm | Stored In | Impact of Rotating `APP_KEY` |
| :--- | :--- | :--- | :--- | :--- |
| **Ballot Receipts** | `hash_receipt_token()` (`:receipt`) | `HMAC-SHA256` | `vote_receipts.receipt_hash` | Breaks verification of previously issued receipt tokens. |
| **Merkle Signatures** | `SHA-256(APP_KEY . ':merkle')` | `HMAC-SHA256` | `election_merkle_roots.signature_hmac` | Requires re-signing published roots. |
| **TOTP MFA Secrets** | `SHA-256(APP_KEY . ':mfa')` | `AES-256-GCM` (12B IV + 16B tag) | `user_mfa.secret_enc` | Existing users cannot decrypt TOTP secrets (must re-enroll). |
| **Mail Credentials** | `SHA-256(APP_KEY . ':mail_config')` | `AES-256-GCM` (12B IV + 16B tag) | `settings.mail_config_enc` | Must re-save SMTP/Resend settings in `/superadmin/settings`. |
| **User Passwords** | per-user random salt | `PASSWORD_BCRYPT` (`HASH_COST` 10–14) | `users.password_hash` | Unaffected by `APP_KEY` rotation. |
| **MFA Recovery Codes** | per-code random salt | `password_hash(PASSWORD_DEFAULT)` | `user_mfa.recovery_hashes` | Unaffected by `APP_KEY` rotation. |

> **Operational rule:** Generate `APP_KEY` once with `php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"` and store an encrypted offline backup alongside database backups.

---

## 3. Ballot Privacy & Electoral Integrity Guarantees

- **UUIDv4 Primary Keys:** `vote_logs`, `vote_receipts`, and `votes` use `gen_random_uuid()` — eliminating sequential auto-increment correlation.
- **Receipt-to-Choice Decoupling:** `votes` contains **no** `user_id` and **no** `receipt_token`. `vote_receipts` stores only the keyed HMAC-SHA256 `receipt_hash`, election ID, position summary, and UTC date. Showing a receipt to a coercer cannot prove *which* candidate was selected.
- **Coarsened Timestamps & Shuffled Inserts:** `vote_logs.voted_at` and `vote_receipts.created_at` truncate to UTC day buckets (`YYYY-MM-DD 00:00:00+00`). `VoteController::cast()` emits **no** `user_id` audit event on vote submission, and multi-position inserts are shuffled before writing.
- **Atomic Validated Casting (`Vote::castBallot()`):** Single DB transaction checks status (`voting_period`), voting window, voter eligibility, position/candidate ownership, duplicate rejection, min/max vote limits, `votes_candidate_race_fk`, and `UNIQUE (user_id, election_id, position_id)`.
- **Source-of-Truth Tallying & Pre-Certification Audit:** `Vote::getResultsByElection()` counts directly from `COUNT(votes.id)`, and `Vote::runIntegrityAudit()` reconciles `votes`, `vote_logs`, `vote_receipts`, and `candidates.votes_count` before commissioners can certify.
- **Merkle-Root Bulletin Board (`services/MerkleService.php`):** Computes canonical sorted SHA-256 roots over `SHA-256(vote_uuid : position_id : candidate_id)` (zero `user_id` data), signs with HMAC-SHA256, stores in `election_merkle_roots`, renders on `/pages/audit_registry`, and serves via `GET /api/bulletin_board?election_id=<ID>`. Supports inclusion proofs via `buildProof()` / `verifyProof()`.

---

## 4. Threat & Mitigation Matrix

| Threat | Mitigation in Code | Residual Risk |
| :--- | :--- | :--- |
| **SQL Injection** | Parameterized PDO prepared statements across models/controllers. | Must maintain discipline on new raw queries. |
| **CSRF** | Per-session cryptographic token verified on state-changing `POST` requests (`verify_csrf_token()`). | `SameSite=Lax` + CSRF defend browser sessions. |
| **XSS** | `esc()` (`htmlspecialchars` UTF-8) escaping + CSP without `'unsafe-eval'`, `object-src 'none'`, `frame-ancestors 'none'`. | Legacy inline scripts/styles require `'unsafe-inline'` until nonce CSP migration. |
| **Session Hijacking** | `HttpOnly`, `SameSite=Lax`, `Secure` (on HTTPS), IP + `User-Agent` fingerprint (`hash_equals()`), configurable inactivity timeout, `Cache-Control: no-store`. | Proxies must be explicitly listed in `TRUSTED_PROXIES`. |
| **Brute-Force / Credential Stuffing** | `bcrypt` cost 12, rate-limited auth/receipt endpoints, optional RFC 6238 TOTP MFA (`5`-min TTL, `5`-attempt lockout, `require_staff_mfa` policy). | MFA is optional until enrolled & enforced. |
| **Cross-Tenant IDOR** | `Policy.php` capability matrix + `university_id` scoping + fail-closed department-scoped commissioner checks. | Covered by `tests/integration_security.php`. |
| **Malicious File Upload / RCE** | `UploadService`: `finfo` byte MIME check, `getimagesize()` (`≤4096×4096`), MIME-derived extension, random filename, GD re-encode, `.htaccess` + Nginx script execution block in `/Public/uploads/`. | GD must be loaded in prod (`Dockerfile` enables it). |
| **Double Voting** | Atomic DB transaction + `UNIQUE (user_id, election_id, position_id)` in `vote_logs`. | Verified by `tests/integration_security.php`. |
| **Secret Leakage** | `.env` ignored, `mail_config_enc` AES-256-GCM encrypted, `getPublicConfig()` masks secrets, `.gitleaks.toml` scanner. | Legacy commit `0c41b2c` held old local files (must rotate & scrub before public push). |
| **Silent SQLite Fallback** | `config/database.php` fails closed with HTTP `503` when `DB_DRIVER=pgsql` is unreachable. | Requires monitoring via `GET /api/health`. |
| **API Scraping / Abuse** | Read-only `GET`/`OPTIONS`, wildcard CORS without credentials, per-IP sliding window (`120/min` or `60/min` → `429`), `ETag`/`304`. | File-based rate limiter is per-host (use Redis/edge WAF if multi-node). |
| **PWA Cache Poisoning / Shared Lab Leak** | `sw.js` (`uemp-assets-v5`) uses Network-Only for all HTML and sensitive routes. | Shared device users should still explicitly click Sign Out. |

---

## 5. Explicit Non-Guarantees & Trust Assumptions

1. **Trusted App Server & DB Admin:** PHP receives plaintext vote choices during submission. A compromised app host, proxy logging `POST` bodies, or DB superuser inspecting live WAL during low traffic could correlate votes.
2. **Not End-to-End (E2E) Verifiable:** No ElGamal homomorphic tallying, blind signatures, mixnets, or threshold decryption. Receipt verification proves **inclusion of a recorded receipt hash**, not server-independent mathematical tallying.
3. **Coercion on Voter's Device:** While receipts cannot prove choices after the fact, physical shoulder-surfing or client malware can observe selections at vote time.
4. **Key Coupling:** Rotating `APP_KEY` impacts receipts, Merkle signatures, TOTP secrets, and encrypted mail settings (see Section 2).

---

## 6. Security Disclosure & Pre-Release Checklist

- Security contact: `/.well-known/security.txt` (RFC 9116, served cleanly by `router.php`, Apache, and Nginx).
- Release gates: `php tests/security_regression.php` (`45/45`), `php tests/integration_security.php` (`18/18`), `gitleaks detect --source . --config .gitleaks.toml`, `APP_DEBUG=false`, HTTPS + HSTS enabled, `POST` body logging disabled, and `require_staff_mfa=on` after staff enrollment.
- For national/legally regulated high-stakes elections needing software-independent E2E verifiability, use a dedicated threshold-cryptography system (e.g., Helios or ElectionGuard).
