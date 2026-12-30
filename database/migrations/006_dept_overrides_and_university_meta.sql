-- Migration 006: University metadata (short_code, category) & per-department override columns
-- Idempotent & non-destructive (PostgreSQL 14+)

ALTER TABLE universities
    ADD COLUMN IF NOT EXISTS short_code VARCHAR(24),
    ADD COLUMN IF NOT EXISTS category VARCHAR(32);

ALTER TABLE departments
    ADD COLUMN IF NOT EXISTS founded_year INT,
    ADD COLUMN IF NOT EXISTS academic_term VARCHAR(24);

CREATE INDEX IF NOT EXISTS idx_universities_category ON universities (category) WHERE status = 'active';
CREATE INDEX IF NOT EXISTS idx_universities_short_code_lower ON universities (LOWER(short_code)) WHERE short_code IS NOT NULL;
