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
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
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
    commissioner_scope VARCHAR(50) DEFAULT 'university',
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
    allowed_departments TEXT,
    allowed_batches TEXT,
    prevent_dummy_votes BOOLEAN NOT NULL DEFAULT TRUE,
    created_by INT NOT NULL REFERENCES users(id),
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- positions table
CREATE TABLE positions (
    id SERIAL PRIMARY KEY,
    election_id INT NOT NULL REFERENCES elections(id) ON DELETE CASCADE,
    name VARCHAR(100) NOT NULL,
    minimum_vote_limit INT NOT NULL DEFAULT 1,
    maximum_vote_limit INT NOT NULL DEFAULT 1,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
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
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- candidates table
CREATE TABLE candidates (
    id SERIAL PRIMARY KEY,
    application_id INT UNIQUE NOT NULL REFERENCES candidate_applications(id) ON DELETE CASCADE,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    election_id INT NOT NULL REFERENCES elections(id) ON DELETE CASCADE,
    position_id INT NOT NULL REFERENCES positions(id) ON DELETE CASCADE,
    votes_count INT NOT NULL DEFAULT 0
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

-- vote_logs table (Prevents duplicate voting attempts, Voter Identity)
CREATE TABLE vote_logs (
    id SERIAL PRIMARY KEY,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    election_id INT NOT NULL REFERENCES elections(id) ON DELETE CASCADE,
    position_id INT NOT NULL REFERENCES positions(id) ON DELETE CASCADE,
    voted_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT unique_vote_prevention UNIQUE (user_id, election_id, position_id)
);

-- vote_receipts table (Enables verification that a vote was logged anonymously)
CREATE TABLE vote_receipts (
    id SERIAL PRIMARY KEY,
    election_id INT NOT NULL REFERENCES elections(id) ON DELETE CASCADE,
    receipt_token VARCHAR(64) UNIQUE NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- votes table (Decoupled anonymous storage - contains choice and receipt, NO user_id)
CREATE TABLE votes (
    id SERIAL PRIMARY KEY,
    election_id INT NOT NULL REFERENCES elections(id) ON DELETE CASCADE,
    position_id INT NOT NULL REFERENCES positions(id) ON DELETE CASCADE,
    candidate_id INT NOT NULL REFERENCES candidates(id) ON DELETE CASCADE,
    receipt_token VARCHAR(64) NOT NULL,
    created_date DATE NOT NULL DEFAULT CURRENT_DATE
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
    email VARCHAR(150) NOT NULL,
    token VARCHAR(64) UNIQUE NOT NULL,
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
    CONSTRAINT unique_setting UNIQUE (university_id, setting_key)
);

-- -----------------------------------------------------------------------------
-- 4. CREATE DATABASE SEARCH INDEXES (PERFORMANCE TUNING)
-- -----------------------------------------------------------------------------
CREATE INDEX idx_universities_slug ON universities(slug);
CREATE INDEX idx_users_student_id ON users(student_id);
CREATE INDEX idx_users_email ON users(email);
CREATE INDEX idx_users_status ON users(status);
CREATE INDEX idx_elections_status ON elections(status);
CREATE INDEX idx_elections_start_time ON elections(start_time);
CREATE INDEX idx_candidate_applications_status ON candidate_applications(status);
CREATE INDEX idx_votes_receipt_token ON votes(receipt_token);
CREATE INDEX idx_audit_logs_action ON audit_logs(action);
CREATE INDEX idx_messages_read ON messages(is_read);
CREATE INDEX idx_notifications_read ON notifications(is_read);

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

-- User Status Modification audit logger
CREATE OR REPLACE FUNCTION log_user_status_change()
RETURNS TRIGGER AS $$
BEGIN
    IF (OLD.status IS DISTINCT FROM NEW.status) THEN
        INSERT INTO audit_logs (university_id, user_id, action, details, ip_address, user_agent)
        VALUES (
            NEW.university_id, 
            NEW.id, 
            'user_status_updated', 
            'Status changed from ' || OLD.status || ' to ' || NEW.status, 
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

-- Election Status Transition audit logger
CREATE OR REPLACE FUNCTION log_election_status_change()
RETURNS TRIGGER AS $$
BEGIN
    IF (OLD.status IS DISTINCT FROM NEW.status) THEN
        INSERT INTO audit_logs (university_id, user_id, action, details, ip_address, user_agent)
        VALUES (
            NEW.university_id, 
            NEW.created_by, 
            'election_status_updated', 
            'Election status changed from ' || OLD.status || ' to ' || NEW.status, 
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

-- Candidate Application Review audit logger
CREATE OR REPLACE FUNCTION log_candidate_application_status_change()
RETURNS TRIGGER AS $$
BEGIN
    IF (OLD.status IS DISTINCT FROM NEW.status) THEN
        INSERT INTO audit_logs (university_id, user_id, action, details, ip_address, user_agent)
        VALUES (
            (SELECT university_id FROM users WHERE id = NEW.user_id),
            NEW.user_id,
            'candidate_application_status_updated', 
            'Candidacy status changed from ' || OLD.status || ' to ' || NEW.status || '. Reason: ' || COALESCE(NEW.rejected_reason, 'None'), 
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
