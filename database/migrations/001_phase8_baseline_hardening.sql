-- =============================================================================
-- UEMP Migration 001: Phase 8 Schema Hardening, Constraints, Indexes & Triggers
-- PostgreSQL 15+ (Idempotent)
-- =============================================================================

-- 1. Fix global settings NULL uniqueness bug (8.2)
CREATE UNIQUE INDEX IF NOT EXISTS idx_settings_global_key
    ON settings (setting_key)
    WHERE university_id IS NULL;

-- 2. Optional SHA-256 hash-chain columns on audit_logs (8.4)
ALTER TABLE audit_logs ADD COLUMN IF NOT EXISTS prev_hash VARCHAR(64);
ALTER TABLE audit_logs ADD COLUMN IF NOT EXISTS entry_hash VARCHAR(64);

-- 3. Fix audit trigger actor attribution via app.current_user_id (8.4)
CREATE OR REPLACE FUNCTION log_user_status_change()
RETURNS TRIGGER AS $$
DECLARE
    actor_id INT;
BEGIN
    IF (OLD.status IS DISTINCT FROM NEW.status) THEN
        actor_id := NULLIF(current_setting('app.current_user_id', true), '')::INT;
        INSERT INTO audit_logs (university_id, user_id, action, details, ip_address, user_agent)
        VALUES (
            NEW.university_id,
            actor_id,
            'user_status_updated',
            'Target user ' || NEW.id || ' status changed from ' || OLD.status || ' to ' || NEW.status,
            '127.0.0.1',
            'PostgreSQL Status Trigger'
        );
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE OR REPLACE FUNCTION log_election_status_change()
RETURNS TRIGGER AS $$
DECLARE
    actor_id INT;
BEGIN
    IF (OLD.status IS DISTINCT FROM NEW.status) THEN
        actor_id := NULLIF(current_setting('app.current_user_id', true), '')::INT;
        INSERT INTO audit_logs (university_id, user_id, action, details, ip_address, user_agent)
        VALUES (
            NEW.university_id,
            actor_id,
            'election_status_updated',
            'Election ' || NEW.id || ' status changed from ' || OLD.status || ' to ' || NEW.status,
            '127.0.0.1',
            'PostgreSQL Status Trigger'
        );
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE OR REPLACE FUNCTION log_candidate_application_status_change()
RETURNS TRIGGER AS $$
DECLARE
    actor_id INT;
BEGIN
    IF (OLD.status IS DISTINCT FROM NEW.status) THEN
        actor_id := NULLIF(current_setting('app.current_user_id', true), '')::INT;
        INSERT INTO audit_logs (university_id, user_id, action, details, ip_address, user_agent)
        VALUES (
            (SELECT university_id FROM users WHERE id = NEW.user_id),
            actor_id,
            'candidate_application_status_updated',
            'Application ' || NEW.id || ' (user ' || NEW.user_id || ') status changed from ' || OLD.status || ' to ' || NEW.status || '. Reason: ' || COALESCE(NEW.rejected_reason, 'None'),
            '127.0.0.1',
            'PostgreSQL Status Trigger'
        );
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- 4. Missing integrity constraints & check rules (8.5)
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'elections_valid_time_window') THEN
        ALTER TABLE elections ADD CONSTRAINT elections_valid_time_window CHECK (end_time > start_time);
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'elections_valid_scope') THEN
        ALTER TABLE elections ADD CONSTRAINT elections_valid_scope CHECK (scope IN ('university','faculty','department','batch'));
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'positions_valid_vote_limits') THEN
        ALTER TABLE positions ADD CONSTRAINT positions_valid_vote_limits CHECK (minimum_vote_limit >= 0 AND maximum_vote_limit >= minimum_vote_limit AND maximum_vote_limit >= 1);
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'unique_candidate_application') THEN
        ALTER TABLE candidate_applications ADD CONSTRAINT unique_candidate_application UNIQUE (user_id, election_id, position_id);
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'unique_candidate_entry') THEN
        ALTER TABLE candidates ADD CONSTRAINT unique_candidate_entry UNIQUE (user_id, election_id, position_id);
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'unique_candidate_composite_key') THEN
        ALTER TABLE candidates ADD CONSTRAINT unique_candidate_composite_key UNIQUE (id, position_id, election_id);
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'votes_candidate_race_fk') THEN
        ALTER TABLE votes ADD CONSTRAINT votes_candidate_race_fk
            FOREIGN KEY (candidate_id, position_id, election_id)
            REFERENCES candidates (id, position_id, election_id)
            ON DELETE CASCADE;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'users_valid_commissioner_scope') THEN
        ALTER TABLE users ADD CONSTRAINT users_valid_commissioner_scope CHECK (commissioner_scope IN ('university','department','combined'));
    END IF;
