<?php
/**
 * University Election Management Platform (UEMP)
 * Super Admin Controller
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/models/User.php';
require_once dirname(__DIR__) . '/middleware/AuthMiddleware.php';

class SuperAdminController {
    
    /**
     * Intercept and check strict Super Admin role access.
     */
    private function checkAccess(): void {
        AuthMiddleware::handle();
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if ($_SESSION['role_name'] !== 'super_admin') {
            http_response_code(403);
            echo "<h1 style='text-align:center; margin-top:50px; color:#ef4444;'>403 Forbidden</h1>";
            echo "<p style='text-align:center;'>Super Admin privilege required.</p>";
            exit;
        }
    }

    /**
     * List and manage University tenants.
     */
    public function universities(): void {
        $this->checkAccess();
        $page_title = 'Manage Universities';
        $extra_css = ['admin'];

        try {
            $db = Database::getInstance();
            $stmt = $db->query("SELECT * FROM universities ORDER BY id ASC");
            $universities = $stmt->fetchAll() ?: [];
        } catch (Exception $e) {
            error_log("Failed to fetch universities: " . $e->getMessage());
            $universities = [];
        }

        $csrf_token = generate_csrf_token();

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/superadmin/universities.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    /**
     * POST action: Create new university tenant.
     */
    public function create_university(): void {
        $this->checkAccess();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/superadmin/universities?error=invalid_request'));
            exit;
        }

        $name = trim($_POST['name'] ?? '');
        $slug = trim(strtolower($_POST['slug'] ?? ''));
        $domain = trim(strtolower($_POST['domain'] ?? ''));
        
        if (empty($name) || empty($slug)) {
            header('Location: ' . url('/superadmin/universities?error=missing_fields'));
            exit;
        }

        // Validate slug regex (only letters, numbers, hyphens)
        if (!preg_match('/^[a-z0-9\-]+$/', $slug)) {
            header('Location: ' . url('/superadmin/universities?error=invalid_slug'));
            exit;
        }

        try {
            $db = Database::getInstance();
            
            // Check if slug already exists
            $stmt_check = $db->prepare("SELECT id FROM universities WHERE slug = :slug LIMIT 1");
            $stmt_check->execute(['slug' => $slug]);
            if ($stmt_check->fetch()) {
                header('Location: ' . url('/superadmin/universities?error=slug_exists'));
                exit;
            }

            $stmt = $db->prepare("
                INSERT INTO universities (name, slug, domain, status)
                VALUES (:name, :slug, :domain, 'active')
            ");
            $stmt->execute([
                'name' => $name,
                'slug' => $slug,
                'domain' => empty($domain) ? null : $domain
            ]);
            $uni_id = $db->lastInsertId();

            // Auto-seed default Faculty, Department, and Batch
            if ($uni_id) {
                // Insert Faculty
                $stmt_fac = $db->prepare("INSERT INTO faculties (university_id, name) VALUES (:uni_id, :name) RETURNING id");
                $stmt_fac->execute([
                    'uni_id' => $uni_id,
                    'name'   => 'Faculty of Science & Engineering'
                ]);
                $fac_id = $stmt_fac->fetchColumn();

                // Insert Department
                $stmt_dept = $db->prepare("INSERT INTO departments (faculty_id, name) VALUES (:fac_id, :name) RETURNING id");
                $stmt_dept->execute([
                    'fac_id' => $fac_id,
                    'name'   => 'Computer Science & Engineering'
                ]);
                $dept_id = $stmt_dept->fetchColumn();

                // Insert Batch
                $stmt_batch = $db->prepare("INSERT INTO batches (department_id, name) VALUES (:dept_id, :name)");
                $stmt_batch->execute([
                    'dept_id' => $dept_id,
                    'name'   => 'Batch 2022'
                ]);
            }

            log_audit('university_created', "Created university: $name ($slug)", null, $_SESSION['user_id']);
            header('Location: ' . url('/superadmin/universities?success=university_created'));
        } catch (Exception $e) {
            error_log("Failed to create university: " . $e->getMessage());
            header('Location: ' . url('/superadmin/universities?error=creation_failed'));
        }
        exit;
    }

    /**
     * POST action: Toggle university status (active/suspended).
     */
    public function toggle_university_status(): void {
        $this->checkAccess();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/superadmin/universities?error=invalid_request'));
            exit;
        }

        $id = (int)($_POST['id'] ?? 0);
        $status = $_POST['status'] ?? 'active';

        if ($id <= 0 || !in_array($status, ['active', 'suspended'])) {
            header('Location: ' . url('/superadmin/universities?error=invalid_parameters'));
            exit;
        }

        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("UPDATE universities SET status = :status WHERE id = :id");
            $stmt->execute(['status' => $status, 'id' => $id]);

            log_audit('university_status_updated', "Updated university status (ID $id -> $status)", null, $_SESSION['user_id']);
            header('Location: ' . url('/superadmin/universities?success=status_updated'));
        } catch (Exception $e) {
            error_log("Failed to update university status: " . $e->getMessage());
            header('Location: ' . url('/superadmin/universities?error=update_failed'));
        }
        exit;
    }

    /**
     * List and manage Election Commissioners.
     */
    public function commissioners(): void {
        $this->checkAccess();
        $page_title = 'Manage Commissioners';
        $extra_css = ['admin'];

        try {
            $db = Database::getInstance();
            $stmt = $db->query("
                SELECT u.id, u.student_id, u.full_name, u.email, u.status, u.commissioner_scope, u.commissioner_departments, univ.name as university_name 
                FROM users u 
                JOIN roles r ON u.role_id = r.id 
                JOIN universities univ ON u.university_id = univ.id 
                WHERE r.name = 'election_commissioner' 
                ORDER BY u.created_at DESC
            ");
            $commissioners = $stmt->fetchAll() ?: [];
            
            // Get universities list for the assignment dropdown
            $univ_stmt = $db->query("SELECT id, name FROM universities WHERE status = 'active' ORDER BY name ASC");
            $universities = $univ_stmt->fetchAll() ?: [];
        } catch (Exception $e) {
            error_log("Failed to fetch commissioners/universities: " . $e->getMessage());
            $commissioners = [];
            $universities = [];
        }

        $csrf_token = generate_csrf_token();

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/superadmin/commissioners.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    /**
     * POST action: Create Election Commissioner account.
     */
    public function create_commissioner(): void {
        $this->checkAccess();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/superadmin/commissioners?error=invalid_request'));
            exit;
        }

        $university_id = (int)($_POST['university_id'] ?? 0);
        $student_id = trim($_POST['student_id'] ?? '');
        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $commissioner_scope = trim($_POST['commissioner_scope'] ?? 'university');
        $commissioner_depts_arr = $_POST['commissioner_departments'] ?? [];
        $commissioner_departments = !empty($commissioner_depts_arr) ? implode(',', array_map('intval', (array)$commissioner_depts_arr)) : null;

        if ($university_id <= 0 || empty($student_id) || empty($full_name) || empty($email) || empty($password)) {
            header('Location: ' . url('/superadmin/commissioners?error=missing_fields'));
            exit;
        }

        try {
            $db = Database::getInstance();

            // Resolve role ID of commissioner dynamically
            $stmt_role = $db->prepare("SELECT id FROM roles WHERE name = 'election_commissioner' LIMIT 1");
            $stmt_role->execute();
            $role_id = (int)$stmt_role->fetch()['id'];

            // Check uniqueness inside the tenant
            $stmt_check = $db->prepare("SELECT id FROM users WHERE university_id = :uni_id AND (email = :email OR student_id = :student_id) LIMIT 1");
            $stmt_check->execute(['uni_id' => $university_id, 'email' => $email, 'student_id' => $student_id]);
            if ($stmt_check->fetch()) {
                header('Location: ' . url('/superadmin/commissioners?error=user_exists'));
                exit;
            }

            $password_hash = password_hash($password, HASH_ALGORITHM, ['cost' => HASH_COST]);

            $stmt_ins = $db->prepare("
                INSERT INTO users (university_id, student_id, full_name, email, password_hash, role_id, status, email_verified, commissioner_scope, commissioner_departments)
                VALUES (:uni_id, :student_id, :full_name, :email, :password_hash, :role_id, 'verified', TRUE, :scope, :departments)
            ");
            $stmt_ins->execute([
                'uni_id' => $university_id,
                'student_id' => $student_id,
                'full_name' => $full_name,
                'email' => $email,
                'password_hash' => $password_hash,
                'role_id' => $role_id,
                'scope' => $commissioner_scope,
                'departments' => $commissioner_departments
            ]);

            log_audit('commissioner_created', "Created election commissioner: $full_name (Univ: $university_id)", $university_id, $_SESSION['user_id']);
            header('Location: ' . url('/superadmin/commissioners?success=commissioner_created'));
        } catch (Exception $e) {
            error_log("Failed to create commissioner: " . $e->getMessage());
            header('Location: ' . url('/superadmin/commissioners?error=creation_failed'));
        }
        exit;
    }

    /**
     * Global Settings Panel.
     */
    public function settings(): void {
        $this->checkAccess();
        $page_title = 'Global Config';
        $extra_css = ['admin'];

        try {
            $db = Database::getInstance();
            $stmt = $db->query("SELECT * FROM settings WHERE university_id IS NULL");
            $settings = $stmt->fetchAll() ?: [];
        } catch (Exception $e) {
            error_log("Failed to fetch settings: " . $e->getMessage());
            $settings = [];
        }

        $csrf_token = generate_csrf_token();

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/superadmin/settings.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    /**
     * POST action: Save global settings.
     */
    public function save_settings(): void {
        $this->checkAccess();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/superadmin/settings?error=invalid_request'));
            exit;
        }

        $configs = $_POST['config'] ?? [];

        try {
            $db = Database::getInstance();
            $db->beginTransaction();

            $stmt = $db->prepare("
                INSERT INTO settings (setting_key, setting_value, university_id)
                VALUES (:key, :value, NULL)
                ON CONFLICT (university_id, setting_key) 
                DO UPDATE SET setting_value = EXCLUDED.setting_value, updated_at = CURRENT_TIMESTAMP
            ");

            foreach ($configs as $key => $value) {
                $stmt->execute([
                    'key' => $key,
                    'value' => $value
                ]);
            }

            $db->commit();
            log_audit('global_settings_saved', 'Global system configuration updated', null, $_SESSION['user_id']);
            header('Location: ' . url('/superadmin/settings?success=settings_saved'));
        } catch (Exception $e) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            error_log("Failed to save global settings: " . $e->getMessage());
            header('Location: ' . url('/superadmin/settings?error=save_failed'));
        }
        exit;
    }

    /**
     * Platform-wide Global Analytics Panel.
     */
    public function analytics(): void {
        $this->checkAccess();
        $page_title = 'Global Analytics';
        $extra_css = ['admin'];

        try {
            $db = Database::getInstance();
            
            // Fetch global totals
            $totals = [
                'universities' => (int)$db->query("SELECT COUNT(*) FROM universities")->fetchColumn(),
                'commissioners' => (int)$db->query("
                    SELECT COUNT(*) FROM users u 
                    JOIN roles r ON u.role_id = r.id 
                    WHERE r.name = 'election_commissioner'
                ")->fetchColumn(),
                'voters' => (int)$db->query("SELECT COUNT(*) FROM users WHERE role_id = 4 AND status = 'verified'")->fetchColumn(),
                'elections' => (int)$db->query("SELECT COUNT(*) FROM elections")->fetchColumn(),
                'votes' => (int)$db->query("SELECT COUNT(*) FROM votes")->fetchColumn()
            ];

            // Fetch per-university statistics
            $univ_stats = $db->query("
                SELECT univ.id, univ.name, univ.slug, univ.status,
                       COUNT(DISTINCT u.id) as total_voters,
                       (SELECT COUNT(*) FROM elections WHERE university_id = univ.id) as total_elections,
                       (SELECT COUNT(*) FROM votes WHERE election_id IN (SELECT id FROM elections WHERE university_id = univ.id)) as total_votes
                FROM universities univ
                LEFT JOIN users u ON univ.id = u.university_id AND u.role_id = 4 AND u.status = 'verified'
                GROUP BY univ.id, univ.name, univ.slug, univ.status
                ORDER BY univ.name ASC
            ")->fetchAll() ?: [];

        } catch (Exception $e) {
            error_log("Failed to load global analytics: " . $e->getMessage());
            $totals = ['universities' => 0, 'commissioners' => 0, 'voters' => 0, 'elections' => 0, 'votes' => 0];
            $univ_stats = [];
        }

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/superadmin/analytics.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    /**
     * Platform-wide System Monitoring Panel.
     */
    public function monitoring(): void {
        $this->checkAccess();
        $page_title = 'System Monitoring';
        $extra_css = ['admin'];

        $search = trim($_GET['search'] ?? '');
        $page = (int)($_GET['page'] ?? 1);
        if ($page < 1) $page = 1;
        $limit = 25;
        $offset = ($page - 1) * $limit;

        try {
            $db = Database::getInstance();

            // Fetch active sessions count
            $active_sessions = (int)$db->query("SELECT COUNT(*) FROM sessions")->fetchColumn();

            // Fetch global system log records (all audit logs)
            $log_sql = "
                SELECT al.*, u.full_name, u.email, univ.name as university_name 
                FROM audit_logs al
                LEFT JOIN users u ON al.user_id = u.id
                LEFT JOIN universities univ ON al.university_id = univ.id
                WHERE 1=1
            ";
            $params = [];
            if (!empty($search)) {
                $log_sql .= " AND (al.action ILIKE :search OR al.details ILIKE :search OR u.full_name ILIKE :search OR univ.name ILIKE :search)";
                $params['search'] = '%' . $search . '%';
            }
            $log_sql .= " ORDER BY al.created_at DESC LIMIT :limit OFFSET :offset";

            $stmt = $db->prepare($log_sql);
            if (!empty($search)) {
                $stmt->bindValue(':search', $params['search'], PDO::PARAM_STR);
            }
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $system_logs = $stmt->fetchAll() ?: [];

            // Count total logs
            $count_sql = "
                SELECT COUNT(*) 
                FROM audit_logs al
                LEFT JOIN users u ON al.user_id = u.id
                LEFT JOIN universities univ ON al.university_id = univ.id
                WHERE 1=1
            ";
            if (!empty($search)) {
                $count_sql .= " AND (al.action ILIKE :search OR al.details ILIKE :search OR u.full_name ILIKE :search OR univ.name ILIKE :search)";
            }
            $count_stmt = $db->prepare($count_sql);
            $count_params = [];
            if (!empty($search)) {
                $count_params['search'] = '%' . $search . '%';
            }
            $count_stmt->execute($count_params);
            $total_logs = (int)$count_stmt->fetchColumn();

            $total_pages = ceil($total_logs / $limit);
            if ($total_pages < 1) $total_pages = 1;

        } catch (Exception $e) {
            error_log("Failed to load monitoring panel: " . $e->getMessage());
            $active_sessions = 0;
            $system_logs = [];
            $total_pages = 1;
            $total_logs = 0;
        }

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/superadmin/monitoring.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    /**
     * View and search all system users (for Super Admin).
     */
    public function users(): void {
        $this->checkAccess();
        $page_title = 'Manage Users';
        $extra_css = ['admin'];

        $uni_id = isset($_GET['university_id']) && $_GET['university_id'] !== '' ? (int)$_GET['university_id'] : null;
        $role_id = isset($_GET['role_id']) && $_GET['role_id'] !== '' ? (int)$_GET['role_id'] : null;
        $search = trim($_GET['search'] ?? '');
        $page = (int)($_GET['page'] ?? 1);
        if ($page < 1) $page = 1;
        $limit = 25;
        $offset = ($page - 1) * $limit;

        try {
            $db = Database::getInstance();
            
            // Get user list
            $users = User::searchAllUsers($uni_id, $role_id, $search, $limit, $offset);
            $total_users = User::countAllUsers($uni_id, $role_id, $search);
            $total_pages = ceil($total_users / $limit);
            if ($total_pages < 1) $total_pages = 1;

            // Get universities list for filter/creation dropdowns
            $stmt_univ = $db->query("SELECT id, name FROM universities ORDER BY name ASC");
            $universities = $stmt_univ->fetchAll() ?: [];

            // Get roles list
            $stmt_roles = $db->query("SELECT id, name FROM roles ORDER BY id ASC");
            $roles = $stmt_roles->fetchAll() ?: [];

        } catch (Exception $e) {
            error_log("Failed to load global user management: " . $e->getMessage());
            $users = [];
            $total_users = 0;
            $total_pages = 1;
            $universities = [];
            $roles = [];
        }

        $csrf_token = generate_csrf_token();

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/superadmin/users.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    /**
     * AJAX helper to get departments and batches for a university (for user CRUD forms)
     */
    public function get_depts_and_batches(): void {
        $this->checkAccess();
        $uni_id = (int)($_GET['university_id'] ?? 0);
        if ($uni_id <= 0) {
            json_response(false, 'Invalid university ID.');
        }

        try {
            $db = Database::getInstance();
            
            // Get departments
            $stmt_depts = $db->prepare("
                SELECT d.id, d.name 
                FROM departments d
                JOIN faculties f ON d.faculty_id = f.id
                WHERE f.university_id = :uni_id
                ORDER BY d.name ASC
            ");
            $stmt_depts->execute(['uni_id' => $uni_id]);
            $depts = $stmt_depts->fetchAll() ?: [];

            // Get batches
            $stmt_batches = $db->prepare("
                SELECT b.id, b.name, d.name as dept_name, b.department_id
                FROM batches b
                JOIN departments d ON b.department_id = d.id
                JOIN faculties f ON d.faculty_id = f.id
                WHERE f.university_id = :uni_id
                ORDER BY d.name ASC, b.name ASC
            ");
            $stmt_batches->execute(['uni_id' => $uni_id]);
            $batches = $stmt_batches->fetchAll() ?: [];

            json_response(true, 'Retrieved departments and batches', [
                'departments' => $depts,
                'batches' => $batches
            ]);
        } catch (Exception $e) {
            error_log("SuperAdminController::get_depts_and_batches error: " . $e->getMessage());
            json_response(false, 'Database error: ' . $e->getMessage());
        }
    }

    /**
     * POST: Create any user account under any university tenant.
     */
    public function create_user(): void {
        $this->checkAccess();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/superadmin/users?error=invalid_request'));
            exit;
        }

        $uni_id = (int)($_POST['university_id'] ?? 0);
        $student_id = trim($_POST['student_id'] ?? '');
        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $role_id = (int)($_POST['role_id'] ?? 0);
        $status = $_POST['status'] ?? 'pending';
        $password = $_POST['password'] ?? '';
        $dept_id = (int)($_POST['department_id'] ?? 0);
        $batch_id = (int)($_POST['batch_id'] ?? 0);
        $commissioner_scope = trim($_POST['commissioner_scope'] ?? 'university');
        $commissioner_depts_arr = $_POST['commissioner_departments'] ?? [];
        $commissioner_departments = !empty($commissioner_depts_arr) ? implode(',', array_map('intval', (array)$commissioner_depts_arr)) : null;

        if ($uni_id <= 0 || empty($student_id) || empty($full_name) || empty($email) || $role_id <= 0 || empty($password)) {
            header('Location: ' . url('/superadmin/users?error=missing_fields'));
            exit;
        }

        if (!is_strong_password($password)) {
            header('Location: ' . url('/superadmin/users?error=weak_password'));
            exit;
        }

        try {
            $db = Database::getInstance();
            
            // Check student_id/email uniqueness in university tenant
            $stmt_chk = $db->prepare("SELECT id FROM users WHERE university_id = :uni_id AND (email = :email OR student_id = :student_id) LIMIT 1");
            $stmt_chk->execute(['uni_id' => $uni_id, 'email' => $email, 'student_id' => $student_id]);
            if ($stmt_chk->fetch()) {
                header('Location: ' . url('/superadmin/users?error=user_already_exists'));
                exit;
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

            if ($role_id === 2) { // 2 = commissioner
                $user_data['commissioner_scope'] = $commissioner_scope;
                $user_data['commissioner_departments'] = $commissioner_departments;
            } else {
                $user_data['commissioner_scope'] = 'university';
                $user_data['commissioner_departments'] = null;
            }

            $new_user_id = User::create($user_data);
            if ($new_user_id > 0) {
                // If it is non-student, verify email automatically
                if ($role_id !== 4) {
                    $db->prepare("UPDATE users SET email_verified = TRUE WHERE id = :id")->execute(['id' => $new_user_id]);
                }
                log_audit('user_created_by_superadmin', "Created user: $full_name (Role ID: $role_id, Email: $email)", $uni_id, $_SESSION['user_id']);
                header('Location: ' . url('/superadmin/users?success=user_created'));
            } else {
                header('Location: ' . url('/superadmin/users?error=creation_failed'));
            }
        } catch (Exception $e) {
            error_log("SuperAdminController::create_user error: " . $e->getMessage());
            header('Location: ' . url('/superadmin/users?error=db_error'));
        }
        exit;
    }

    /**
     * POST: Update any user record details.
     */
    public function edit_user(): void {
        $this->checkAccess();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/superadmin/users?error=invalid_request'));
            exit;
        }

        $id = (int)($_POST['user_id'] ?? 0);
        $student_id = trim($_POST['student_id'] ?? '');
        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $role_id = (int)($_POST['role_id'] ?? 0);
        $status = $_POST['status'] ?? '';
        $dept_id = (int)($_POST['department_id'] ?? 0);
        $batch_id = (int)($_POST['batch_id'] ?? 0);
        $commissioner_scope = trim($_POST['commissioner_scope'] ?? 'university');
        $commissioner_depts_arr = $_POST['commissioner_departments'] ?? [];
        $commissioner_departments = !empty($commissioner_depts_arr) ? implode(',', array_map('intval', (array)$commissioner_depts_arr)) : null;

        if ($id <= 0 || empty($student_id) || empty($full_name) || empty($email) || $role_id <= 0 || empty($status)) {
            header('Location: ' . url('/superadmin/users?error=missing_fields'));
            exit;
        }

        try {
            $db = Database::getInstance();
            
            // Get original user details
            $stmt_orig = $db->prepare("SELECT university_id, email, student_id FROM users WHERE id = :id LIMIT 1");
            $stmt_orig->execute(['id' => $id]);
            $orig = $stmt_orig->fetch();
            if (!$orig) {
                header('Location: ' . url('/superadmin/users?error=user_not_found'));
                exit;
            }

            $uni_id = (int)$orig['university_id'];

            // Check uniqueness if changed
            if ($email !== $orig['email'] || $student_id !== $orig['student_id']) {
                $stmt_chk = $db->prepare("
                    SELECT id FROM users 
                    WHERE university_id = :uni_id 
                      AND id != :id 
                      AND (email = :email OR student_id = :student_id) 
                    LIMIT 1
                ");
                $stmt_chk->execute([
                    'uni_id' => $uni_id,
                    'id' => $id,
                    'email' => $email,
                    'student_id' => $student_id
                ]);
                if ($stmt_chk->fetch()) {
                    header('Location: ' . url('/superadmin/users?error=identity_clash'));
                    exit;
                }
            }

            $update_data = [
                'student_id'    => $student_id,
                'full_name'     => $full_name,
                'email'         => $email,
                'phone'         => empty($phone) ? null : $phone,
                'role_id'       => $role_id,
                'status'        => $status,
                'department_id' => $dept_id > 0 ? $dept_id : null,
                'batch_id'      => $batch_id > 0 ? $batch_id : null
            ];

            if ($role_id === 2) { // 2 = commissioner
                $update_data['commissioner_scope'] = $commissioner_scope;
                $update_data['commissioner_departments'] = $commissioner_departments;
            } else {
                $update_data['commissioner_scope'] = 'university';
                $update_data['commissioner_departments'] = null;
            }

            if (User::updateUser($id, $update_data)) {
                log_audit('user_updated_by_superadmin', "Updated user ID $id: $full_name (Role: $role_id)", $uni_id, $_SESSION['user_id']);
                header('Location: ' . url('/superadmin/users?success=user_updated'));
            } else {
                header('Location: ' . url('/superadmin/users?error=update_failed'));
            }
        } catch (Exception $e) {
            error_log("SuperAdminController::edit_user error: " . $e->getMessage());
            header('Location: ' . url('/superadmin/users?error=db_error'));
        }
        exit;
    }

    /**
     * POST: Change a user's password securely.
     */
    public function change_password(): void {
        $this->checkAccess();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/superadmin/users?error=invalid_request'));
            exit;
        }

        $id = (int)($_POST['user_id'] ?? 0);
        $password = $_POST['password'] ?? '';

        if ($id <= 0 || empty($password)) {
            header('Location: ' . url('/superadmin/users?error=missing_password'));
            exit;
        }

        if (!is_strong_password($password)) {
            header('Location: ' . url('/superadmin/users?error=weak_password'));
            exit;
        }

        try {
            $password_hash = password_hash($password, HASH_ALGORITHM, ['cost' => HASH_COST]);
            if (User::changePassword($id, $password_hash)) {
                log_audit('user_password_changed_by_superadmin', "Changed password for user ID: $id", null, $_SESSION['user_id']);
                header('Location: ' . url('/superadmin/users?success=password_changed'));
            } else {
                header('Location: ' . url('/superadmin/users?error=password_update_failed'));
            }
        } catch (Exception $e) {
            error_log("SuperAdminController::change_password error: " . $e->getMessage());
            header('Location: ' . url('/superadmin/users?error=db_error'));
        }
        exit;
    }

    /**
     * POST: Permanently delete a user account.
     */
    public function delete_user(): void {
        $this->checkAccess();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/superadmin/users?error=invalid_request'));
            exit;
        }

        $id = (int)($_POST['user_id'] ?? 0);
        if ($id <= 0) {
            header('Location: ' . url('/superadmin/users?error=invalid_user'));
            exit;
        }

        // Prevent self deletion
        if ($id === (int)$_SESSION['user_id']) {
            header('Location: ' . url('/superadmin/users?error=cannot_delete_self'));
            exit;
        }

        try {
            // Get details for audit logging
            $user = User::findById($id);
            if (!$user) {
                header('Location: ' . url('/superadmin/users?error=user_not_found'));
                exit;
            }

            if (User::deleteUser($id)) {
                log_audit('user_deleted_by_superadmin', "Deleted user: {$user['full_name']} (Email: {$user['email']})", $user['university_id'], $_SESSION['user_id']);
                header('Location: ' . url('/superadmin/users?success=user_deleted'));
            } else {
                header('Location: ' . url('/superadmin/users?error=delete_failed'));
            }
        } catch (Exception $e) {
            error_log("SuperAdminController::delete_user error: " . $e->getMessage());
            header('Location: ' . url('/superadmin/users?error=db_error'));
        }
        exit;
    }

    /**
     * Switch session context to a specific university tenant or global system mode.
     */
    public function switch_context(): void {
        $this->checkAccess();
        
        $uni_id = (int)($_GET['university_id'] ?? 0);
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if ($uni_id === 0) {
            unset($_SESSION['university_id']);
            $_SESSION['university_slug'] = '';
            $_SESSION['university_name'] = 'Global System';
            log_audit('superadmin_context_cleared', "Super Admin reset context to Global System mode", null, $_SESSION['user_id']);
            header('Location: ' . url('/superadmin/universities?success=context_cleared'));
            exit;
        }

        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT id, name, slug FROM universities WHERE id = :id LIMIT 1");
            $stmt->execute(['id' => $uni_id]);
            $univ = $stmt->fetch();

            if ($univ) {
                $_SESSION['university_id']   = (int)$univ['id'];
                $_SESSION['university_slug'] = $univ['slug'];
                $_SESSION['university_name'] = $univ['name'];

                log_audit('superadmin_context_switched', "Super Admin switched context to: {$univ['name']} (ID: $uni_id)", $uni_id, $_SESSION['user_id']);
                header('Location: ' . url('/admin/dashboard'));
                exit;
            }
        } catch (Exception $e) {
            error_log("SuperAdminController::switch_context error: " . $e->getMessage());
        }

        header('Location: ' . url('/superadmin/universities?error=invalid_university'));
        exit;
    }

    /**
     * POST: Quick verify user.
     */
    public function verify_user(): void {
        $this->checkAccess();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/superadmin/users?error=invalid_request'));
            exit;
        }
        $user_id = (int)($_POST['user_id'] ?? 0);
        if ($user_id > 0) {
            try {
                $db = Database::getInstance();
                $stmt = $db->prepare("SELECT university_id FROM users WHERE id = :id LIMIT 1");
                $stmt->execute(['id' => $user_id]);
                $uni_id = (int)$stmt->fetchColumn();

                if (User::updateStatus($user_id, 'verified')) {
                    log_audit('user_verified', "Verified user ID: $user_id", $uni_id, $_SESSION['user_id']);
                    header('Location: ' . url('/superadmin/users?success=user_verified'));
                    exit;
                }
            } catch (Exception $e) {
                error_log("SuperAdminController::verify_user error: " . $e->getMessage());
            }
        }
        header('Location: ' . url('/superadmin/users?error=verification_failed'));
        exit;
    }

    /**
     * POST: Quick suspend user.
     */
    public function suspend_user(): void {
        $this->checkAccess();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/superadmin/users?error=invalid_request'));
            exit;
        }
        $user_id = (int)($_POST['user_id'] ?? 0);
        if ($user_id > 0) {
            try {
                $db = Database::getInstance();
                $stmt = $db->prepare("SELECT university_id FROM users WHERE id = :id LIMIT 1");
                $stmt->execute(['id' => $user_id]);
                $uni_id = (int)$stmt->fetchColumn();

                if (User::updateStatus($user_id, 'suspended')) {
                    log_audit('user_suspended', "Suspended user ID: $user_id", $uni_id, $_SESSION['user_id']);
                    header('Location: ' . url('/superadmin/users?success=user_suspended'));
                    exit;
                }
            } catch (Exception $e) {
                error_log("SuperAdminController::suspend_user error: " . $e->getMessage());
            }
        }
        header('Location: ' . url('/superadmin/users?error=action_failed'));
        exit;
    }

    /**
     * POST: Quick reject user.
     */
    public function reject_user(): void {
        $this->checkAccess();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/superadmin/users?error=invalid_request'));
            exit;
        }
        $user_id = (int)($_POST['user_id'] ?? 0);
        if ($user_id > 0) {
            try {
                $db = Database::getInstance();
                $stmt = $db->prepare("SELECT university_id FROM users WHERE id = :id LIMIT 1");
                $stmt->execute(['id' => $user_id]);
                $uni_id = (int)$stmt->fetchColumn();

                if (User::updateStatus($user_id, 'rejected')) {
                    log_audit('user_rejected', "Rejected user ID: $user_id", $uni_id, $_SESSION['user_id']);
                    header('Location: ' . url('/superadmin/users?success=user_rejected'));
                    exit;
                }
            } catch (Exception $e) {
                error_log("SuperAdminController::reject_user error: " . $e->getMessage());
            }
        }
        header('Location: ' . url('/superadmin/users?error=action_failed'));
        exit;
    }
}

