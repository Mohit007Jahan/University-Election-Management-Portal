<?php
if (!defined('UEMP_ALLOWED')) { exit('No direct script access allowed'); }

require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/models/User.php';
require_once dirname(__DIR__) . '/models/Election.php';
require_once dirname(__DIR__) . '/models/Candidate.php';
require_once dirname(__DIR__) . '/models/Position.php';
require_once dirname(__DIR__) . '/models/Vote.php';
require_once dirname(__DIR__) . '/middleware/AdminMiddleware.php';
require_once dirname(__DIR__) . '/models/Result.php';
require_once dirname(__DIR__) . '/models/Announcement.php';
require_once dirname(__DIR__) . '/models/Notification.php';
require_once dirname(__DIR__) . '/models/AuditLog.php';
require_once dirname(__DIR__) . '/models/Backup.php';
require_once dirname(__DIR__) . '/models/DebateEvent.php';

class AdminController {
    public function dashboard(): void {
        AdminMiddleware::handle();
        $page_title = 'Admin Dashboard';
        $extra_css = ['admin'];
        $uni_id = $_SESSION['university_id'];
        file_put_contents(dirname(__DIR__) . '/debug_dashboard.txt', print_r($_SESSION, true));
        
        // Query stats
        $total_users = User::countAll($uni_id);
        $user_status_counts = User::countByStatus($uni_id);
        $pending_users = $user_status_counts['pending'] ?? 0;
        $verified_users = $user_status_counts['verified'] ?? 0;
        $elections = Election::findAllByUniversity($uni_id);
        $total_elections = count($elections);
        $election_status_counts = Election::countByStatus($uni_id);
        $active_elections = $election_status_counts['voting_period'] ?? 0;
        $total_votes = Vote::countAllByUniversity($uni_id);
        $pending_user_list = User::findAllPending($uni_id);
        $recent_elections = array_slice($elections, 0, 5);
        
        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/admin/dashboard.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    public function user_management(): void {
        AdminMiddleware::handle();
        $page_title = 'User Management';
        $extra_css = ['admin'];
        $uni_id = $_SESSION['university_id'];
        
        $users = User::getAllByUniversity($uni_id);
        $user_status_counts = User::countByStatus($uni_id);
        $pending_count = $user_status_counts['pending'] ?? 0;
        
        $db = Database::getInstance();
        
        // Fetch all departments for this university
        $stmt_depts = $db->prepare("
            SELECT d.id, d.name 
            FROM departments d
            JOIN faculties f ON d.faculty_id = f.id
            WHERE f.university_id = :uni_id
            ORDER BY d.name ASC
        ");
        $stmt_depts->execute(['uni_id' => $uni_id]);
        $departments = $stmt_depts->fetchAll() ?: [];

        // Fetch all batches for this university
        $stmt_batches = $db->prepare("
            SELECT b.id, b.name, b.department_id
            FROM batches b
            JOIN departments d ON b.department_id = d.id
            JOIN faculties f ON d.faculty_id = f.id
            WHERE f.university_id = :uni_id
            ORDER BY d.name ASC, b.name ASC
        ");
        $stmt_batches->execute(['uni_id' => $uni_id]);
        $batches = $stmt_batches->fetchAll() ?: [];

        // Fetch roles
        $stmt_roles = $db->query("SELECT id, name FROM roles WHERE name IN ('university_admin', 'student') ORDER BY id ASC");
        $roles = $stmt_roles->fetchAll() ?: [];
        
        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/admin/user_management.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    // POST: create user inside university context
    public function create_user(): void {
        AdminMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/user_management?error=invalid_request')); exit;
        }

        $uni_id = (int)$_SESSION['university_id'];
        $student_id = trim($_POST['student_id'] ?? '');
        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $role_id = (int)$_POST['role_id'] ?? 0;
        $status = $_POST['status'] ?? 'pending';
        $password = $_POST['password'] ?? '';
        $dept_id = (int)$_POST['department_id'] ?? 0;
        $batch_id = (int)$_POST['batch_id'] ?? 0;

        if (empty($student_id) || empty($full_name) || empty($email) || $role_id <= 0 || empty($password)) {
            header('Location: ' . url('/admin/user_management?error=missing_fields')); exit;
        }

        // Validate password strength
        if (!is_strong_password($password)) {
            header('Location: ' . url('/admin/user_management?error=weak_password')); exit;
        }

        // Restrict role selection based on the creator's role
        $creator_role = $_SESSION['role_name'] ?? '';
        
        // Fetch role names to make sure we map correctly
        $db = Database::getInstance();
        $stmt_role = $db->prepare("SELECT name FROM roles WHERE id = :id LIMIT 1");
        $stmt_role->execute(['id' => $role_id]);
        $target_role_name = $stmt_role->fetchColumn();

        if (!$target_role_name) {
            header('Location: ' . url('/admin/user_management?error=invalid_role')); exit;
        }

        if ($creator_role === 'university_admin') {
            // University Admin can only create student
            if ($target_role_name !== 'student') {
                header('Location: ' . url('/admin/user_management?error=unauthorized_role_assignment')); exit;
            }
        } elseif ($creator_role === 'election_commissioner') {
            // Election Commissioner can create university_admin and student
            if (!in_array($target_role_name, ['university_admin', 'student'])) {
                header('Location: ' . url('/admin/user_management?error=unauthorized_role_assignment')); exit;
            }
        } elseif ($creator_role === 'super_admin') {
            // Super Admin can create any role
        } else {
            header('Location: ' . url('/admin/user_management?error=unauthorized')); exit;
        }

        try {
            // Check student_id/email uniqueness in university tenant
            $stmt_chk = $db->prepare("SELECT id FROM users WHERE university_id = :uni_id AND (email = :email OR student_id = :student_id) LIMIT 1");
            $stmt_chk->execute(['uni_id' => $uni_id, 'email' => $email, 'student_id' => $student_id]);
            if ($stmt_chk->fetch()) {
                header('Location: ' . url('/admin/user_management?error=user_already_exists')); exit;
            }

            $password_hash = password_hash($password, HASH_ALGORITHM, ['cost' => HASH_COST]);

            $user_data = [
                'university_id' => $uni_id,
                'student_id'    => $student_id,
                'full_name'     => $full_name,
                'email'         => $email,
                'phone'         => empty($phone) ? null : $phone,
                'department_id' => $dept_id > 0 ? $dept_id : null,
                'batch_id'      => $batch_id > 0 ? $batch_id : null,
                'password_hash' => $password_hash,
                'role_id'       => $role_id,
                'status'        => $status,
                'photo'         => null
            ];

            $new_user_id = User::create($user_data);
            if ($new_user_id > 0) {
                // If it is student, default to pending, otherwise verify email automatically
                if ($target_role_name !== 'student') {
                    $db->prepare("UPDATE users SET email_verified = TRUE WHERE id = :id")->execute(['id' => $new_user_id]);
                }
                log_audit('user_created_by_admin', "Created user: $full_name (Role: $target_role_name, Email: $email)", $uni_id, $_SESSION['user_id']);
                header('Location: ' . url('/admin/user_management?success=user_created'));
            } else {
                header('Location: ' . url('/admin/user_management?error=creation_failed'));
            }
        } catch (Exception $e) {
            error_log("AdminController::create_user error: " . $e->getMessage());
            header('Location: ' . url('/admin/user_management?error=db_error'));
        }
        exit;
    }

    public function election_management(): void {
        AdminMiddleware::handle();
        $page_title = 'Election Management';
        $extra_css = ['admin'];
        $uni_id = $_SESSION['university_id'];
        
        $elections = Election::findAllByUniversity($uni_id);
        $positions = [];
        $applications = [];
        foreach ($elections as $e) {
            $positions[$e['id']] = Position::findByElection($e['id']);
            $applications[$e['id']] = Candidate::findApplicationsByElection($e['id']);
        }

        $db = Database::getInstance();
        
        // Fetch all departments for this university
        $stmt_depts = $db->prepare("
            SELECT d.id, d.name 
            FROM departments d
            JOIN faculties f ON d.faculty_id = f.id
            WHERE f.university_id = :uni_id
            ORDER BY d.name ASC
        ");
        $stmt_depts->execute(['uni_id' => $uni_id]);
        $departments = $stmt_depts->fetchAll() ?: [];

        // Fetch all batches for this university
        $stmt_batches = $db->prepare("
            SELECT b.id, b.name, d.name as dept_name
            FROM batches b
            JOIN departments d ON b.department_id = d.id
            JOIN faculties f ON d.faculty_id = f.id
            WHERE f.university_id = :uni_id
            ORDER BY d.name ASC, b.name ASC
        ");
        $stmt_batches->execute(['uni_id' => $uni_id]);
        $batches = $stmt_batches->fetchAll() ?: [];
        
        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/admin/election_management.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    // POST: verify user
    public function verify_user(): void {
        AdminMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/user_management?error=invalid_request')); exit;
        }
        $user_id = (int)($_POST['user_id'] ?? 0);
        if ($user_id > 0 && User::updateStatus($user_id, 'verified')) {
            log_audit('user_verified', "Verified user ID: $user_id", $_SESSION['university_id'], $_SESSION['user_id']);
            header('Location: ' . url('/admin/user_management?success=user_verified'));
        } else {
            header('Location: ' . url('/admin/user_management?error=verification_failed'));
        }
        exit;
    }

    // POST: suspend user
    public function suspend_user(): void {
        AdminMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/user_management?error=invalid_request')); exit;
        }
        $user_id = (int)($_POST['user_id'] ?? 0);
        if ($user_id > 0 && User::updateStatus($user_id, 'suspended')) {
            log_audit('user_suspended', "Suspended user ID: $user_id", $_SESSION['university_id'], $_SESSION['user_id']);
            header('Location: ' . url('/admin/user_management?success=user_suspended'));
        } else {
            header('Location: ' . url('/admin/user_management?error=action_failed'));
        }
        exit;
    }

    // POST: reject user
    public function reject_user(): void {
        AdminMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/user_management?error=invalid_request')); exit;
        }
        $user_id = (int)($_POST['user_id'] ?? 0);
        if ($user_id > 0 && User::updateStatus($user_id, 'rejected')) {
            log_audit('user_rejected', "Rejected user ID: $user_id", $_SESSION['university_id'], $_SESSION['user_id']);
            header('Location: ' . url('/admin/user_management?success=user_rejected'));
        } else {
            header('Location: ' . url('/admin/user_management?error=action_failed'));
        }
        exit;
    }

    // POST: delete user
    public function delete_user(): void {
        AdminMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/user_management?error=invalid_request')); exit;
        }
        $user_id = (int)($_POST['user_id'] ?? 0);
        if ($user_id > 0 && User::deleteUser($user_id)) {
            log_audit('user_deleted', "Deleted user ID: $user_id", $_SESSION['university_id'], $_SESSION['user_id']);
            header('Location: ' . url('/admin/user_management?success=user_deleted'));
        } else {
            header('Location: ' . url('/admin/user_management?error=delete_failed'));
        }
        exit;
    }

    // POST: create election
    public function create_election(): void {
        AdminMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/election_management?error=invalid_request')); exit;
        }
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $start_time = $_POST['start_time'] ?? '';
        $end_time = $_POST['end_time'] ?? '';
        
        $scope = trim($_POST['scope'] ?? 'university');
        $allowed_departments_arr = $_POST['allowed_departments'] ?? [];
        $allowed_departments = !empty($allowed_departments_arr) ? implode(',', array_map('intval', (array)$allowed_departments_arr)) : null;

        $allowed_batches_arr = $_POST['allowed_batches'] ?? [];
        $allowed_batches = !empty($allowed_batches_arr) ? implode(',', array_map('intval', (array)$allowed_batches_arr)) : null;

        $prevent_dummy_votes = isset($_POST['prevent_dummy_votes']) ? 1 : 0;

        if (empty($title) || empty($start_time) || empty($end_time)) {
            header('Location: ' . url('/admin/election_management?error=missing_fields')); exit;
        }
        $data = [
            'university_id' => $_SESSION['university_id'],
            'title' => $title,
            'description' => $description,
            'start_time' => $start_time,
            'end_time' => $end_time,
            'status' => 'draft',
            'scope' => $scope,
            'allowed_departments' => $allowed_departments,
            'allowed_batches' => $allowed_batches,
            'prevent_dummy_votes' => $prevent_dummy_votes,
            'created_by' => $_SESSION['user_id']
        ];
        $id = Election::create($data);
        if ($id > 0) {
            log_audit('election_created', "Created election: $title (ID: $id)", $_SESSION['university_id'], $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=election_created'));
        } else {
            header('Location: ' . url('/admin/election_management?error=creation_failed'));
        }
        exit;
    }

    // POST: delete election
    public function delete_election(): void {
        AdminMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/election_management?error=invalid_request')); exit;
        }
        $election_id = (int)($_POST['election_id'] ?? 0);
        if ($election_id > 0 && Election::delete($election_id)) {
            log_audit('election_deleted', "Deleted election ID: $election_id", $_SESSION['university_id'], $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=election_deleted'));
        } else {
            header('Location: ' . url('/admin/election_management?error=delete_failed'));
        }
        exit;
    }

    // POST: transition election status
    public function transition_election(): void {
        AdminMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/election_management?error=invalid_request')); exit;
        }
        $election_id = (int)($_POST['election_id'] ?? 0);
        $new_status = $_POST['new_status'] ?? '';
        $allowed = ['draft','registration_open','candidate_application','candidate_verification','campaign_period','voting_period','result_verification','result_publication','archive'];
        if (!in_array($new_status, $allowed)) {
            header('Location: ' . url('/admin/election_management?error=invalid_status')); exit;
        }
        if ($election_id > 0 && Election::updateStatus($election_id, $new_status)) {
            log_audit('election_transitioned', "Election $election_id -> $new_status", $_SESSION['university_id'], $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=status_updated'));
        } else {
            header('Location: ' . url('/admin/election_management?error=transition_failed'));
        }
        exit;
    }

    // POST: add position
    public function add_position(): void {
        AdminMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/election_management?error=invalid_request')); exit;
        }
        $data = [
            'election_id' => (int)($_POST['election_id'] ?? 0),
            'name' => trim($_POST['position_name'] ?? ''),
            'minimum_vote_limit' => (int)($_POST['min_votes'] ?? 1),
            'maximum_vote_limit' => (int)($_POST['max_votes'] ?? 1)
        ];
        if ($data['election_id'] > 0 && !empty($data['name'])) {
            Position::create($data);
            log_audit('position_added', "Added position '{$data['name']}' to election {$data['election_id']}", $_SESSION['university_id'], $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=position_added'));
        } else {
            header('Location: ' . url('/admin/election_management?error=invalid_position'));
        }
        exit;
    }

    // POST: delete position
    public function delete_position(): void {
        AdminMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/election_management?error=invalid_request')); exit;
        }
        $position_id = (int)($_POST['position_id'] ?? 0);
        if ($position_id > 0 && Position::delete($position_id)) {
            log_audit('position_deleted', "Deleted position ID: $position_id", $_SESSION['university_id'], $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=position_deleted'));
        } else {
            header('Location: ' . url('/admin/election_management?error=delete_failed'));
        }
        exit;
    }

    // POST: approve candidate
    public function approve_candidate(): void {
        AdminMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/election_management?error=invalid_request')); exit;
        }
        $app_id = (int)($_POST['application_id'] ?? 0);
        if ($app_id > 0 && Candidate::approveApplication($app_id)) {
            log_audit('candidate_approved', "Approved application ID: $app_id", $_SESSION['university_id'], $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=candidate_approved'));
        } else {
            header('Location: ' . url('/admin/election_management?error=approval_failed'));
        }
        exit;
    }

    // POST: reject candidate
    public function reject_candidate(): void {
        AdminMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/election_management?error=invalid_request')); exit;
        }
        $app_id = (int)($_POST['application_id'] ?? 0);
        $reason = trim($_POST['reason'] ?? 'No reason provided');
        if ($app_id > 0 && Candidate::rejectApplication($app_id, $reason)) {
            log_audit('candidate_rejected', "Rejected application ID: $app_id. Reason: $reason", $_SESSION['university_id'], $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=candidate_rejected'));
        } else {
            header('Location: ' . url('/admin/election_management?error=rejection_failed'));
        }
        exit;
    }

    public function sessions(): void {
        AdminMiddleware::handle();
        $page_title = 'Session Monitor';
        $extra_css = ['admin'];
        $uni_id = $_SESSION['university_id'];

        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT s.*, u.full_name, u.email, u.student_id, r.name as role_name 
                FROM sessions s 
                JOIN users u ON s.user_id = u.id 
                JOIN roles r ON u.role_id = r.id 
                WHERE u.university_id = :uni_id 
                ORDER BY s.last_activity DESC
            ");
            $stmt->execute(['uni_id' => $uni_id]);
            $active_sessions = $stmt->fetchAll() ?: [];
        } catch (Exception $e) {
            $active_sessions = [];
            error_log("Failed to load active sessions: " . $e->getMessage());
        }

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/admin/sessions.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    // POST: revoke session
    public function revoke_session(): void {
        AdminMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/sessions?error=invalid_request')); exit;
        }

        $session_id = trim($_POST['session_id'] ?? '');
        if (!empty($session_id)) {
            try {
                $db = Database::getInstance();
                $stmt = $db->prepare("DELETE FROM sessions WHERE id = :id");
                if ($stmt->execute(['id' => $session_id])) {
                    log_audit('session_revoked_by_admin', "Admin revoked session ID: $session_id", $_SESSION['university_id'], $_SESSION['user_id']);
                    header('Location: ' . url('/admin/sessions?success=session_revoked'));
                } else {
                    header('Location: ' . url('/admin/sessions?error=revocation_failed'));
                }
            } catch (Exception $e) {
                error_log("Failed to revoke session: " . $e->getMessage());
                header('Location: ' . url('/admin/sessions?error=error_occurred'));
            }
        } else {
            header('Location: ' . url('/admin/sessions?error=missing_session_id'));
        }
        exit;
    }

    public function analytics(): void {
        AdminMiddleware::handle();
        $page_title = 'Election Analytics';
        $extra_css = ['admin'];
        $uni_id = $_SESSION['university_id'];

        $elections = Election::findAllByUniversity($uni_id);
        
        $selected_election_id = (int)($_GET['election_id'] ?? 0);
        if ($selected_election_id === 0 && !empty($elections)) {
            foreach ($elections as $e) {
                if (in_array($e['status'], ['voting_period', 'result_verification', 'result_publication', 'archive'])) {
                    $selected_election_id = $e['id'];
                    break;
                }
            }
            if ($selected_election_id === 0) {
                $selected_election_id = $elections[0]['id'];
            }
        }

        $turnout_stats = ['total_voters' => 0, 'voted_count' => 0, 'turnout_rate' => 0];
        $dept_stats = [];
        $batch_stats = [];
        $faculty_stats = [];
        $selected_election = null;

        if ($selected_election_id > 0) {
            foreach ($elections as $e) {
                if ((int)$e['id'] === $selected_election_id) {
                    $selected_election = $e;
                    break;
                }
            }
            $turnout_stats = Result::getTurnoutStats($selected_election_id, $uni_id);
            $dept_stats = Result::getDepartmentStats($selected_election_id, $uni_id);
            $batch_stats = Result::getBatchStats($selected_election_id, $uni_id);
            $faculty_stats = Result::getFacultyStats($selected_election_id, $uni_id);
        }

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/admin/analytics.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    public function announcements(): void {
        AdminMiddleware::handle();
        $page_title = 'Announcements Manager';
        $extra_css = ['admin'];
        $uni_id = $_SESSION['university_id'];

        $announcements_list = Announcement::findAllByUniversity($uni_id);

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/admin/announcements.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    public function create_announcement(): void {
        AdminMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/announcements?error=invalid_request')); exit;
        }

        $title = trim($_POST['title'] ?? '');
        $content = trim($_POST['content'] ?? '');
        $type = trim($_POST['type'] ?? 'general');

        if (empty($title) || empty($content)) {
            header('Location: ' . url('/admin/announcements?error=missing_fields')); exit;
        }

        $data = [
            'university_id' => $_SESSION['university_id'],
            'title'         => $title,
            'content'       => $content,
            'type'          => $type,
            'created_by'    => $_SESSION['user_id']
        ];

        $id = Announcement::create($data);
        if ($id > 0) {
            log_audit('announcement_created', "Created announcement '{$title}' (ID: $id)", $_SESSION['university_id'], $_SESSION['user_id']);
            
            try {
                $users = User::getAllByUniversity($_SESSION['university_id']);
                foreach ($users as $u) {
                    if ($u['role_name'] === 'student' && $u['status'] === 'verified') {
                        Notification::create((int)$u['id'], "New Announcement: " . $title, "An administrator published a new announcement: " . (strlen($content) > 100 ? substr($content, 0, 97) . '...' : $content));
                    }
                }
            } catch (Exception $e) {
                error_log("Failed to dispatch announcement notifications: " . $e->getMessage());
            }

            header('Location: ' . url('/admin/announcements?success=announcement_created'));
        } else {
            header('Location: ' . url('/admin/announcements?error=creation_failed'));
        }
        exit;
    }

    public function delete_announcement(): void {
        AdminMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/announcements?error=invalid_request')); exit;
        }

        $announcement_id = (int)($_POST['announcement_id'] ?? 0);
        if ($announcement_id > 0 && Announcement::delete($announcement_id)) {
            log_audit('announcement_deleted', "Deleted announcement ID: $announcement_id", $_SESSION['university_id'], $_SESSION['user_id']);
            header('Location: ' . url('/admin/announcements?success=announcement_deleted'));
        } else {
            header('Location: ' . url('/admin/announcements?error=delete_failed'));
        }
        exit;
    }

    public function audit_logs(): void {
        AdminMiddleware::handle();
        $page_title = 'System Audit Registry';
        $extra_css = ['admin'];
        $uni_id = $_SESSION['university_id'];

        $search = trim($_GET['search'] ?? '');
        $action_filter = trim($_GET['action_filter'] ?? '');
        $page = (int)($_GET['page'] ?? 1);
        if ($page < 1) $page = 1;

        $limit = 25;
        $offset = ($page - 1) * $limit;

        $logs = AuditLog::getPaginatedLogs($uni_id, $limit, $offset, $search, $action_filter);
        $total_logs = AuditLog::countAllLogs($uni_id, $search, $action_filter);
        $total_pages = ceil($total_logs / $limit);
        if ($total_pages < 1) $total_pages = 1;

        $actions_list = AuditLog::getDistinctActions($uni_id);

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/admin/audit_logs.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    public function backups(): void {
        AdminMiddleware::handle();
        $page_title = 'Backup Management';
        $extra_css = ['admin'];
        
        $backup_logs = Backup::getBackupLogs(20);

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/admin/backups.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    public function download_db_backup(): void {
        AdminMiddleware::handle();
        
        $uni_id = $_SESSION['university_id'];
        $filename = 'uemp_backup_' . date('Ymd_His') . '.sql';

        try {
            $db = Database::getInstance();
            
            $sql_content = "-- UEMP PostgreSQL Database Backup\n";
            $sql_content .= "-- Generated at " . date('Y-m-d H:i:s') . "\n";
            $sql_content .= "-- Tenant University ID: " . $uni_id . "\n\n";

            $schema_path = dirname(__DIR__) . '/database.sql';
            if (file_exists($schema_path)) {
                $sql_content .= file_get_contents($schema_path) . "\n\n";
            }

            $tables = [
                'universities', 'faculties', 'departments', 'batches', 'roles', 'users', 
                'elections', 'positions', 'candidate_applications', 'candidates', 
                'campaign_pages', 'vote_logs', 'vote_receipts', 'votes', 'audit_logs', 
                'announcements', 'notifications', 'messages', 'debate_events', 
                'password_resets', 'sessions', 'admin_activity_logs', 'backup_logs', 'settings'
            ];

            $sql_content .= "-- DATA RESTORE VALUES\n";
            $sql_content .= "BEGIN;\n";
            foreach (array_reverse($tables) as $table) {
                $sql_content .= "TRUNCATE TABLE " . $table . " CASCADE;\n";
            }
            $sql_content .= "\n";

            foreach ($tables as $table) {
                $sql_content .= "-- Dumping data for table " . $table . "\n";
                
                $stmt = $db->query("SELECT * FROM " . $table);
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

                if (!empty($rows)) {
                    $cols = array_keys($rows[0]);
                    $cols_str = implode(', ', array_map(function($c) { return '"' . $c . '"'; }, $cols));

                    foreach ($rows as $row) {
                        $vals = [];
                        foreach ($cols as $col) {
                            $val = $row[$col];
                            if ($val === null) {
                                $vals[] = 'NULL';
                            } elseif (is_bool($val)) {
                                $vals[] = $val ? 'TRUE' : 'FALSE';
                            } elseif (is_numeric($val)) {
                                $vals[] = $val;
                            } else {
                                $vals[] = $db->quote($val);
                            }
                        }
                        $sql_content .= "INSERT INTO " . $table . " (" . $cols_str . ") VALUES (" . implode(', ', $vals) . ");\n";
                    }
                }
                $sql_content .= "\n";
            }

            $sql_content .= "COMMIT;\n";

            $filesize = strlen($sql_content);
            Backup::createBackupLog($filename, $filesize, 'success', $_SESSION['user_id']);
            log_audit('database_backup_downloaded', "Database backup SQL generated. Size: $filesize bytes", $_SESSION['university_id'], $_SESSION['user_id']);

            header('Content-Type: application/sql');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . $filesize);
            echo $sql_content;
            exit;

        } catch (Exception $e) {
            error_log("Database backup failed: " . $e->getMessage());
            Backup::createBackupLog($filename, 0, 'failed', $_SESSION['user_id']);
            header('Location: ' . url('/admin/backups?error=db_backup_failed'));
            exit;
        }
    }

    public function download_uploads_backup(): void {
        AdminMiddleware::handle();
        
        $filename = 'uemp_uploads_' . date('Ymd_His') . '.zip';
        $zip_path = tempnam(sys_get_temp_dir(), 'zip');

        try {
            $zip = new ZipArchive();
            if ($zip->open($zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new Exception("Cannot create ZIP file");
            }

            $uploads_dir = UPLOAD_DIR;
            if (is_dir($uploads_dir)) {
                $files = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($uploads_dir),
                    RecursiveIteratorIterator::LEAVES_ONLY
                );

                foreach ($files as $name => $file) {
                    if (!$file->isDir()) {
                        $filePath = $file->getRealPath();
                        $relativePath = substr($filePath, strlen($uploads_dir) + 1);
                        $zip->addFile($filePath, $relativePath);
                    }
                }
            }
            $zip->close();

            $filesize = filesize($zip_path);
            Backup::createBackupLog($filename, $filesize, 'success', $_SESSION['user_id']);
            log_audit('uploads_backup_downloaded', "Uploads archive ZIP generated. Size: $filesize bytes", $_SESSION['university_id'], $_SESSION['user_id']);

            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . $filesize);
            readfile($zip_path);
            unlink($zip_path);
            exit;

        } catch (Exception $e) {
            error_log("Uploads backup failed: " . $e->getMessage());
            Backup::createBackupLog($filename, 0, 'failed', $_SESSION['user_id']);
            if (file_exists($zip_path)) {
                unlink($zip_path);
            }
            header('Location: ' . url('/admin/backups?error=uploads_backup_failed'));
            exit;
        }
    }

    public function restore_backup(): void {
        AdminMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/backups?error=invalid_request'));
            exit;
        }

        if (!isset($_FILES['backup_sql']) || $_FILES['backup_sql']['error'] !== UPLOAD_ERR_OK) {
            header('Location: ' . url('/admin/backups?error=file_upload_error'));
            exit;
        }

        $file_path = $_FILES['backup_sql']['tmp_name'];
        $sql_content = file_get_contents($file_path);

        if (empty($sql_content)) {
            header('Location: ' . url('/admin/backups?error=empty_file'));
            exit;
        }

        try {
            $db = Database::getInstance();
            // Execute SQL batch dump (transaction handled by SQL script itself)
            $db->exec($sql_content);

            log_audit('database_restored', "Database backup restored successfully.", $_SESSION['university_id'], $_SESSION['user_id']);
            header('Location: ' . url('/admin/backups?success=database_restored'));
        } catch (Exception $e) {
            error_log("Database restoration failed: " . $e->getMessage());
            header('Location: ' . url('/admin/backups?error=restoration_failed'));
        }
    }

