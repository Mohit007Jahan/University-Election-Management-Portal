-- =============================================================================
-- UNIVERSITY ELECTION MANAGEMENT PLATFORM (UEMP) - POSTGRESQL SCHEMA (SUPABASE)
-- =============================================================================
-- Unified Database script for setting up the cloud PostgreSQL database.
-- Run this script inside the Supabase SQL Editor.
-- =============================================================================

-- -----------------------------------------------------------------------------
-- 1. DROP EXISTING CONSTRAINTS AND TABLES (FOR CLEAN RE-INSTALLS)
-- -----------------------------------------------------------------------------
DROP TABLE IF EXISTS settings CASCADE;
DROP TABLE IF EXISTS backup_logs CASCADE;
DROP TABLE IF EXISTS admin_activity_logs CASCADE;
DROP TABLE IF EXISTS sessions CASCADE;
DROP TABLE IF EXISTS password_resets CASCADE;
DROP TABLE IF EXISTS debate_events CASCADE;
DROP TABLE IF EXISTS messages CASCADE;
DROP TABLE IF EXISTS notifications CASCADE;
DROP TABLE IF EXISTS announcements CASCADE;
DROP TABLE IF EXISTS audit_logs CASCADE;
DROP TABLE IF EXISTS votes CASCADE;
DROP TABLE IF EXISTS vote_receipts CASCADE;
DROP TABLE IF EXISTS vote_logs CASCADE;
DROP TABLE IF EXISTS campaign_pages CASCADE;
DROP TABLE IF EXISTS candidates CASCADE;
DROP TABLE IF EXISTS candidate_applications CASCADE;
DROP TABLE IF EXISTS positions CASCADE;
DROP TABLE IF EXISTS elections CASCADE;
DROP TABLE IF EXISTS users CASCADE;
DROP TABLE IF EXISTS batches CASCADE;
DROP TABLE IF EXISTS departments CASCADE;
DROP TABLE IF EXISTS faculties CASCADE;
DROP TABLE IF EXISTS universities CASCADE;
DROP TABLE IF EXISTS roles CASCADE;

-- Drop custom types if they exist
DROP TYPE IF EXISTS backup_status CASCADE;
DROP TYPE IF EXISTS announcement_type CASCADE;
DROP TYPE IF EXISTS application_status CASCADE;
DROP TYPE IF EXISTS election_status CASCADE;
DROP TYPE IF EXISTS user_status CASCADE;

-- -----------------------------------------------------------------------------
-- 2. CREATE CUSTOM ENUM TYPES
-- -----------------------------------------------------------------------------
CREATE TYPE user_status AS ENUM ('pending', 'verified', 'suspended', 'rejected');
CREATE TYPE election_status AS ENUM ('draft', 'registration_open', 'candidate_application', 'candidate_verification', 'campaign_period', 'voting_period', 'result_verification', 'result_publication', 'archive');
CREATE TYPE application_status AS ENUM ('pending', 'approved', 'rejected');
CREATE TYPE announcement_type AS ENUM ('general', 'election', 'reminder', 'result');
CREATE TYPE backup_status AS ENUM ('success', 'failed');

-- -----------------------------------------------------------------------------
-- 3. CREATE DATA TABLES
-- -----------------------------------------------------------------------------

-- roles table
CREATE TABLE roles (
    id SERIAL PRIMARY KEY,
    name VARCHAR(50) UNIQUE NOT NULL
);

-- universities table (Multi-tenancy root)
CREATE TABLE universities (
    id SERIAL PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    slug VARCHAR(100) UNIQUE NOT NULL,
    domain VARCHAR(150) UNIQUE,
    logo VARCHAR(255),
    status VARCHAR(50) NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'suspended')),
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT universities_slug_not_reserved CHECK (
        LOWER(slug) ~ '^[a-z0-9]([a-z0-9-]*[a-z0-9])?$'
        AND LOWER(slug) <> ALL (ARRAY['admin','auth','superadmin','commissioner','user','users','candidate','candidates','election','elections','vote','votes','pages','assets','public','api','install','sw','health','favicon','login','logout','register','robots','sitemap','static','uploads','uemp','storage','config','controllers','models','middleware','services','views','tests','logo','manifest','offline'])
    )
);

