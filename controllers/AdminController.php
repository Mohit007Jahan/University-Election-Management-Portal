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
require_once dirname(__DIR__) . '/services/UploadService.php';

class AdminController {
    /**
     * Resolve and verify that a target user belongs to the active university
     * tenant and respects the actor's role hierarchy (prevents cross-tenant IDORs
     * and privilege escalation).
     */
    private function requireTenantTargetUser(int $user_id, bool $block_self = true): ?array {
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        if ($user_id <= 0 || $uni_id <= 0) {
            return null;
        }
        $target = User::findById($user_id);
        if (!$target || (int)$target['university_id'] !== $uni_id) {
            return null;
        }
        if ($block_self && (int)$target['id'] === (int)($_SESSION['user_id'] ?? 0)) {
            return null;
        }
        $actor_role = $_SESSION['role_name'] ?? '';
        $target_role = $target['role_name'] ?? '';
        if ($actor_role === 'super_admin') {
            if ($target_role === 'super_admin') {
                return null;
            }
        } else {
            // University admins and commissioners may only manage students via /admin/*
            if ($target_role !== 'student') {
                return null;
            }
        }
        return $target;
    }

    /**
     * Enforce commissioner scope on election-level actions inside /admin/*.
     * Always returns true for super_admin / university_admin.
     */
    private function ensureCommissionerElectionScope(array $election): bool {
        if (($_SESSION['role_name'] ?? '') !== 'election_commissioner') {
            return true;
        }
        $actor = User::findById((int)($_SESSION['user_id'] ?? 0));
        if (!$actor) {
            return false;
        }
        return Policy::canAccessElection($actor, $election);
    }

    public function dashboard(): void {
        AdminMiddleware::handle('analytics.view');
        $page_title = 'Admin Dashboard';
        $extra_css = ['admin'];
        $uni_id = $_SESSION['university_id'];
        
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
        AdminMiddleware::handle('users.view');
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
        AdminMiddleware::handle('users.manage');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/user_management?error=invalid_request')); exit;
        }

        $uni_id = (int)$_SESSION['university_id'];
        $student_id = trim($_POST['student_id'] ?? '');
        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $role_id = (int)($_POST['role_id'] ?? 0);
        $status = $_POST['status'] ?? 'pending';
        $password = $_POST['password'] ?? '';
        $dept_id = (int)($_POST['department_id'] ?? 0);
        $batch_id = (int)($_POST['batch_id'] ?? 0);

        if (empty($student_id) || empty($full_name) || empty($email) || $role_id <= 0 || empty($password)) {
            header('Location: ' . url('/admin/user_management?error=missing_fields')); exit;
        }
        if (
            strlen($student_id) > 50 ||
            mb_strlen($full_name, 'UTF-8') > 150 ||
            strlen($email) > 150 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            !validate_phone($phone) ||
            !in_array($status, ['pending', 'verified', 'suspended', 'rejected'], true)
        ) {
            header('Location: ' . url('/admin/user_management?error=invalid_fields')); exit;
        }
        if (!is_valid_tenant_academic_unit($uni_id, $dept_id > 0 ? $dept_id : null, $batch_id > 0 ? $batch_id : null)) {
            header('Location: ' . url('/admin/user_management?error=invalid_academic_unit')); exit;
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
        AdminMiddleware::handle('elections.view');
        $page_title = 'Election Management';
        $extra_css = ['admin'];
        $uni_id = $_SESSION['university_id'];
        
        $all_elections = Election::findAllByUniversity($uni_id);
        $elections = array_values(array_filter($all_elections, fn(array $e): bool => $this->ensureCommissionerElectionScope($e)));
        $positions = [];
        $applications = [];
        $debates = [];
        if (!empty($elections)) {
            $db_batch = Database::getInstance();
            $eids = array_values(array_map(fn($e) => (int)$e['id'], $elections));
            $ph = implode(',', array_fill(0, count($eids), '?'));

            // Batch-load positions (1 query instead of N)
            $st_p = $db_batch->prepare("SELECT * FROM positions WHERE election_id IN ($ph) ORDER BY id ASC");
            $st_p->execute($eids);
            foreach ($st_p->fetchAll() as $row) {
                $positions[(int)$row['election_id']][] = $row;
            }

            // Batch-load candidate applications (1 query instead of N)
            $st_a = $db_batch->prepare("
                SELECT ca.*, c.id AS candidate_id, u.full_name, u.student_id, u.email, u.photo as user_photo,
                       u.phone, p.name as position_name, d.name as dept_name, b.name as batch_name
                FROM candidate_applications ca
                JOIN users u ON ca.user_id = u.id
                JOIN positions p ON ca.position_id = p.id
                LEFT JOIN candidates c ON c.application_id = ca.id
                LEFT JOIN departments d ON u.department_id = d.id
                LEFT JOIN batches b ON u.batch_id = b.id
                WHERE ca.election_id IN ($ph)
                ORDER BY ca.created_at DESC
            ");
            $st_a->execute($eids);
            foreach ($st_a->fetchAll() as $row) {
                $applications[(int)$row['election_id']][] = $row;
            }

            // Batch-load debate events (1 query instead of N)
            $st_d = $db_batch->prepare("
                SELECT d.*, e.title as election_title
                FROM debate_events d
                JOIN elections e ON d.election_id = e.id
                WHERE d.election_id IN ($ph)
                ORDER BY d.event_date ASC
            ");
            $st_d->execute($eids);
            foreach ($st_d->fetchAll() as $row) {
                $debates[(int)$row['election_id']][] = $row;
            }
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
        AdminMiddleware::handle('users.manage');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/user_management?error=invalid_request')); exit;
        }
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $user_id = (int)($_POST['user_id'] ?? 0);
        $target = $this->requireTenantTargetUser($user_id, false);
        if (!$target) {
            log_audit('unauthorized_user_verify', "Blocked verify attempt for user ID: $user_id", $uni_id, $_SESSION['user_id'] ?? null);
            header('Location: ' . url('/admin/user_management?error=verification_failed')); exit;
        }
        if (User::updateStatus($user_id, 'verified', $uni_id)) {
            if (!empty($target['email'])) {
                require_once dirname(__DIR__) . '/services/MailService.php';
                $name = (string)($target['full_name'] ?? 'Student');
                MailService::queue(
                    (string)$target['email'],
                    'Account Verified — UEMP',
                    "Hello {$name},\n\nYour student account has been verified by your university administrator. You can now sign in and participate in eligible campus elections.\n",
                    null,
                    true
                );
            }
            log_audit('user_verified', "Verified user ID: $user_id", $uni_id, $_SESSION['user_id']);
            header('Location: ' . url('/admin/user_management?success=user_verified'));
        } else {
            header('Location: ' . url('/admin/user_management?error=verification_failed'));
        }
        exit;
    }

    // POST: suspend user
    public function suspend_user(): void {
        AdminMiddleware::handle('users.manage');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/user_management?error=invalid_request')); exit;
        }
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $user_id = (int)($_POST['user_id'] ?? 0);
        $target = $this->requireTenantTargetUser($user_id, true);
        if (!$target) {
            log_audit('unauthorized_user_suspend', "Blocked suspend attempt for user ID: $user_id", $uni_id, $_SESSION['user_id'] ?? null);
            header('Location: ' . url('/admin/user_management?error=action_failed')); exit;
        }
        if (User::updateStatus($user_id, 'suspended', $uni_id)) {
            log_audit('user_suspended', "Suspended user ID: $user_id", $uni_id, $_SESSION['user_id']);
            header('Location: ' . url('/admin/user_management?success=user_suspended'));
        } else {
            header('Location: ' . url('/admin/user_management?error=action_failed'));
        }
        exit;
    }

    // POST: reject user
    public function reject_user(): void {
        AdminMiddleware::handle('users.manage');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/user_management?error=invalid_request')); exit;
        }
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $user_id = (int)($_POST['user_id'] ?? 0);
        $target = $this->requireTenantTargetUser($user_id, true);
        if (!$target) {
            log_audit('unauthorized_user_reject', "Blocked reject attempt for user ID: $user_id", $uni_id, $_SESSION['user_id'] ?? null);
            header('Location: ' . url('/admin/user_management?error=action_failed')); exit;
        }
        if (User::updateStatus($user_id, 'rejected', $uni_id)) {
            log_audit('user_rejected', "Rejected user ID: $user_id", $uni_id, $_SESSION['user_id']);
            header('Location: ' . url('/admin/user_management?success=user_rejected'));
        } else {
            header('Location: ' . url('/admin/user_management?error=action_failed'));
        }
        exit;
    }

