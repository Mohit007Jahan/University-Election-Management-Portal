-- =============================================================================
-- UEMP Migration 003: Phase 17 Academic Soft-Archive, Disqualification & Branding
-- PostgreSQL 15+ (Idempotent)
-- =============================================================================

-- Extend application_status enum safely
ALTER TYPE application_status ADD VALUE IF NOT EXISTS 'withdrawn';
ALTER TYPE application_status ADD VALUE IF NOT EXISTS 'disqualified';

-- University branding & metadata fields
ALTER TABLE universities ADD COLUMN IF NOT EXISTS accent_color VARCHAR(7);
ALTER TABLE universities ADD COLUMN IF NOT EXISTS timezone VARCHAR(64) NOT NULL DEFAULT 'UTC';
ALTER TABLE universities ADD COLUMN IF NOT EXISTS contact_email VARCHAR(150);
ALTER TABLE universities ADD COLUMN IF NOT EXISTS academic_term VARCHAR(100);

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'universities_accent_color_hex') THEN
        ALTER TABLE universities ADD CONSTRAINT universities_accent_color_hex
            CHECK (accent_color IS NULL OR accent_color ~ '^#[0-9A-Fa-f]{6}$');
    END IF;
END $$;

-- Candidate disqualification support
ALTER TABLE candidates ADD COLUMN IF NOT EXISTS disqualified BOOLEAN NOT NULL DEFAULT FALSE;
ALTER TABLE candidates ADD COLUMN IF NOT EXISTS disqualification_reason VARCHAR(500);

-- Academic structure soft-archive flags
ALTER TABLE faculties ADD COLUMN IF NOT EXISTS is_archived BOOLEAN NOT NULL DEFAULT FALSE;
ALTER TABLE departments ADD COLUMN IF NOT EXISTS is_archived BOOLEAN NOT NULL DEFAULT FALSE;
ALTER TABLE batches ADD COLUMN IF NOT EXISTS is_archived BOOLEAN NOT NULL DEFAULT FALSE;