    public function create_debate(): void {
        AdminMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/election_management?error=invalid_request'));
            exit;
        }

        $election_id = (int)($_POST['election_id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $event_date = trim($_POST['event_date'] ?? '');
        $location = trim($_POST['location'] ?? '');

        if ($election_id <= 0 || empty($title) || empty($event_date) || empty($location)) {
            header('Location: ' . url('/admin/election_management?error=missing_fields'));
            exit;
        }

        $election = Election::findById($election_id);
        if (!$election || (int)$election['university_id'] !== (int)$_SESSION['university_id']) {
            header('Location: ' . url('/admin/election_management?error=invalid_election'));
            exit;
        }

        $event_id = DebateEvent::create([
            'election_id' => $election_id,
            'title'       => $title,
            'description' => $description,
            'event_date'  => $event_date,
            'location'    => $location
        ]);

        if ($event_id > 0) {
            log_audit('debate_created', "Created debate event '{$title}' for election {$election_id} (ID: $event_id)", $_SESSION['university_id'], $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=debate_created'));
        } else {
            header('Location: ' . url('/admin/election_management?error=creation_failed'));
        }
        exit;
    }

    public function delete_debate(): void {
        AdminMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/election_management?error=invalid_request'));
            exit;
        }

        $debate_id = (int)($_POST['debate_id'] ?? 0);
        if ($debate_id <= 0) {
            header('Location: ' . url('/admin/election_management?error=invalid_debate'));
            exit;
        }

        $db = Database::getInstance();
        $stmt = $db->prepare("
            SELECT d.id 
            FROM debate_events d
            JOIN elections e ON d.election_id = e.id
            WHERE d.id = :id AND e.university_id = :uni_id
            LIMIT 1
        ");
        $stmt->execute(['id' => $debate_id, 'uni_id' => $_SESSION['university_id']]);
        if (!$stmt->fetch()) {
            header('Location: ' . url('/admin/election_management?error=debate_not_found'));
            exit;
        }

        if (DebateEvent::delete($debate_id)) {
            log_audit('debate_deleted', "Deleted debate event ID: $debate_id", $_SESSION['university_id'], $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=debate_deleted'));
        } else {
            header('Location: ' . url('/admin/election_management?error=delete_failed'));
        }
        exit;
    }

    // POST: create candidate directly by admin
    public function create_candidate(): void {
        AdminMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/election_management?error=invalid_request'));
            exit;
        }

        $election_id = (int)($_POST['election_id'] ?? 0);
        $student_id_input = trim($_POST['student_id'] ?? '');
        $position_id = (int)($_POST['position_id'] ?? 0);
        $manifesto = trim($_POST['manifesto'] ?? 'No manifesto provided.');

        if ($election_id <= 0 || empty($student_id_input) || $position_id <= 0) {
            header('Location: ' . url('/admin/election_management?error=missing_fields'));
            exit;
        }

        // Verify user exists and belongs to this university
        $db = Database::getInstance();
        $stmt = $db->prepare("SELECT id, status FROM users WHERE university_id = :uni_id AND student_id = :student_id LIMIT 1");
        $stmt->execute([
            'uni_id' => $_SESSION['university_id'],
            'student_id' => $student_id_input
        ]);
        $target_user = $stmt->fetch();

        if (!$target_user) {
            header('Location: ' . url('/admin/election_management?error=student_not_found'));
            exit;
        }

        if ($target_user['status'] !== 'verified') {
            header('Location: ' . url('/admin/election_management?error=student_not_verified'));
            exit;
        }

        // Check if already applied or candidate
        $existing = Candidate::findApplicationByUser((int)$target_user['id'], $election_id);
        if ($existing) {
            header('Location: ' . url('/admin/election_management?error=already_applied_or_candidate'));
            exit;
        }

        // Handle manifesto photo if provided
        $photo_filename = null;
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $file_tmp  = $_FILES['photo']['tmp_name'];
            $file_name = $_FILES['photo']['name'];
            $file_size = $_FILES['photo']['size'];
            
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime_type = finfo_file($finfo, $file_tmp);
            finfo_close($finfo);

            $allowed_mimes = ['image/jpeg', 'image/png'];
            if (in_array($mime_type, $allowed_mimes) && $file_size <= 2 * 1024 * 1024) {
                $extension = pathinfo($file_name, PATHINFO_EXTENSION);
                $photo_filename = 'cand_' . bin2hex(random_bytes(8)) . '.' . $extension;

                if (!is_dir(UPLOAD_DIR)) {
                    mkdir(UPLOAD_DIR, 0755, true);
                }
                move_uploaded_file($file_tmp, UPLOAD_DIR . '/' . $photo_filename);
            }
        }

        // Create direct candidate
        $success = Candidate::createDirectCandidate([
            'user_id'     => (int)$target_user['id'],
            'election_id' => $election_id,
            'position_id' => $position_id,
            'manifesto'   => $manifesto,
            'photo'       => $photo_filename
        ]);

        if ($success) {
            log_audit('candidate_created_by_admin', "Admin created candidate for User ID: {$target_user['id']} in election $election_id", $_SESSION['university_id'], $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=candidate_created'));
        } else {
            header('Location: ' . url('/admin/election_management?error=candidate_creation_failed'));
        }
        exit;
    }

    // POST: update election rules and details
    public function update_election_rules(): void {
        AdminMiddleware::handle();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/election_management?error=invalid_request'));
            exit;
        }

        $election_id = (int)($_POST['election_id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $start_time = $_POST['start_time'] ?? '';
        $end_time = $_POST['end_time'] ?? '';
        $scope = trim($_POST['scope'] ?? 'university');
        
        $allowed_departments_arr = $_POST['allowed_departments'] ?? [];
        $allowed_departments = !empty($allowed_departments_arr) ? implode(',', array_map('intval', (array)$allowed_departments_arr)) : null;

        $allowed_batches_arr = $_POST['allowed_batches'] ?? [];
        $allowed_batches = !empty($allowed_batches_arr) ? implode(',', array_map('intval', (array)$allowed_batches_arr)) : null;

        $prevent_dummy_votes = isset($_POST['prevent_dummy_votes']) ? 1 : 0;

        if ($election_id <= 0 || empty($title) || empty($start_time) || empty($end_time)) {
            header('Location: ' . url('/admin/election_management?error=missing_fields'));
            exit;
        }

        // Verify ownership
        $election = Election::findById($election_id);
        if (!$election || (int)$election['university_id'] !== (int)$_SESSION['university_id']) {
            header('Location: ' . url('/admin/election_management?error=invalid_election'));
            exit;
        }

        $success = Election::update($election_id, [
            'title'               => $title,
            'description'         => $description,
            'start_time'          => $start_time,
            'end_time'            => $end_time,
            'scope'               => $scope,
            'allowed_departments' => $allowed_departments,
            'allowed_batches'     => $allowed_batches,
            'prevent_dummy_votes' => $prevent_dummy_votes
        ]);

        if ($success) {
            log_audit('election_rules_updated', "Updated rules for election $election_id", $_SESSION['university_id'], $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=rules_updated'));
        } else {
            header('Location: ' . url('/admin/election_management?error=update_failed'));
        }
        exit;
    }
}