    // POST: delete user
    public function delete_user(): void {
        AdminMiddleware::handle('users.manage');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/user_management?error=invalid_request')); exit;
        }
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $user_id = (int)($_POST['user_id'] ?? 0);
        $target = $this->requireTenantTargetUser($user_id, true);
        if (!$target) {
            log_audit('unauthorized_user_delete', "Blocked delete attempt for user ID: $user_id", $uni_id, $_SESSION['user_id'] ?? null);
            header('Location: ' . url('/admin/user_management?error=delete_failed')); exit;
        }
        if (User::deleteUser($user_id, $uni_id)) {
            log_audit('user_deleted', "Deleted user ID: $user_id", $uni_id, $_SESSION['user_id']);
            header('Location: ' . url('/admin/user_management?success=user_deleted'));
        } else {
            header('Location: ' . url('/admin/user_management?error=delete_failed'));
        }
        exit;
    }

    // POST: create election
    public function create_election(): void {
        AdminMiddleware::handle('elections.setup');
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
        if (!Election::hasValidWindow($start_time, $end_time)) {
            header('Location: ' . url('/admin/election_management?error=invalid_time_window')); exit;
        }
        if (!in_array($scope, ['university', 'faculty', 'department', 'batch'], true)) {
            header('Location: ' . url('/admin/election_management?error=invalid_scope')); exit;
        }
        $allowed_faculties_arr = $_POST['allowed_faculties'] ?? [];
        $allowed_faculties = !empty($allowed_faculties_arr) ? implode(',', array_map('intval', (array)$allowed_faculties_arr)) : null;
        $data = [
            'university_id' => $_SESSION['university_id'],
            'title' => $title,
            'description' => $description,
            'start_time' => $start_time,
            'end_time' => $end_time,
            'status' => 'draft',
            'scope' => $scope,
            'allowed_faculties' => $allowed_faculties,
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
        AdminMiddleware::handle('elections.setup');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/election_management?error=invalid_request')); exit;
        }
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $election_id = (int)($_POST['election_id'] ?? 0);
        $election = $election_id > 0 ? Election::findById($election_id) : null;
        if (!$election || $uni_id <= 0 || (int)$election['university_id'] !== $uni_id) {
            log_audit('unauthorized_election_delete', "Blocked delete attempt for election ID: $election_id", $uni_id, $_SESSION['user_id'] ?? null);
            header('Location: ' . url('/admin/election_management?error=delete_failed')); exit;
        }
        if (Election::delete($election_id, $uni_id)) {
            log_audit('election_deleted', "Deleted election ID: $election_id", $uni_id, $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=election_deleted'));
        } else {
            header('Location: ' . url('/admin/election_management?error=delete_failed'));
        }
        exit;
    }

    // POST: transition election status
    public function transition_election(): void {
        AdminMiddleware::handle('elections.transition');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/election_management?error=invalid_request')); exit;
        }
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $election_id = (int)($_POST['election_id'] ?? 0);
        $new_status = $_POST['new_status'] ?? '';
        // result_verification -> result_publication MUST go through CommissionerController::approve_results()
        if ($new_status === 'result_publication' || !array_key_exists($new_status, Election::ALLOWED_TRANSITIONS)) {
            header('Location: ' . url('/admin/election_management?error=invalid_status')); exit;
        }
        $election = $election_id > 0 ? Election::findById($election_id) : null;
        if (!$election || $uni_id <= 0 || (int)$election['university_id'] !== $uni_id || !$this->ensureCommissionerElectionScope($election)) {
            log_audit('unauthorized_election_transition', "Blocked transition attempt for election ID: $election_id", $uni_id, $_SESSION['user_id'] ?? null);
            header('Location: ' . url('/admin/election_management?error=transition_failed')); exit;
        }
        $current_status = $election['status'] ?? '';
        if (!Election::canTransition($current_status, $new_status)) {
            header('Location: ' . url('/admin/election_management?error=invalid_transition')); exit;
        }
        // Pre-transition invariant: require >= 1 position and >= 1 approved candidate before opening voting_period
        if ($new_status === 'voting_period') {
            $pos_count = count(Position::findByElection($election_id));
            $cand_count = Candidate::countByElection($election_id);
            if ($pos_count < 1 || $cand_count < 1) {
                header('Location: ' . url('/admin/election_management?error=election_incomplete')); exit;
            }
        }
        if (Election::updateStatus($election_id, $new_status, $uni_id)) {
            log_audit('election_transitioned', "Election $election_id ($current_status -> $new_status)", $uni_id, $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=status_updated'));
        } else {
            header('Location: ' . url('/admin/election_management?error=transition_failed'));
        }
        exit;
    }

    // POST: add position
    public function add_position(): void {
        AdminMiddleware::handle('positions.manage');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/election_management?error=invalid_request')); exit;
        }
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $data = [
            'election_id' => (int)($_POST['election_id'] ?? 0),
            'name' => trim($_POST['position_name'] ?? ''),
            'minimum_vote_limit' => (int)($_POST['min_votes'] ?? 1),
            'maximum_vote_limit' => (int)($_POST['max_votes'] ?? 1)
        ];
        if (
            $data['election_id'] <= 0 ||
            empty($data['name']) ||
            mb_strlen($data['name'], 'UTF-8') > 100 ||
            $data['minimum_vote_limit'] < 0 ||
            $data['maximum_vote_limit'] < max(1, $data['minimum_vote_limit']) ||
            $uni_id <= 0
        ) {
            header('Location: ' . url('/admin/election_management?error=invalid_position')); exit;
        }
        $election = Election::findById($data['election_id']);
        if (!$election || (int)$election['university_id'] !== $uni_id) {
            log_audit('unauthorized_position_add', "Blocked position add for election ID: {$data['election_id']}", $uni_id, $_SESSION['user_id'] ?? null);
            header('Location: ' . url('/admin/election_management?error=invalid_election')); exit;
        }
        if (!in_array($election['status'], ['draft', 'registration_open', 'candidate_application'], true)) {
            header('Location: ' . url('/admin/election_management?error=election_locked')); exit;
        }
        Position::create($data);
        log_audit('position_added', "Added position '{$data['name']}' to election {$data['election_id']}", $uni_id, $_SESSION['user_id']);
        header('Location: ' . url('/admin/election_management?success=position_added'));
        exit;
    }

    // POST: delete position
    public function delete_position(): void {
        AdminMiddleware::handle('positions.manage');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/election_management?error=invalid_request')); exit;
        }
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $position_id = (int)($_POST['position_id'] ?? 0);
        $position = $position_id > 0 ? Position::findById($position_id) : null;
        $election = $position ? Election::findById((int)$position['election_id']) : null;
        if (!$position || !$election || (int)$election['university_id'] !== $uni_id) {
            header('Location: ' . url('/admin/election_management?error=delete_failed')); exit;
        }
        if (Election::isLocked((string)$election['status'])) {
            header('Location: ' . url('/admin/election_management?error=election_locked')); exit;
        }
        if (Position::delete($position_id, $uni_id)) {
            log_audit('position_deleted', "Deleted position ID: $position_id", $uni_id, $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=position_deleted'));
        } else {
            header('Location: ' . url('/admin/election_management?error=delete_failed'));
        }
        exit;
    }

    // POST: approve candidate
    public function approve_candidate(): void {
        AdminMiddleware::handle('candidates.review');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/election_management?error=invalid_request')); exit;
        }
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $app_id = (int)($_POST['application_id'] ?? 0);
        if ($app_id > 0 && $uni_id > 0 && ($_SESSION['role_name'] ?? '') === 'election_commissioner') {
            $db = Database::getInstance();
            $st = $db->prepare("SELECT e.* FROM candidate_applications ca JOIN elections e ON ca.election_id = e.id WHERE ca.id = :id LIMIT 1");
            $st->execute(['id' => $app_id]);
            $app_elec = $st->fetch();
            if (!$app_elec || !$this->ensureCommissionerElectionScope($app_elec)) {
                header('Location: ' . url('/admin/election_management?error=access_denied_scope')); exit;
            }
        }
        if ($app_id > 0 && $uni_id > 0 && Candidate::approveApplication($app_id, $uni_id)) {
            try {
                $db_m = Database::getInstance();
                $st_m = $db_m->prepare("SELECT u.email, u.full_name, e.title AS election_title FROM candidate_applications ca JOIN users u ON ca.user_id = u.id JOIN elections e ON ca.election_id = e.id WHERE ca.id = :id LIMIT 1");
                $st_m->execute(['id' => $app_id]);
                if ($row_m = $st_m->fetch()) {
                    require_once dirname(__DIR__) . '/services/MailService.php';
                    MailService::queue(
                        (string)$row_m['email'],
                        'Candidacy Approved — ' . (string)$row_m['election_title'],
                        "Hello {$row_m['full_name']},\n\nYour candidacy application for {$row_m['election_title']} has been approved. Visit your profile to edit your campaign page.\n",
                        null,
                        true
                    );
                }
            } catch (Throwable $e) {
                error_log('approve_candidate mail queue error: ' . $e->getMessage());
            }
            log_audit('candidate_approved', "Approved application ID: $app_id", $uni_id, $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=candidate_approved'));
        } else {
            header('Location: ' . url('/admin/election_management?error=approval_failed'));
        }
        exit;
    }

    // POST: reject candidate
    public function reject_candidate(): void {
        AdminMiddleware::handle('candidates.review');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/election_management?error=invalid_request')); exit;
        }
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $app_id = (int)($_POST['application_id'] ?? 0);
        if ($app_id > 0 && $uni_id > 0 && ($_SESSION['role_name'] ?? '') === 'election_commissioner') {
            $db = Database::getInstance();
            $st = $db->prepare("SELECT e.* FROM candidate_applications ca JOIN elections e ON ca.election_id = e.id WHERE ca.id = :id LIMIT 1");
            $st->execute(['id' => $app_id]);
            $app_elec = $st->fetch();
            if (!$app_elec || !$this->ensureCommissionerElectionScope($app_elec)) {
                header('Location: ' . url('/admin/election_management?error=access_denied_scope')); exit;
            }
        }
        $reason = trim($_POST['reason'] ?? 'No reason provided');
        if ($app_id > 0 && $uni_id > 0 && Candidate::rejectApplication($app_id, $reason, $uni_id)) {
            log_audit('candidate_rejected', "Rejected application ID: $app_id. Reason: $reason", $uni_id, $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=candidate_rejected'));
        } else {
            header('Location: ' . url('/admin/election_management?error=rejection_failed'));
        }
        exit;
    }

    public function sessions(): void {
        AdminMiddleware::handle('sessions.view');
        $page_title = 'Session Monitor';
        $extra_css = ['admin'];
        $uni_id = $_SESSION['university_id'];

        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("
                SELECT s.id, s.user_id, s.ip_address, s.user_agent, s.last_activity,
                       u.full_name, u.email, u.student_id, r.name as role_name 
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
        AdminMiddleware::handle('sessions.revoke');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/sessions?error=invalid_request')); exit;
        }

        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $session_id = trim($_POST['session_id'] ?? '');
        if (!empty($session_id) && $uni_id > 0) {
            try {
                $db = Database::getInstance();
                $stmt_chk = $db->prepare("
                    SELECT s.user_id, u.university_id, r.name AS role_name
                    FROM sessions s
                    JOIN users u ON s.user_id = u.id
                    JOIN roles r ON u.role_id = r.id
                    WHERE s.id = :id
                    LIMIT 1
                ");
                $stmt_chk->execute(['id' => $session_id]);
                $sess_owner = $stmt_chk->fetch();

                if (
                    !$sess_owner ||
                    (int)$sess_owner['university_id'] !== $uni_id ||
                    (int)$sess_owner['user_id'] === (int)$_SESSION['user_id'] ||
                    $sess_owner['role_name'] === 'super_admin'
                ) {
                    log_audit('unauthorized_session_revoke', "Blocked revoke attempt for session ID: $session_id", $uni_id, $_SESSION['user_id'] ?? null);
                    header('Location: ' . url('/admin/sessions?error=revocation_failed'));
                    exit;
                }

                $stmt = $db->prepare("DELETE FROM sessions WHERE id = :id");
                if ($stmt->execute(['id' => $session_id]) && $stmt->rowCount() > 0) {
                    log_audit('session_revoked_by_admin', "Admin revoked session ID: $session_id", $uni_id, $_SESSION['user_id']);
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
        AdminMiddleware::handle('analytics.view');
        $page_title = 'Election Analytics';
        $extra_css = ['admin'];
        $uni_id = $_SESSION['university_id'];

        $elections = array_values(array_filter(
            Election::findAllByUniversity($uni_id),
            fn(array $e): bool => $this->ensureCommissionerElectionScope($e)
        ));
        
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
            if ($selected_election) {
                $turnout_stats = Result::getTurnoutStats($selected_election_id, $uni_id);
                $dept_stats = Result::getDepartmentStats($selected_election_id, $uni_id);
                $batch_stats = Result::getBatchStats($selected_election_id, $uni_id);
                $faculty_stats = Result::getFacultyStats($selected_election_id, $uni_id);
            }
        }

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/admin/analytics.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    public function announcements(): void {
        AdminMiddleware::handle('announcements.view');
        $page_title = 'Announcements Manager';
        $extra_css = ['admin'];
        $uni_id = $_SESSION['university_id'];

        $announcements_list = Announcement::findAllByUniversity($uni_id);

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/admin/announcements.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    public function create_announcement(): void {
        AdminMiddleware::handle('announcements.manage');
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
                // Single set-based INSERT ... SELECT instead of per-student N+1 Notification::create() loop
                $notif_title = 'New Announcement: ' . $title;
                $notif_body = 'An administrator published a new announcement: ' . (mb_strlen($content, 'UTF-8') > 100 ? mb_substr($content, 0, 97, 'UTF-8') . '...' : $content);
                $st_n = Database::getInstance()->prepare("
                    INSERT INTO notifications (user_id, title, message, is_read)
                    SELECT u.id, :title, :message, FALSE
                    FROM users u
                    JOIN roles r ON u.role_id = r.id
                    WHERE u.university_id = :uni_id AND r.name = 'student' AND u.status = 'verified'
                ");
                $st_n->execute([
                    'title'   => $notif_title,
                    'message' => $notif_body,
                    'uni_id'  => (int)$_SESSION['university_id'],
                ]);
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
        AdminMiddleware::handle('announcements.manage');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/announcements?error=invalid_request')); exit;
        }

        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $announcement_id = (int)($_POST['announcement_id'] ?? 0);
        if ($announcement_id > 0 && $uni_id > 0 && Announcement::delete($announcement_id, $uni_id)) {
            log_audit('announcement_deleted', "Deleted announcement ID: $announcement_id", $uni_id, $_SESSION['user_id']);
            header('Location: ' . url('/admin/announcements?success=announcement_deleted'));
        } else {
            header('Location: ' . url('/admin/announcements?error=delete_failed'));
        }
        exit;
    }

    public function audit_logs(): void {
        AdminMiddleware::handle('audit.view');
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

    private function requireSuperAdminForBackups(): void {
        AdminMiddleware::handle();
        if (!has_role('super_admin')) {
            log_audit('unauthorized_backup_access', 'Non-superadmin attempted backup access', $_SESSION['university_id'] ?? null, $_SESSION['user_id'] ?? null);
            http_response_code(403);
            echo "<h1 style='text-align:center; margin-top:50px; color:#ef4444;'>403 Forbidden</h1>";
            echo "<p style='text-align:center;'>System-wide backups are restricted to Super Administrators.</p>";
            exit;
        }
    }

    public function backups(): void {
        $this->requireSuperAdminForBackups();
        $page_title = 'Backup Management';
        $extra_css = ['admin'];
        
        $backup_logs = Backup::getBackupLogs(20);

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/admin/backups.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    private function requireBackupReauth(): void {
        $password = (string)($_POST['confirm_password'] ?? '');
        $uid = (int)($_SESSION['user_id'] ?? 0);
        $hash = $uid > 0 ? User::getPasswordHashById($uid) : null;
        if ($password === '' || !$hash || !password_verify($password, $hash)) {
            log_audit('backup_reauth_failed', 'Invalid password supplied for backup export.', $_SESSION['university_id'] ?? null, $uid ?: null);
            header('Location: ' . url('/admin/backups?error=invalid_password'));
            exit;
        }
    }

    public function download_db_backup(): void {
        $this->requireSuperAdminForBackups();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/backups?error=invalid_request'));
            exit;
        }
        $this->requireBackupReauth();

        $filename = 'uemp_backup_' . date('Ymd_His') . '.sql';

        try {
            $db = Database::getInstance();
            $is_pgsql = ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql');
            
            $sql_content = "-- UEMP Database Data Backup\n";
            $sql_content .= "-- Generated at " . gmdate('Y-m-d H:i:s') . " UTC\n";
            $sql_content .= "-- Driver: " . ($is_pgsql ? 'pgsql' : 'sqlite') . "\n\n";

            // Exclude ephemeral/sensitive session rows from exported dump
            $tables = [
                'universities', 'faculties', 'departments', 'batches', 'roles', 'users', 
                'elections', 'positions', 'candidate_applications', 'candidates', 
                'campaign_pages', 'vote_logs', 'vote_receipts', 'votes', 'audit_logs', 
                'announcements', 'notifications', 'messages', 'debate_events', 
                'admin_activity_logs', 'backup_logs', 'settings'
            ];

            $sql_content .= "BEGIN;\n";
            if ($is_pgsql) {
                foreach (array_reverse($tables) as $table) {
                    $sql_content .= 'TRUNCATE TABLE "' . $table . '" CASCADE;' . "\n";
                }
            } else {
                foreach (array_reverse($tables) as $table) {
                    $sql_content .= 'DELETE FROM "' . $table . '";' . "\n";
                }
            }
            $sql_content .= "\n";

            foreach ($tables as $table) {
                $sql_content .= "-- Data for table " . $table . "\n";
                $stmt = $db->query('SELECT * FROM "' . $table . '"');
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

                if (!empty($rows)) {
                    $cols = array_keys($rows[0]);
                    $cols_str = implode(', ', array_map(function($c) {
                        return '"' . str_replace('"', '""', $c) . '"';
                    }, $cols));

                    foreach ($rows as $row) {
                        $vals = [];
                        foreach ($cols as $col) {
                            $val = $row[$col];
                            if ($val === null) {
                                $vals[] = 'NULL';
                            } elseif (is_bool($val)) {
                                $vals[] = $val ? 'TRUE' : 'FALSE';
                            } elseif (is_int($val) || is_float($val)) {
                                // Only leave true ints/floats unquoted — prevents corrupting leading-zero student IDs!
                                $vals[] = (string)$val;
                            } else {
                                $vals[] = $db->quote((string)$val);
                            }
                        }
                        $sql_content .= 'INSERT INTO "' . $table . '" (' . $cols_str . ') VALUES (' . implode(', ', $vals) . ");\n";
                    }
                }
                $sql_content .= "\n";
            }

            $sql_content .= "COMMIT;\n";

            $filesize = strlen($sql_content);
            $log_uni_id = !empty($_SESSION['university_id']) ? (int)$_SESSION['university_id'] : null;
            Backup::createBackupLog($filename, $filesize, 'success', $_SESSION['user_id'], $log_uni_id);
            log_audit('database_backup_downloaded', "Database backup SQL generated. Size: $filesize bytes", $_SESSION['university_id'], $_SESSION['user_id']);

            header('Content-Type: application/sql; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . $filesize);
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store, no-cache, must-revalidate, private');
            header('Pragma: no-cache');
            echo $sql_content;
            exit;

        } catch (Exception $e) {
            error_log("Database backup failed: " . $e->getMessage());
            $log_uni_id = !empty($_SESSION['university_id']) ? (int)$_SESSION['university_id'] : null;
            Backup::createBackupLog($filename, 0, 'failed', $_SESSION['user_id'], $log_uni_id);
            header('Location: ' . url('/admin/backups?error=db_backup_failed'));
            exit;
        }
    }

    public function download_uploads_backup(): void {
        $this->requireSuperAdminForBackups();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/backups?error=invalid_request'));
            exit;
        }
        $this->requireBackupReauth();
        
        $filename = 'uemp_uploads_' . date('Ymd_His') . '.zip';
        $zip_path = tempnam(sys_get_temp_dir(), 'uemp_zip_');

        try {
            if ($zip_path === false) {
                throw new Exception("Cannot allocate temporary archive file");
            }

            $zip = new ZipArchive();
            if ($zip->open($zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new Exception("Cannot create ZIP file");
            }

            $uploads_dir = realpath(UPLOAD_DIR);
            if ($uploads_dir !== false && is_dir($uploads_dir)) {
                $files = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($uploads_dir, RecursiveDirectoryIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::LEAVES_ONLY
                );

                foreach ($files as $file) {
                    if (!$file->isDir()) {
                        $base = $file->getFilename();
                        // Skip dotfiles (e.g. .htaccess, .gitkeep) and non-image scripts
                        if ($base[0] === '.' || !UploadService::isValidFilename($base)) {
                            continue;
                        }
                        $filePath = $file->getRealPath();
                        if ($filePath !== false && strpos($filePath, $uploads_dir . DIRECTORY_SEPARATOR) === 0) {
                            $relativePath = ltrim(substr($filePath, strlen($uploads_dir)), '/\\');
                            $zip->addFile($filePath, $relativePath);
                        }
                    }
                }
            }
            $zip->close();

            $filesize = filesize($zip_path);
            $log_uni_id = !empty($_SESSION['university_id']) ? (int)$_SESSION['university_id'] : null;
            Backup::createBackupLog($filename, (int)$filesize, 'success', $_SESSION['user_id'], $log_uni_id);
            log_audit('uploads_backup_downloaded', "Uploads archive ZIP generated. Size: $filesize bytes", $_SESSION['university_id'], $_SESSION['user_id']);

            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . $filesize);
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store, no-cache, must-revalidate, private');
            header('Pragma: no-cache');
            readfile($zip_path);
            exit;

        } catch (Exception $e) {
            error_log("Uploads backup failed: " . $e->getMessage());
            $log_uni_id = !empty($_SESSION['university_id']) ? (int)$_SESSION['university_id'] : null;
            Backup::createBackupLog($filename, 0, 'failed', $_SESSION['user_id'], $log_uni_id);
            header('Location: ' . url('/admin/backups?error=uploads_backup_failed'));
            exit;
        } finally {
            if (is_string($zip_path) && file_exists($zip_path)) {
                @unlink($zip_path);
            }
        }
    }

    public function restore_backup(): void {
        $this->requireSuperAdminForBackups();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/backups?error=invalid_request'));
            exit;
        }

        // Raw browser-uploaded SQL execution is permanently disabled (arbitrary SQL/RCE risk).
        log_audit('database_restore_blocked', 'Blocked web-based raw SQL restore attempt (use CLI pg_restore/psql).', $_SESSION['university_id'], $_SESSION['user_id']);
        header('Location: ' . url('/admin/backups?error=web_restore_disabled'));
        exit;
    }

    public function create_debate(): void {
        AdminMiddleware::handle('debates.manage');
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
        if (!$election || (int)$election['university_id'] !== (int)$_SESSION['university_id'] || !$this->ensureCommissionerElectionScope($election)) {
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

    public function update_debate(): void {
        AdminMiddleware::handle('debates.manage');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/election_management?error=invalid_request'));
            exit;
        }
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $debate_id = (int)($_POST['debate_id'] ?? 0);
        $title = trim((string)($_POST['title'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $event_date = trim((string)($_POST['event_date'] ?? ''));
        $location = trim((string)($_POST['location'] ?? ''));
        $livestream_url = trim((string)($_POST['livestream_url'] ?? ''));

        if ($debate_id <= 0 || $title === '' || $event_date === '' || $location === '') {
            header('Location: ' . url('/admin/election_management?error=missing_fields'));
            exit;
        }
        if ($livestream_url !== '' && !preg_match('#^https://#i', $livestream_url)) {
            header('Location: ' . url('/admin/election_management?error=invalid_livestream_url'));
            exit;
        }

        $debate = DebateEvent::findById($debate_id);
        $election = $debate ? Election::findById((int)$debate['election_id']) : null;
        if (!$debate || !$election || (int)$election['university_id'] !== $uni_id || !$this->ensureCommissionerElectionScope($election)) {
            header('Location: ' . url('/admin/election_management?error=invalid_debate'));
            exit;
        }

        if (DebateEvent::update($debate_id, [
            'title'          => $title,
            'description'    => $description,
            'event_date'     => $event_date,
            'location'       => $location,
            'livestream_url' => $livestream_url,
        ], $uni_id)) {
            log_audit('debate_updated', "Updated debate event ID $debate_id ('$title')", $uni_id, $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=debate_updated'));
        } else {
            header('Location: ' . url('/admin/election_management?error=update_failed'));
        }
        exit;
    }

    public function delete_debate(): void {
        AdminMiddleware::handle('debates.manage');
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
            SELECT e.* 
            FROM debate_events d
            JOIN elections e ON d.election_id = e.id
            WHERE d.id = :id AND e.university_id = :uni_id
            LIMIT 1
        ");
        $stmt->execute(['id' => $debate_id, 'uni_id' => $_SESSION['university_id']]);
        $debate_elec = $stmt->fetch();
        if (!$debate_elec) {
            header('Location: ' . url('/admin/election_management?error=debate_not_found'));
            exit;
        }
        if (!$this->ensureCommissionerElectionScope($debate_elec)) {
            header('Location: ' . url('/admin/election_management?error=access_denied_scope'));
            exit;
        }

        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        if (DebateEvent::delete($debate_id, $uni_id)) {
            log_audit('debate_deleted', "Deleted debate event ID: $debate_id", $uni_id, $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=debate_deleted'));
        } else {
            header('Location: ' . url('/admin/election_management?error=delete_failed'));
        }
        exit;
    }

    // POST: create candidate directly by admin
    public function create_candidate(): void {
        AdminMiddleware::handle('candidates.create');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/election_management?error=invalid_request'));
            exit;
        }

        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $election_id = (int)($_POST['election_id'] ?? 0);
        $student_id_input = trim($_POST['student_id'] ?? '');
        $position_id = (int)($_POST['position_id'] ?? 0);
        $manifesto = trim($_POST['manifesto'] ?? 'No manifesto provided.');

        if ($uni_id <= 0 || $election_id <= 0 || empty($student_id_input) || $position_id <= 0) {
            header('Location: ' . url('/admin/election_management?error=missing_fields'));
            exit;
        }

        // Verify election belongs to this university and is not locked for candidate additions
        $election = Election::findById($election_id);
        if (!$election || (int)$election['university_id'] !== $uni_id) {
            log_audit('unauthorized_candidate_create', "Blocked candidate create for election ID: $election_id", $uni_id, $_SESSION['user_id'] ?? null);
            header('Location: ' . url('/admin/election_management?error=invalid_election'));
            exit;
        }
        if (Election::isLocked((string)$election['status'])) {
            header('Location: ' . url('/admin/election_management?error=election_locked'));
            exit;
        }

        // Verify position belongs to this election
        $position = Position::findById($position_id);
        if (!$position || (int)$position['election_id'] !== $election_id) {
            header('Location: ' . url('/admin/election_management?error=invalid_position'));
            exit;
        }

        // Verify user exists and belongs to this university
        $db = Database::getInstance();
        $stmt = $db->prepare("SELECT id, status FROM users WHERE university_id = :uni_id AND student_id = :student_id LIMIT 1");
        $stmt->execute([
            'uni_id' => $uni_id,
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

        // Handle manifesto photo securely via UploadService
        $photo_filename = null;
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
            $upload = UploadService::storeImage($_FILES['photo'], 2 * 1024 * 1024, 'cand_');
            if (!$upload['ok']) {
                header('Location: ' . url('/admin/election_management?error=' . urlencode($upload['error'])));
                exit;
            }
            $photo_filename = $upload['filename'];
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
            UploadService::delete($photo_filename);
            header('Location: ' . url('/admin/election_management?error=candidate_creation_failed'));
        }
        exit;
    }

    // POST: update election rules and details
    public function update_election_rules(): void {
        AdminMiddleware::handle('elections.setup');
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

        if (!Election::hasValidWindow($start_time, $end_time)) {
            header('Location: ' . url('/admin/election_management?error=invalid_time_window'));
            exit;
        }
        if (!in_array($scope, ['university', 'faculty', 'department', 'batch'], true)) {
            header('Location: ' . url('/admin/election_management?error=invalid_scope'));
            exit;
        }

        // Verify ownership and lock state
        $election = Election::findById($election_id);
        if (!$election || (int)$election['university_id'] !== (int)$_SESSION['university_id'] || !$this->ensureCommissionerElectionScope($election)) {
            header('Location: ' . url('/admin/election_management?error=invalid_election'));
            exit;
        }
        if (Election::isLocked((string)$election['status'])) {
            header('Location: ' . url('/admin/election_management?error=election_locked'));
            exit;
        }

        $allowed_faculties_arr = $_POST['allowed_faculties'] ?? [];
        $allowed_faculties = !empty($allowed_faculties_arr) ? implode(',', array_map('intval', (array)$allowed_faculties_arr)) : ($election['allowed_faculties'] ?? null);

        $success = Election::update($election_id, [
            'title'               => $title,
            'description'         => $description,
            'start_time'          => $start_time,
            'end_time'            => $end_time,
            'scope'               => $scope,
            'allowed_faculties'   => $allowed_faculties,
            'allowed_departments' => $allowed_departments,
            'allowed_batches'     => $allowed_batches,
            'prevent_dummy_votes' => $prevent_dummy_votes
        ], (int)$_SESSION['university_id']);

        if ($success) {
            log_audit('election_rules_updated', "Updated rules for election $election_id", $_SESSION['university_id'], $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=rules_updated'));
        } else {
            header('Location: ' . url('/admin/election_management?error=update_failed'));
        }
        exit;
    }

    // POST: edit & update existing position (wires up Position::update)
    public function update_position(): void {
        AdminMiddleware::handle('positions.manage');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/election_management?error=invalid_request')); exit;
        }
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $position_id = (int)($_POST['position_id'] ?? 0);
        $name = trim((string)($_POST['position_name'] ?? ''));
        $min_votes = (int)($_POST['min_votes'] ?? 1);
        $max_votes = (int)($_POST['max_votes'] ?? 1);

        if ($position_id <= 0 || $name === '' || mb_strlen($name, 'UTF-8') > 100 || $min_votes < 0 || $max_votes < max(1, $min_votes)) {
            header('Location: ' . url('/admin/election_management?error=invalid_position')); exit;
        }

        $position = Position::findById($position_id);
        $election = $position ? Election::findById((int)$position['election_id']) : null;
        if (!$position || !$election || (int)$election['university_id'] !== $uni_id) {
            header('Location: ' . url('/admin/election_management?error=invalid_position')); exit;
        }
        if (Election::isLocked((string)$election['status'])) {
            header('Location: ' . url('/admin/election_management?error=election_locked')); exit;
        }

        if (Position::update($position_id, [
            'name'               => $name,
            'minimum_vote_limit' => $min_votes,
            'maximum_vote_limit' => $max_votes,
        ], $uni_id)) {
            log_audit('position_updated', "Updated position ID $position_id ('$name')", $uni_id, $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=position_updated'));
        } else {
            header('Location: ' . url('/admin/election_management?error=update_failed'));
        }
        exit;
    }

    // POST: disqualify an approved candidate with reason & notice
    public function disqualify_candidate(): void {
        AdminMiddleware::handle('candidates.review');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/election_management?error=invalid_request')); exit;
        }
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $candidate_id = (int)($_POST['candidate_id'] ?? 0);
        $reason = trim((string)($_POST['reason'] ?? ''));

        if ($candidate_id <= 0 || $reason === '') {
            header('Location: ' . url('/admin/election_management?error=missing_disqualification_reason')); exit;
        }

        $cand = Candidate::findById($candidate_id);
        $elec = $cand ? Election::findById((int)$cand['election_id']) : null;
        if (!$cand || !$elec || (int)$elec['university_id'] !== $uni_id) {
            header('Location: ' . url('/admin/election_management?error=invalid_candidate')); exit;
        }
        if (!$this->ensureCommissionerElectionScope($elec)) {
            header('Location: ' . url('/admin/election_management?error=access_denied_scope')); exit;
        }

        if (Candidate::disqualify($candidate_id, $reason, $uni_id)) {
            require_once dirname(__DIR__) . '/models/Notification.php';
            Notification::create((int)$cand['user_id'], 'Candidacy Disqualified', "Your candidacy for {$elec['title']} has been disqualified. Reason: $reason");
            log_audit('candidate_disqualified', "Disqualified candidate ID $candidate_id. Reason: $reason", $uni_id, $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=candidate_disqualified'));
        } else {
            header('Location: ' . url('/admin/election_management?error=disqualification_failed'));
        }
        exit;
    }

    // GET: Academic Structure CRUD (Faculties, Departments, Batches)
    public function academics(): void {
        AdminMiddleware::handle('users.manage');
        $page_title = 'Academic Structure';
        $extra_css = ['admin'];
        $uni_id = (int)($_SESSION['university_id'] ?? 0);

        $faculties = [];
        $departments = [];
        $batches = [];
        try {
            $db = Database::getInstance();
            $stF = $db->prepare("SELECT * FROM faculties WHERE university_id = :u ORDER BY is_archived ASC, name ASC");
            $stF->execute(['u' => $uni_id]);
            $faculties = $stF->fetchAll() ?: [];

            $stD = $db->prepare("
                SELECT d.*, f.name AS faculty_name
                FROM departments d
                JOIN faculties f ON d.faculty_id = f.id
                WHERE f.university_id = :u
                ORDER BY d.is_archived ASC, f.name ASC, d.name ASC
            ");
            $stD->execute(['u' => $uni_id]);
            $departments = $stD->fetchAll() ?: [];

            $stB = $db->prepare("
                SELECT b.*, d.name AS department_name, f.name AS faculty_name
                FROM batches b
                JOIN departments d ON b.department_id = d.id
                JOIN faculties f ON d.faculty_id = f.id
                WHERE f.university_id = :u
                ORDER BY b.is_archived ASC, d.name ASC, b.name ASC
            ");
            $stB->execute(['u' => $uni_id]);
            $batches = $stB->fetchAll() ?: [];
        } catch (Exception $e) {
            error_log('AdminController::academics error: ' . $e->getMessage());
        }

        $csrf_token = generate_csrf_token();
        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/admin/academics.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    public function create_faculty(): void {
        AdminMiddleware::handle('users.manage');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/academics?error=invalid_request')); exit;
        }
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        if ($uni_id <= 0 || $name === '' || mb_strlen($name, 'UTF-8') > 150) {
            header('Location: ' . url('/admin/academics?error=invalid_name')); exit;
        }
        $db = Database::getInstance();
        $st = $db->prepare("INSERT INTO faculties (university_id, name) VALUES (:u, :n)");
        $st->execute(['u' => $uni_id, 'n' => $name]);
        uemp_catalog_cache_clear();
        log_audit('faculty_created', "Created faculty: $name", $uni_id, $_SESSION['user_id']);
        header('Location: ' . url('/admin/academics?success=faculty_created'));
        exit;
    }

    public function update_faculty(): void {
        AdminMiddleware::handle('users.manage');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/academics?error=invalid_request')); exit;
        }
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $id = (int)($_POST['id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        if ($id <= 0 || $name === '' || mb_strlen($name, 'UTF-8') > 150) {
            header('Location: ' . url('/admin/academics?error=invalid_name')); exit;
        }
        $db = Database::getInstance();
        $st = $db->prepare("UPDATE faculties SET name = :n WHERE id = :id AND university_id = :u");
        $st->execute(['n' => $name, 'id' => $id, 'u' => $uni_id]);
        uemp_catalog_cache_clear();
        log_audit('faculty_updated', "Updated faculty ID $id -> $name", $uni_id, $_SESSION['user_id']);
        header('Location: ' . url('/admin/academics?success=faculty_updated'));
        exit;
    }

    public function archive_faculty(): void {
        AdminMiddleware::handle('users.manage');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/academics?error=invalid_request')); exit;
        }
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $id = (int)($_POST['id'] ?? 0);
        $archived = !empty($_POST['is_archived']) ? 1 : 0;
        $db = Database::getInstance();
        $st = $db->prepare("UPDATE faculties SET is_archived = :a WHERE id = :id AND university_id = :u");
        $st->bindValue(':a', (bool)$archived, PDO::PARAM_BOOL);
        $st->bindValue(':id', $id, PDO::PARAM_INT);
        $st->bindValue(':u', $uni_id, PDO::PARAM_INT);
        $st->execute();
        uemp_catalog_cache_clear();
        log_audit('faculty_archived', "Set faculty ID $id archived=$archived", $uni_id, $_SESSION['user_id']);
        header('Location: ' . url('/admin/academics?success=faculty_updated'));
        exit;
    }

    public function create_department(): void {
        AdminMiddleware::handle('users.manage');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/academics?error=invalid_request')); exit;
        }
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $faculty_id = (int)($_POST['faculty_id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        if ($faculty_id <= 0 || $name === '' || mb_strlen($name, 'UTF-8') > 150) {
            header('Location: ' . url('/admin/academics?error=invalid_department')); exit;
        }
        $db = Database::getInstance();
        $chk = $db->prepare("SELECT id FROM faculties WHERE id = :f AND university_id = :u LIMIT 1");
        $chk->execute(['f' => $faculty_id, 'u' => $uni_id]);
        if (!$chk->fetch()) {
            header('Location: ' . url('/admin/academics?error=invalid_faculty')); exit;
        }
        $st = $db->prepare("INSERT INTO departments (faculty_id, name) VALUES (:f, :n)");
        $st->execute(['f' => $faculty_id, 'n' => $name]);
        uemp_catalog_cache_clear();
        log_audit('department_created', "Created department: $name", $uni_id, $_SESSION['user_id']);
        header('Location: ' . url('/admin/academics?success=department_created'));
        exit;
    }

    public function update_department(): void {
        AdminMiddleware::handle('users.manage');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/academics?error=invalid_request')); exit;
        }
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $id = (int)($_POST['id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        if ($id <= 0 || $name === '' || mb_strlen($name, 'UTF-8') > 150) {
            header('Location: ' . url('/admin/academics?error=invalid_name')); exit;
        }
        $db = Database::getInstance();
        $st = $db->prepare("UPDATE departments SET name = :n WHERE id = :id AND faculty_id IN (SELECT id FROM faculties WHERE university_id = :u)");
        $st->execute(['n' => $name, 'id' => $id, 'u' => $uni_id]);
        uemp_catalog_cache_clear();
        log_audit('department_updated', "Updated department ID $id -> $name", $uni_id, $_SESSION['user_id']);
        header('Location: ' . url('/admin/academics?success=department_updated'));
        exit;
    }

    public function archive_department(): void {
        AdminMiddleware::handle('users.manage');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/academics?error=invalid_request')); exit;
        }
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $id = (int)($_POST['id'] ?? 0);
        $archived = !empty($_POST['is_archived']) ? 1 : 0;
        $db = Database::getInstance();
        $st = $db->prepare("UPDATE departments SET is_archived = :a WHERE id = :id AND faculty_id IN (SELECT id FROM faculties WHERE university_id = :u)");
        $st->bindValue(':a', (bool)$archived, PDO::PARAM_BOOL);
        $st->bindValue(':id', $id, PDO::PARAM_INT);
        $st->bindValue(':u', $uni_id, PDO::PARAM_INT);
        $st->execute();
        uemp_catalog_cache_clear();
        log_audit('department_archived', "Set department ID $id archived=$archived", $uni_id, $_SESSION['user_id']);
        header('Location: ' . url('/admin/academics?success=department_updated'));
        exit;
    }

    public function create_batch(): void {
        AdminMiddleware::handle('users.manage');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/academics?error=invalid_request')); exit;
        }
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $department_id = (int)($_POST['department_id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        if ($department_id <= 0 || $name === '' || mb_strlen($name, 'UTF-8') > 50) {
            header('Location: ' . url('/admin/academics?error=invalid_batch')); exit;
        }
        $db = Database::getInstance();
        $chk = $db->prepare("SELECT d.id FROM departments d JOIN faculties f ON d.faculty_id = f.id WHERE d.id = :d AND f.university_id = :u LIMIT 1");
        $chk->execute(['d' => $department_id, 'u' => $uni_id]);
        if (!$chk->fetch()) {
            header('Location: ' . url('/admin/academics?error=invalid_department')); exit;
        }
        $st = $db->prepare("INSERT INTO batches (department_id, name) VALUES (:d, :n)");
        $st->execute(['d' => $department_id, 'n' => $name]);
        uemp_catalog_cache_clear();
        log_audit('batch_created', "Created batch: $name", $uni_id, $_SESSION['user_id']);
        header('Location: ' . url('/admin/academics?success=batch_created'));
        exit;
    }

    public function update_batch(): void {
        AdminMiddleware::handle('users.manage');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/academics?error=invalid_request')); exit;
        }
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $id = (int)($_POST['id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        if ($id <= 0 || $name === '' || mb_strlen($name, 'UTF-8') > 50) {
            header('Location: ' . url('/admin/academics?error=invalid_name')); exit;
        }
        $db = Database::getInstance();
        $st = $db->prepare("UPDATE batches SET name = :n WHERE id = :id AND department_id IN (SELECT d.id FROM departments d JOIN faculties f ON d.faculty_id = f.id WHERE f.university_id = :u)");
        $st->execute(['n' => $name, 'id' => $id, 'u' => $uni_id]);
        uemp_catalog_cache_clear();
        log_audit('batch_updated', "Updated batch ID $id -> $name", $uni_id, $_SESSION['user_id']);
        header('Location: ' . url('/admin/academics?success=batch_updated'));
        exit;
    }

    public function archive_batch(): void {
        AdminMiddleware::handle('users.manage');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/academics?error=invalid_request')); exit;
        }
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $id = (int)($_POST['id'] ?? 0);
        $archived = !empty($_POST['is_archived']) ? 1 : 0;
        $db = Database::getInstance();
        $st = $db->prepare("UPDATE batches SET is_archived = :a WHERE id = :id AND department_id IN (SELECT d.id FROM departments d JOIN faculties f ON d.faculty_id = f.id WHERE f.university_id = :u)");
        $st->bindValue(':a', (bool)$archived, PDO::PARAM_BOOL);
        $st->bindValue(':id', $id, PDO::PARAM_INT);
        $st->bindValue(':u', $uni_id, PDO::PARAM_INT);
        $st->execute();
        uemp_catalog_cache_clear();
        log_audit('batch_archived', "Set batch ID $id archived=$archived", $uni_id, $_SESSION['user_id']);
        header('Location: ' . url('/admin/academics?success=batch_updated'));
        exit;
    }

    // GET: Formula-injection safe tenant-scoped CSV export of student voters
    public function export_voters_csv(): void {
        AdminMiddleware::handle('users.manage');
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $db = Database::getInstance();
        $st = $db->prepare("
            SELECT u.student_id, u.full_name, u.email, u.status, u.email_verified,
                   COALESCE(d.name, '') AS department, COALESCE(b.name, '') AS batch, u.created_at
            FROM users u
            JOIN roles r ON u.role_id = r.id
            LEFT JOIN departments d ON u.department_id = d.id
            LEFT JOIN batches b ON u.batch_id = b.id
            WHERE u.university_id = :u AND r.name = 'student'
            ORDER BY u.student_id ASC
        ");
        $st->execute(['u' => $uni_id]);
        $rows = $st->fetchAll() ?: [];

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="voters_roster_' . $uni_id . '.csv"');
        header('Cache-Control: no-store, no-cache, must-revalidate');

        $out = fopen('php://output', 'w');
        fputcsv($out, ['Student ID', 'Full Name', 'Email', 'Status', 'Email Verified', 'Department', 'Batch', 'Registered At']);
        foreach ($rows as $row) {
            fputcsv($out, [
                csv_escape_cell($row['student_id']),
                csv_escape_cell($row['full_name']),
                csv_escape_cell($row['email']),
                csv_escape_cell($row['status']),
                $row['email_verified'] ? 'yes' : 'no',
                csv_escape_cell($row['department']),
                csv_escape_cell($row['batch']),
                csv_escape_cell($row['created_at']),
            ]);
        }
        fclose($out);

        log_audit('voters_csv_exported', 'Exported ' . count($rows) . ' voter rows to CSV', $uni_id, $_SESSION['user_id']);
        exit;
    }

    // GET: Formula-injection safe tenant-scoped CSV export of election turnout
    public function export_turnout_csv(): void {
        AdminMiddleware::handle('analytics.view');
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        require_once dirname(__DIR__) . '/models/Result.php';
        $elections = Election::findAllByUniversity($uni_id);

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="election_turnout_' . $uni_id . '.csv"');
        header('Cache-Control: no-store, no-cache, must-revalidate');

        $out = fopen('php://output', 'w');
        fputcsv($out, ['Election ID', 'Title', 'Status', 'Scope', 'Total Eligible', 'Votes Cast', 'Turnout %']);
        foreach ($elections as $elec) {
            $stats = Result::getTurnoutStats((int)$elec['id'], $uni_id);
            fputcsv($out, [
                (int)$elec['id'],
                csv_escape_cell($elec['title']),
                csv_escape_cell($elec['status']),
                csv_escape_cell($elec['scope']),
                (int)($stats['total_voters'] ?? 0),
                (int)($stats['votes_cast'] ?? 0),
                (float)($stats['turnout_rate'] ?? 0),
            ]);
        }
        fclose($out);

        log_audit('turnout_csv_exported', 'Exported turnout CSV for ' . count($elections) . ' elections', $uni_id, $_SESSION['user_id']);
        exit;
    }

    // POST: Moderate a pending pre-debate student question (approve/reject)
    public function moderate_debate_question(): void {
        AdminMiddleware::handle('elections.manage');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/election_management?error=invalid_request')); exit;
        }
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $qid = (int)($_POST['question_id'] ?? 0);
        $action = ($_POST['decision'] ?? '') === 'approve' ? 'approved' : 'rejected';
        if ($qid <= 0 || $uni_id <= 0) {
            header('Location: ' . url('/admin/election_management?error=invalid_question')); exit;
        }
        try {
            $db = Database::getInstance();
            $st = $db->prepare("
                SELECT dq.id FROM debate_questions dq
                JOIN debate_events de ON dq.debate_id = de.id
                JOIN elections e ON de.election_id = e.id
                WHERE dq.id = :qid AND e.university_id = :u
                LIMIT 1
            ");
            $st->execute(['qid' => $qid, 'u' => $uni_id]);
            if (!$st->fetchColumn()) {
                header('Location: ' . url('/admin/election_management?error=unauthorized')); exit;
            }
            $db->prepare("UPDATE debate_questions SET status = :st WHERE id = :qid")
               ->execute(['st' => $action, 'qid' => $qid]);
            log_audit('debate_question_moderated', "Question #{$qid} marked {$action}", $uni_id, $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=question_moderated'));
        } catch (Throwable $e) {
            error_log('moderate_debate_question error: ' . $e->getMessage());
            header('Location: ' . url('/admin/election_management?error=debate_question_failed'));
        }
        exit;
    }

    // POST: Bulk student roster CSV import (tenant-scoped, dry-run supported, max 2 MB / 500 rows)
    public function import_voters_csv(): void {
        AdminMiddleware::handle('users.manage');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/user_management?error=invalid_request')); exit;
        }

        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        if ($uni_id <= 0) {
            header('Location: ' . url('/admin/user_management?error=invalid_university')); exit;
        }

        if (!isset($_FILES['csv_file']) || !is_array($_FILES['csv_file']) || ($_FILES['csv_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            header('Location: ' . url('/admin/user_management?error=csv_upload_failed')); exit;
        }

        $file = $_FILES['csv_file'];
        $size = (int)($file['size'] ?? 0);
        $orig_name = (string)($file['name'] ?? '');
        $tmp_path = (string)($file['tmp_name'] ?? '');
        $ext = strtolower(pathinfo($orig_name, PATHINFO_EXTENSION));

        if ($size <= 0 || $size > 2 * 1024 * 1024 || $ext !== 'csv' || !is_uploaded_file($tmp_path)) {
            header('Location: ' . url('/admin/user_management?error=invalid_csv_file')); exit;
        }

        if (class_exists('finfo')) {
            $fi = new finfo(FILEINFO_MIME_TYPE);
            $mime = (string)$fi->file($tmp_path);
            $allowed_mimes = ['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel', 'text/x-comma-separated-values', 'application/octet-stream'];
            if (!in_array($mime, $allowed_mimes, true)) {
                header('Location: ' . url('/admin/user_management?error=invalid_csv_file')); exit;
            }
        }

        $dry_run = !empty($_POST['dry_run']);
        $import_status = ($_POST['initial_status'] ?? 'pending') === 'verified' ? 'verified' : 'pending';
        $send_welcome = !empty($_POST['send_welcome']) && !$dry_run;

        $fh = @fopen($tmp_path, 'rb');
        if (!$fh) {
            header('Location: ' . url('/admin/user_management?error=csv_read_failed')); exit;
        }

        $raw_headers = fgetcsv($fh, 0, ',', '"', '\\');
        if (!is_array($raw_headers) || count($raw_headers) < 3) {
            fclose($fh);
            header('Location: ' . url('/admin/user_management?error=invalid_csv_headers')); exit;
        }

        // Strip UTF-8 BOM from first column if present
        $raw_headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$raw_headers[0]);
        $aliases = [
            'student_id'    => 'student_id',
            'studentid'     => 'student_id',
            'id'            => 'student_id',
            'roll'          => 'student_id',
            'full_name'     => 'full_name',
            'fullname'      => 'full_name',
            'name'          => 'full_name',
            'email'         => 'email',
            'email_address' => 'email',
            'phone'         => 'phone',
            'mobile'        => 'phone',
            'department'    => 'department',
            'dept'          => 'department',
            'batch'         => 'batch',
            'session'       => 'batch',
        ];
        $col_map = [];
        foreach ($raw_headers as $idx => $h) {
            $norm = preg_replace('/[\s\-]+/', '_', strtolower(trim((string)$h)));
            if (isset($aliases[$norm]) && !isset($col_map[$aliases[$norm]])) {
                $col_map[$aliases[$norm]] = $idx;
            }
        }
        foreach (['student_id', 'full_name', 'email'] as $req) {
            if (!isset($col_map[$req])) {
                fclose($fh);
                header('Location: ' . url('/admin/user_management?error=missing_csv_columns')); exit;
            }
        }

        $db = Database::getInstance();
        $student_role_id = (int)$db->query("SELECT id FROM roles WHERE name = 'student' LIMIT 1")->fetchColumn();
        if ($student_role_id <= 0) {
            fclose($fh);
            header('Location: ' . url('/admin/user_management?error=missing_student_role')); exit;
        }

        // Preload tenant academic catalogs & existing identifiers once (no N+1)
        $dept_map = [];
        $st_d = $db->prepare("
            SELECT d.id, LOWER(d.name) AS name_l
            FROM departments d
            JOIN faculties f ON d.faculty_id = f.id
            WHERE f.university_id = :u AND d.is_archived = FALSE AND f.is_archived = FALSE
        ");
        $st_d->execute(['u' => $uni_id]);
        foreach ($st_d->fetchAll() ?: [] as $d) {
            $dept_map[$d['name_l']] = (int)$d['id'];
        }

        $batch_map = [];
        $st_b = $db->prepare("
            SELECT b.id, b.department_id, LOWER(b.name) AS name_l
            FROM batches b
            JOIN departments d ON b.department_id = d.id
            JOIN faculties f ON d.faculty_id = f.id
            WHERE f.university_id = :u AND b.is_archived = FALSE
        ");
        $st_b->execute(['u' => $uni_id]);
        foreach ($st_b->fetchAll() ?: [] as $b) {
            $batch_map[(int)$b['department_id'] . '|' . $b['name_l']] = (int)$b['id'];
        }

        $existing_ids = [];
        $existing_emails = [];
        $st_u = $db->prepare("SELECT LOWER(student_id) AS sid, LOWER(email) AS em FROM users WHERE university_id = :u");
        $st_u->execute(['u' => $uni_id]);
        foreach ($st_u->fetchAll() ?: [] as $u) {
            $existing_ids[$u['sid']] = true;
            $existing_emails[$u['em']] = true;
        }

        if ($send_welcome) {
            require_once dirname(__DIR__) . '/services/MailService.php';
        }

        $report = [
            'dry_run'           => $dry_run,
            'total_rows'        => 0,
            'valid_rows'        => 0,
            'created'           => 0,
            'skipped_duplicate' => 0,
            'error_count'       => 0,
            'errors'            => [],
        ];
        $add_err = static function (string $msg) use (&$report): void {
            $report['error_count']++;
            if (count($report['errors']) < 25) {
                $report['errors'][] = $msg;
            }
        };

        $line_no = 1;
        $truncated = false;
        while (($row = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
            $line_no++;
            // Skip completely blank lines
            if (count($row) === 1 && trim((string)($row[0] ?? '')) === '') {
                continue;
            }
            if ($report['total_rows'] >= 500) {
                $truncated = true;
                break;
            }
            $report['total_rows']++;

            $sid   = trim((string)($row[$col_map['student_id']] ?? ''));
            $name  = trim((string)($row[$col_map['full_name']] ?? ''));
            $email = strtolower(trim((string)($row[$col_map['email']] ?? '')));
            $phone = isset($col_map['phone']) ? trim((string)($row[$col_map['phone']] ?? '')) : '';
            $dept_name = isset($col_map['department']) ? strtolower(trim((string)($row[$col_map['department']] ?? ''))) : '';
            $batch_name = isset($col_map['batch']) ? strtolower(trim((string)($row[$col_map['batch']] ?? ''))) : '';

            if ($sid === '' || $name === '' || $email === '') {
                $add_err("Row {$line_no}: missing student_id, full_name, or email.");
                continue;
            }
            if (strlen($sid) > 50 || mb_strlen($name, 'UTF-8') > 150 || strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $add_err("Row {$line_no}: invalid length or email format ({$sid}).");
                continue;
            }
            if ($phone !== '' && !validate_phone($phone)) {
                $add_err("Row {$line_no}: invalid phone format ({$sid}).");
                continue;
            }

            $sid_l = strtolower($sid);
            if (isset($existing_ids[$sid_l]) || isset($existing_emails[$email])) {
                $report['skipped_duplicate']++;
                continue;
            }

            $dept_id = null;
            if ($dept_name !== '') {
                if (!isset($dept_map[$dept_name])) {
                    $add_err("Row {$line_no}: unknown department '{$dept_name}' ({$sid}).");
                    continue;
                }
                $dept_id = $dept_map[$dept_name];
            }
            $batch_id = null;
            if ($batch_name !== '') {
                if ($dept_id === null || !isset($batch_map[$dept_id . '|' . $batch_name])) {
                    $add_err("Row {$line_no}: unknown batch '{$batch_name}' for department ({$sid}).");
                    continue;
                }
                $batch_id = $batch_map[$dept_id . '|' . $batch_name];
            }

            // Mark seen to prevent duplicates within the same file
            $existing_ids[$sid_l] = true;
            $existing_emails[$email] = true;
            $report['valid_rows']++;

            if ($dry_run) {
                continue;
            }

            try {
                // Strong random password; student sets their own password via Forgot Password
                $rand_pw = bin2hex(random_bytes(10)) . 'Aa1!';
                $new_id = User::create([
                    'university_id' => $uni_id,
                    'student_id'    => $sid,
                    'full_name'     => $name,
                    'email'         => $email,
                    'phone'         => $phone === '' ? null : $phone,
                    'department_id' => $dept_id,
                    'batch_id'      => $batch_id,
                    'password_hash' => password_hash($rand_pw, HASH_ALGORITHM, ['cost' => HASH_COST]),
                    'role_id'       => $student_role_id,
                    'status'        => $import_status,
                    'photo'         => null,
                ]);
                if ($new_id > 0) {
                    $report['created']++;
                    if ($send_welcome) {
                        $body = "Hello {$name},\n\n"
                              . "Your student account (ID: {$sid}) has been pre-registered on the University Election Management Platform.\n"
                              . "To activate access, use the 'Forgot Password' page with this email address to set your password.\n\n"
                              . "Status: {$import_status}";
                        MailService::queue($email, 'Welcome to UEMP — Set Your Account Password', $body);
                    }
                } else {
                    $add_err("Row {$line_no}: failed to save {$sid}.");
                }
            } catch (Throwable $e) {
                error_log('CSV import row failed: ' . $e->getMessage());
                $add_err("Row {$line_no}: database conflict for {$sid}.");
            }
        }
        fclose($fh);

        if ($truncated) {
            $add_err('Import capped at 500 data rows per upload; split remaining rows into another CSV.');
        }

        $_SESSION['csv_import_report'] = $report;
        $mode_label = $dry_run ? 'dry-run' : 'import';
        log_audit(
            'voters_csv_imported',
            "CSV {$mode_label}: total={$report['total_rows']}, valid={$report['valid_rows']}, created={$report['created']}, dupes={$report['skipped_duplicate']}, errors={$report['error_count']}",
            $uni_id,
            $_SESSION['user_id']
        );

        $flag = $dry_run ? 'csv_dry_run_complete' : 'csv_imported';
        header('Location: ' . url('/admin/user_management?success=' . $flag));
        exit;
    }

    // POST: Publish canonical SHA-256 Merkle root for a closed/published election
    public function publish_merkle_root(): void {
        AdminMiddleware::handle('elections.transition');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/admin/election_management?error=invalid_request')); exit;
        }
        $uni_id = (int)($_SESSION['university_id'] ?? 0);
        $election_id = (int)($_POST['election_id'] ?? 0);
        $elec = $election_id > 0 ? Election::findById($election_id) : null;
        if (!$elec || (int)$elec['university_id'] !== $uni_id || !$this->ensureCommissionerElectionScope($elec)) {
            header('Location: ' . url('/admin/election_management?error=invalid_election')); exit;
        }
        require_once dirname(__DIR__) . '/services/MerkleService.php';
        $res = MerkleService::publishElectionRoot($election_id);
        if ($res) {
            log_audit('merkle_root_published', "Published Merkle root for election ID $election_id: {$res['merkle_root']}", $uni_id, $_SESSION['user_id']);
            header('Location: ' . url('/admin/election_management?success=merkle_root_published'));
        } else {
            header('Location: ' . url('/admin/election_management?error=merkle_publish_failed'));
        }
        exit;
    }
}
