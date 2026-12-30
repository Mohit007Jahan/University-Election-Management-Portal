-- =============================================================================
-- UEMP Migration 005: Missing Page Features
-- (Email Verification, Terms Consent, User Locale, Manifesto PDF, Debate RSVP & Q&A)
-- PostgreSQL 15+ (Idempotent)
-- =============================================================================

CREATE TABLE IF NOT EXISTS email_verification_tokens (
    id SERIAL PRIMARY KEY,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    email VARCHAR(150) NOT NULL,
    token_hash VARCHAR(64) UNIQUE NOT NULL,
    expires_at TIMESTAMPTZ NOT NULL,
    used_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_email_verif_user ON email_verification_tokens (user_id);

ALTER TABLE users ADD COLUMN IF NOT EXISTS terms_accepted_at TIMESTAMPTZ;
ALTER TABLE users ADD COLUMN IF NOT EXISTS locale VARCHAR(10) NOT NULL DEFAULT 'en';

ALTER TABLE candidate_applications ADD COLUMN IF NOT EXISTS manifesto_pdf VARCHAR(255);

CREATE TABLE IF NOT EXISTS debate_rsvps (
    debate_id INT NOT NULL REFERENCES debate_events(id) ON DELETE CASCADE,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (debate_id, user_id)
);

CREATE TABLE IF NOT EXISTS debate_questions (
    id SERIAL PRIMARY KEY,
    debate_id INT NOT NULL REFERENCES debate_events(id) ON DELETE CASCADE,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    question_text VARCHAR(500) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','approved','answered','dismissed')),
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_debate_questions_debate_status ON debate_questions (debate_id, status);