-- faculties table
CREATE TABLE faculties (
    id SERIAL PRIMARY KEY,
    university_id INT NOT NULL REFERENCES universities(id) ON DELETE CASCADE,
    name VARCHAR(150) NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- departments table
CREATE TABLE departments (
    id SERIAL PRIMARY KEY,
    faculty_id INT NOT NULL REFERENCES faculties(id) ON DELETE CASCADE,
    name VARCHAR(150) NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- batches table
CREATE TABLE batches (
    id SERIAL PRIMARY KEY,
    department_id INT NOT NULL REFERENCES departments(id) ON DELETE CASCADE,
    name VARCHAR(50) NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- users table (Voter Registry & Staff profiles)
CREATE TABLE users (
    id SERIAL PRIMARY KEY,
    university_id INT NOT NULL REFERENCES universities(id) ON DELETE CASCADE,
    student_id VARCHAR(50) NOT NULL,
    full_name VARCHAR(150) NOT NULL,
    email VARCHAR(150) NOT NULL,
    phone VARCHAR(20),
    department_id INT REFERENCES departments(id) ON DELETE SET NULL,
    batch_id INT REFERENCES batches(id) ON DELETE SET NULL,
    photo VARCHAR(255),
    password_hash VARCHAR(255) NOT NULL,
    role_id INT NOT NULL REFERENCES roles(id),
    status user_status NOT NULL DEFAULT 'pending',
    email_verified BOOLEAN NOT NULL DEFAULT FALSE,
    commissioner_scope VARCHAR(50) DEFAULT 'university' CHECK (commissioner_scope IN ('university','department','combined')),
    commissioner_departments TEXT DEFAULT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT unique_univ_student UNIQUE (university_id, student_id),
    CONSTRAINT unique_univ_email UNIQUE (university_id, email)
);

-- elections table
CREATE TABLE elections (
    id SERIAL PRIMARY KEY,
    university_id INT NOT NULL REFERENCES universities(id) ON DELETE CASCADE,
    title VARCHAR(150) NOT NULL,
    description TEXT,
    start_time TIMESTAMPTZ NOT NULL,
    end_time TIMESTAMPTZ NOT NULL,
    status election_status NOT NULL DEFAULT 'draft',
    scope VARCHAR(50) NOT NULL DEFAULT 'university',
    allowed_faculties TEXT,
    allowed_departments TEXT,
    allowed_batches TEXT,
    prevent_dummy_votes BOOLEAN NOT NULL DEFAULT TRUE,
    created_by INT NOT NULL REFERENCES users(id),
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT elections_valid_time_window CHECK (end_time > start_time),
    CONSTRAINT elections_valid_scope CHECK (scope IN ('university','faculty','department','batch'))
);

-- positions table
CREATE TABLE positions (
    id SERIAL PRIMARY KEY,
    election_id INT NOT NULL REFERENCES elections(id) ON DELETE CASCADE,
    name VARCHAR(100) NOT NULL,
    minimum_vote_limit INT NOT NULL DEFAULT 1,
    maximum_vote_limit INT NOT NULL DEFAULT 1,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT positions_valid_vote_limits CHECK (minimum_vote_limit >= 0 AND maximum_vote_limit >= minimum_vote_limit AND maximum_vote_limit >= 1)
);

-- candidate_applications table
CREATE TABLE candidate_applications (
    id SERIAL PRIMARY KEY,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    election_id INT NOT NULL REFERENCES elections(id) ON DELETE CASCADE,
    position_id INT NOT NULL REFERENCES positions(id) ON DELETE CASCADE,
    manifesto TEXT NOT NULL,
    photo VARCHAR(255),
    status application_status NOT NULL DEFAULT 'pending',
    rejected_reason TEXT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT unique_candidate_application UNIQUE (user_id, election_id, position_id)
);

-- candidates table
CREATE TABLE candidates (
    id SERIAL PRIMARY KEY,
    application_id INT UNIQUE NOT NULL REFERENCES candidate_applications(id) ON DELETE CASCADE,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    election_id INT NOT NULL REFERENCES elections(id) ON DELETE CASCADE,
    position_id INT NOT NULL REFERENCES positions(id) ON DELETE CASCADE,
    votes_count INT NOT NULL DEFAULT 0,
    CONSTRAINT unique_candidate_entry UNIQUE (user_id, election_id, position_id),
    CONSTRAINT unique_candidate_composite_key UNIQUE (id, position_id, election_id)
);

-- campaign_pages table
CREATE TABLE campaign_pages (
    id SERIAL PRIMARY KEY,
    candidate_id INT UNIQUE NOT NULL REFERENCES candidates(id) ON DELETE CASCADE,
    banner VARCHAR(255),
    biography TEXT,
    experience TEXT,
    manifesto TEXT,
    achievements TEXT,
    vision TEXT,
    mission TEXT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- vote_logs table (Prevents duplicate voting attempts, Voter Identity - UUIDv4 + coarsened UTC day bucket)
CREATE TABLE vote_logs (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    election_id INT NOT NULL REFERENCES elections(id) ON DELETE CASCADE,
    position_id INT NOT NULL REFERENCES positions(id) ON DELETE CASCADE,
    voted_at TIMESTAMPTZ NOT NULL DEFAULT (DATE_TRUNC('day', CURRENT_TIMESTAMP AT TIME ZONE 'UTC') AT TIME ZONE 'UTC'),
    CONSTRAINT unique_vote_prevention UNIQUE (user_id, election_id, position_id)
);

-- vote_receipts table (Keyed HMAC receipt hash - proves inclusion WITHOUT linking to candidate_id)
CREATE TABLE vote_receipts (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    election_id INT NOT NULL REFERENCES elections(id) ON DELETE CASCADE,
    receipt_hash VARCHAR(64) UNIQUE NOT NULL,
    positions_summary TEXT,
    created_date DATE NOT NULL DEFAULT CURRENT_DATE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT (DATE_TRUNC('day', CURRENT_TIMESTAMP AT TIME ZONE 'UTC') AT TIME ZONE 'UTC')
);

-- votes table (Decoupled anonymous storage - UUIDv4, NO user_id, NO receipt_token)
CREATE TABLE votes (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    election_id INT NOT NULL REFERENCES elections(id) ON DELETE CASCADE,
    position_id INT NOT NULL REFERENCES positions(id) ON DELETE CASCADE,
    candidate_id INT NOT NULL REFERENCES candidates(id) ON DELETE CASCADE,
    created_date DATE NOT NULL DEFAULT CURRENT_DATE,
    CONSTRAINT votes_candidate_race_fk FOREIGN KEY (candidate_id, position_id, election_id) REFERENCES candidates(id, position_id, election_id) ON DELETE CASCADE
);

-- audit_logs table (Security Event & System Logging)
CREATE TABLE audit_logs (
    id SERIAL PRIMARY KEY,
    university_id INT REFERENCES universities(id) ON DELETE SET NULL,
    user_id INT REFERENCES users(id) ON DELETE SET NULL,
    action VARCHAR(100) NOT NULL,
    details TEXT,
    ip_address VARCHAR(45) NOT NULL,
    user_agent VARCHAR(255),
    prev_hash VARCHAR(64),
    entry_hash VARCHAR(64),
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- announcements table
CREATE TABLE announcements (
    id SERIAL PRIMARY KEY,
    university_id INT NOT NULL REFERENCES universities(id) ON DELETE CASCADE,
    title VARCHAR(200) NOT NULL,
    content TEXT NOT NULL,
    type announcement_type NOT NULL DEFAULT 'general',
    created_by INT NOT NULL REFERENCES users(id),
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- notifications table
CREATE TABLE notifications (
    id SERIAL PRIMARY KEY,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    title VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    is_read BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- messages table
CREATE TABLE messages (
    id SERIAL PRIMARY KEY,
    university_id INT NOT NULL REFERENCES universities(id) ON DELETE CASCADE,
    sender_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    receiver_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    message_text TEXT NOT NULL,
    is_read BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- debate_events table
CREATE TABLE debate_events (
    id SERIAL PRIMARY KEY,
    election_id INT NOT NULL REFERENCES elections(id) ON DELETE CASCADE,
    title VARCHAR(150) NOT NULL,
    description TEXT,
    event_date TIMESTAMPTZ NOT NULL,
    location VARCHAR(255) NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- password_resets table
CREATE TABLE password_resets (
    id SERIAL PRIMARY KEY,
    university_id INT REFERENCES universities(id) ON DELETE CASCADE,
    email VARCHAR(150) NOT NULL,
    token VARCHAR(64) UNIQUE NOT NULL,
    attempts INT NOT NULL DEFAULT 0,
    used_at TIMESTAMPTZ DEFAULT NULL,
    expires_at TIMESTAMPTZ NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- sessions table (Database Session driver)
CREATE TABLE sessions (
    id VARCHAR(128) PRIMARY KEY,
    user_id INT REFERENCES users(id) ON DELETE CASCADE,
    ip_address VARCHAR(45),
    user_agent VARCHAR(255),
    last_activity TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    session_data TEXT NOT NULL
);

-- admin_activity_logs table
CREATE TABLE admin_activity_logs (
    id SERIAL PRIMARY KEY,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    action VARCHAR(100) NOT NULL,
    affected_table VARCHAR(50),
    record_id INT,
    details TEXT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- backup_logs table
CREATE TABLE backup_logs (
    id SERIAL PRIMARY KEY,
    university_id INT REFERENCES universities(id) ON DELETE SET NULL,
    file_name VARCHAR(255) NOT NULL,
    file_size INT NOT NULL,
    status backup_status NOT NULL,
    created_by INT NOT NULL REFERENCES users(id),
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- settings table
CREATE TABLE settings (
    id SERIAL PRIMARY KEY,
    university_id INT REFERENCES universities(id) ON DELETE CASCADE,
    setting_key VARCHAR(100) NOT NULL,
    setting_value TEXT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT unique_setting UNIQUE NULLS NOT DISTINCT (university_id, setting_key)
);

CREATE UNIQUE INDEX idx_settings_global_key ON settings (setting_key) WHERE university_id IS NULL;

-- Scope junction tables (normalized FK replacements for legacy CSV columns)
CREATE TABLE election_allowed_departments (
    election_id INT NOT NULL REFERENCES elections(id) ON DELETE CASCADE,
    department_id INT NOT NULL REFERENCES departments(id) ON DELETE CASCADE,
    PRIMARY KEY (election_id, department_id)
);

CREATE TABLE election_allowed_batches (
    election_id INT NOT NULL REFERENCES elections(id) ON DELETE CASCADE,
    batch_id INT NOT NULL REFERENCES batches(id) ON DELETE CASCADE,
    PRIMARY KEY (election_id, batch_id)
);

CREATE TABLE commissioner_departments (
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    department_id INT NOT NULL REFERENCES departments(id) ON DELETE CASCADE,
    PRIMARY KEY (user_id, department_id)
);

-- -----------------------------------------------------------------------------
-- 4. CREATE DATABASE SEARCH INDEXES (PERFORMANCE TUNING)
-- -----------------------------------------------------------------------------
CREATE INDEX idx_users_student_id ON users(student_id);
CREATE INDEX idx_users_email ON users(email);
CREATE INDEX idx_users_status ON users(status);
CREATE INDEX idx_users_uni_role_status ON users(university_id, role_id, status);
CREATE INDEX idx_users_department_id ON users(department_id);
CREATE INDEX idx_users_batch_id ON users(batch_id);
CREATE INDEX idx_elections_status ON elections(status);
CREATE INDEX idx_elections_uni_status ON elections(university_id, status);
CREATE INDEX idx_elections_start_time ON elections(start_time);
CREATE INDEX idx_positions_election_id ON positions(election_id);
CREATE INDEX idx_candidates_election_position ON candidates(election_id, position_id);
CREATE INDEX idx_candidate_applications_status ON candidate_applications(status);
CREATE INDEX idx_cand_apps_election_status ON candidate_applications(election_id, status);
CREATE INDEX idx_vote_logs_election_user ON vote_logs(election_id, user_id);
CREATE INDEX idx_votes_election_pos_cand ON votes(election_id, position_id, candidate_id);
CREATE INDEX idx_audit_logs_action ON audit_logs(action);
CREATE INDEX idx_audit_logs_uni_created ON audit_logs(university_id, created_at DESC);
CREATE INDEX idx_audit_logs_rate_limit ON audit_logs(ip_address, action, created_at);
CREATE INDEX idx_messages_read ON messages(is_read);
CREATE INDEX idx_messages_uni_recv_read ON messages(university_id, receiver_id, is_read);
CREATE INDEX idx_messages_thread_created ON messages(sender_id, receiver_id, created_at DESC);
CREATE INDEX idx_notifications_read ON notifications(is_read);
CREATE INDEX idx_notifications_user_read_created ON notifications(user_id, is_read, created_at DESC);
CREATE INDEX idx_sessions_user_id ON sessions(user_id);
CREATE INDEX idx_sessions_last_activity ON sessions(last_activity);
CREATE INDEX idx_announcements_uni_created ON announcements(university_id, created_at DESC);
CREATE INDEX idx_debate_events_elec_date ON debate_events(election_id, event_date);

-- -----------------------------------------------------------------------------
-- 5. TRIGGER FUNCTIONS (AUTOMATION AND AUDITING)
-- -----------------------------------------------------------------------------

-- Reusable timestamp trigger function
CREATE OR REPLACE FUNCTION update_updated_at_column()
RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = NOW();
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- 1. Timestamp Triggers
CREATE TRIGGER set_timestamp BEFORE UPDATE ON universities FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();
CREATE TRIGGER set_timestamp BEFORE UPDATE ON users FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();
CREATE TRIGGER set_timestamp BEFORE UPDATE ON elections FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();
CREATE TRIGGER set_timestamp BEFORE UPDATE ON candidate_applications FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();
CREATE TRIGGER set_timestamp BEFORE UPDATE ON campaign_pages FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();
CREATE TRIGGER set_timestamp BEFORE UPDATE ON announcements FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();
CREATE TRIGGER set_timestamp BEFORE UPDATE ON settings FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

-- 2. Audit triggers (Automated db-level administrative auditing)

-- User Status Modification audit logger (attributes real actor via app.current_user_id)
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

CREATE TRIGGER user_status_trigger
AFTER UPDATE OF status ON users
FOR EACH ROW EXECUTE FUNCTION log_user_status_change();

-- Election Status Transition audit logger (attributes real actor via app.current_user_id)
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

CREATE TRIGGER election_status_trigger
AFTER UPDATE OF status ON elections
FOR EACH ROW EXECUTE FUNCTION log_election_status_change();

-- Candidate Application Review audit logger (attributes real actor via app.current_user_id)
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

CREATE TRIGGER candidate_application_status_trigger
AFTER UPDATE OF status ON candidate_applications
FOR EACH ROW EXECUTE FUNCTION log_candidate_application_status_change();

-- -----------------------------------------------------------------------------
-- 6. DATA SEEDING (INITIAL FOUNDATIONS)
-- -----------------------------------------------------------------------------

-- Insert System Roles
INSERT INTO roles (name) VALUES 
('super_admin'),
('election_commissioner'),
('university_admin'),
('student')
ON CONFLICT (name) DO NOTHING;

-- Insert default master tenant University
INSERT INTO universities (name, slug, logo, status) VALUES
('Green University of Bangladesh', 'gub', 'gub_logo.png', 'active')
ON CONFLICT (slug) DO NOTHING;

-- Insert Mock Faculty, Department, and Batch
INSERT INTO faculties (university_id, name) VALUES (1, 'Faculty of Science & Engineering');
INSERT INTO departments (faculty_id, name) VALUES (1, 'Computer Science & Engineering');
INSERT INTO batches (department_id, name) VALUES (1, 'Batch 2022');
