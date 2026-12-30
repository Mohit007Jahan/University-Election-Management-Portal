-- =============================================================================
-- UEMP Migration 004: Phase 18 Enterprise Foundation
-- (MFA/TOTP, Merkle Bulletin Board, API Tokens, Privacy Requests, Reminders)
-- PostgreSQL 15+ (Idempotent)
-- =============================================================================

CREATE TABLE IF NOT EXISTS user_mfa (
    user_id INT PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
    secret_enc TEXT NOT NULL,
    recovery_hashes TEXT NOT NULL DEFAULT '[]',
    enabled BOOLEAN NOT NULL DEFAULT FALSE,
    enabled_at TIMESTAMPTZ,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS election_merkle_roots (
    election_id INT PRIMARY KEY REFERENCES elections(id) ON DELETE CASCADE,
    merkle_root VARCHAR(64) NOT NULL,
    leaf_count INT NOT NULL DEFAULT 0,
    signature_hmac VARCHAR(64) NOT NULL,
    published_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS api_tokens (
    id SERIAL PRIMARY KEY,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    university_id INT NOT NULL REFERENCES universities(id) ON DELETE CASCADE,
    token_hash VARCHAR(64) UNIQUE NOT NULL,
    label VARCHAR(100) NOT NULL,
    last_used_at TIMESTAMPTZ,
    expires_at TIMESTAMPTZ,
    revoked_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_api_tokens_user ON api_tokens (user_id);

CREATE TABLE IF NOT EXISTS account_deactivation_requests (
    id SERIAL PRIMARY KEY,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    university_id INT NOT NULL REFERENCES universities(id) ON DELETE CASCADE,
    reason VARCHAR(500) NOT NULL DEFAULT '',
    status VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','approved','rejected')),
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS election_reminders_sent (
    election_id INT NOT NULL REFERENCES elections(id) ON DELETE CASCADE,
    reminder_type VARCHAR(20) NOT NULL CHECK (reminder_type IN ('start_24h','start_1h','end_24h','end_1h')),
    sent_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (election_id, reminder_type)
);