END $$;

-- Drop redundant slug index (UNIQUE constraint already creates one)
DROP INDEX IF EXISTS idx_universities_slug;

-- 5. Performance indexes (8.6)
CREATE INDEX IF NOT EXISTS idx_users_uni_role_status ON users (university_id, role_id, status);
CREATE INDEX IF NOT EXISTS idx_users_department_id ON users (department_id);
CREATE INDEX IF NOT EXISTS idx_users_batch_id ON users (batch_id);
CREATE INDEX IF NOT EXISTS idx_elections_uni_status ON elections (university_id, status);
CREATE INDEX IF NOT EXISTS idx_positions_election_id ON positions (election_id);
CREATE INDEX IF NOT EXISTS idx_candidates_election_position ON candidates (election_id, position_id);
CREATE INDEX IF NOT EXISTS idx_cand_apps_election_status ON candidate_applications (election_id, status);
CREATE INDEX IF NOT EXISTS idx_vote_logs_election_user ON vote_logs (election_id, user_id);
CREATE INDEX IF NOT EXISTS idx_votes_election_pos_cand ON votes (election_id, position_id, candidate_id);
CREATE INDEX IF NOT EXISTS idx_audit_logs_uni_created ON audit_logs (university_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_audit_logs_rate_limit ON audit_logs (ip_address, action, created_at);
CREATE INDEX IF NOT EXISTS idx_messages_uni_recv_read ON messages (university_id, receiver_id, is_read);
CREATE INDEX IF NOT EXISTS idx_messages_thread_created ON messages (sender_id, receiver_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_notifications_user_read_created ON notifications (user_id, is_read, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_sessions_user_id ON sessions (user_id);
CREATE INDEX IF NOT EXISTS idx_sessions_last_activity ON sessions (last_activity);
CREATE INDEX IF NOT EXISTS idx_announcements_uni_created ON announcements (university_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_debate_events_elec_date ON debate_events (election_id, event_date);

-- 6. Additive FK junction tables for comma-separated scopes (8.7)
CREATE TABLE IF NOT EXISTS election_allowed_departments (
    election_id INT NOT NULL REFERENCES elections(id) ON DELETE CASCADE,
    department_id INT NOT NULL REFERENCES departments(id) ON DELETE CASCADE,
    PRIMARY KEY (election_id, department_id)
);

CREATE TABLE IF NOT EXISTS election_allowed_batches (
    election_id INT NOT NULL REFERENCES elections(id) ON DELETE CASCADE,
    batch_id INT NOT NULL REFERENCES batches(id) ON DELETE CASCADE,
    PRIMARY KEY (election_id, batch_id)
);

CREATE TABLE IF NOT EXISTS commissioner_departments (
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    department_id INT NOT NULL REFERENCES departments(id) ON DELETE CASCADE,
    PRIMARY KEY (user_id, department_id)
);

-- Backfill valid IDs from legacy CSV columns (safe & idempotent)
INSERT INTO election_allowed_departments (election_id, department_id)
SELECT e.id, d.id
FROM elections e
CROSS JOIN LATERAL unnest(string_to_array(COALESCE(e.allowed_departments, ''), ',')) AS raw(val)
JOIN departments d ON d.id = NULLIF(regexp_replace(trim(raw.val), '[^0-9]', '', 'g'), '')::INT
ON CONFLICT DO NOTHING;

INSERT INTO election_allowed_batches (election_id, batch_id)
SELECT e.id, b.id
FROM elections e
CROSS JOIN LATERAL unnest(string_to_array(COALESCE(e.allowed_batches, ''), ',')) AS raw(val)
JOIN batches b ON b.id = NULLIF(regexp_replace(trim(raw.val), '[^0-9]', '', 'g'), '')::INT
ON CONFLICT DO NOTHING;

INSERT INTO commissioner_departments (user_id, department_id)
SELECT u.id, d.id
FROM users u
CROSS JOIN LATERAL unnest(string_to_array(COALESCE(u.commissioner_departments, ''), ',')) AS raw(val)
JOIN departments d ON d.id = NULLIF(regexp_replace(trim(raw.val), '[^0-9]', '', 'g'), '')::INT
ON CONFLICT DO NOTHING;
