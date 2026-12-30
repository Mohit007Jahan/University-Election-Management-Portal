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
require_once dirname(__DIR__) . '/middleware/Policy.php';

class SuperAdminController {
    /**
     * Count verified Super Admin accounts (used to prevent removing the last one).
     */
    private function countVerifiedSuperAdmins(): int {
        $db = Database::getInstance();
        return (int)$db->query("
            SELECT COUNT(*)
            FROM users u
            JOIN roles r ON u.role_id = r.id
            WHERE r.name = 'super_admin' AND u.status = 'verified'
        ")->fetchColumn();
    }
    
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

        $search = trim((string)($_GET['search'] ?? ''));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = 25;
        $offset = ($page - 1) * $limit;

        try {
            $db = Database::getInstance();
            if ($search !== '') {
                $stCount = $db->prepare("SELECT COUNT(*) FROM universities WHERE LOWER(name) LIKE LOWER(:q) OR LOWER(slug) LIKE LOWER(:q) OR LOWER(COALESCE(domain,'')) LIKE LOWER(:q)");
                $stCount->execute(['q' => '%' . $search . '%']);
                $total_universities = (int)$stCount->fetchColumn();

                $stmt = $db->prepare("SELECT * FROM universities WHERE LOWER(name) LIKE LOWER(:q) OR LOWER(slug) LIKE LOWER(:q) OR LOWER(COALESCE(domain,'')) LIKE LOWER(:q) ORDER BY id ASC LIMIT :lim OFFSET :off");
                $stmt->bindValue(':q', '%' . $search . '%', PDO::PARAM_STR);
            } else {
                $total_universities = (int)$db->query("SELECT COUNT(*) FROM universities")->fetchColumn();
                $stmt = $db->prepare("SELECT * FROM universities ORDER BY id ASC LIMIT :lim OFFSET :off");
            }
            $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $universities = $stmt->fetchAll() ?: [];
            $total_pages = max(1, (int)ceil($total_universities / $limit));
        } catch (Exception $e) {
            error_log("Failed to fetch universities: " . $e->getMessage());
            $universities = [];
            $total_universities = 0;
            $total_pages = 1;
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

        // Validate slug regex (lowercase alphanumeric with interior hyphens only)
        if (!preg_match('/^[a-z0-9](?:[a-z0-9\-]*[a-z0-9])?$/', $slug)) {
            header('Location: ' . url('/superadmin/universities?error=invalid_slug'));
            exit;
        }

        // Block reserved system/route slugs to prevent route hijacking
        if (in_array($slug, UEMP_RESERVED_SLUGS, true)) {
            header('Location: ' . url('/superadmin/universities?error=reserved_slug'));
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
     * POST action: Edit university metadata & branding safely (never raw drop).
     */
    public function update_university(): void {
        $this->checkAccess();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/superadmin/universities?error=invalid_request'));
            exit;
        }

        $id = (int)($_POST['id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $slug = trim(strtolower((string)($_POST['slug'] ?? '')));
        $domain = trim(strtolower((string)($_POST['domain'] ?? '')));
        $accent_color = trim((string)($_POST['accent_color'] ?? ''));
        $timezone = trim((string)($_POST['timezone'] ?? 'UTC'));
        $contact_email = trim((string)($_POST['contact_email'] ?? ''));
        $academic_term = trim((string)($_POST['academic_term'] ?? ''));

        if ($id <= 0 || $name === '' || $slug === '') {
            header('Location: ' . url('/superadmin/universities?error=missing_fields'));
            exit;
        }
        if (!preg_match('/^[a-z0-9](?:[a-z0-9\-]*[a-z0-9])?$/', $slug) || in_array($slug, UEMP_RESERVED_SLUGS, true)) {
            header('Location: ' . url('/superadmin/universities?error=invalid_slug'));
            exit;
        }
        if ($accent_color !== '' && !preg_match('/^#[0-9A-Fa-f]{6}$/', $accent_color)) {
            header('Location: ' . url('/superadmin/universities?error=invalid_accent_color'));
            exit;
        }
        if ($contact_email !== '' && !filter_var($contact_email, FILTER_VALIDATE_EMAIL)) {
            header('Location: ' . url('/superadmin/universities?error=invalid_email'));
            exit;
        }
        if (!in_array($timezone, timezone_identifiers_list(), true)) {
            $timezone = 'UTC';
        }

        try {
            $db = Database::getInstance();
            $chk = $db->prepare("SELECT id FROM universities WHERE slug = :slug AND id <> :id LIMIT 1");
            $chk->execute(['slug' => $slug, 'id' => $id]);
            if ($chk->fetch()) {
                header('Location: ' . url('/superadmin/universities?error=slug_exists'));
                exit;
            }

            $st = $db->prepare("
                UPDATE universities
                SET name = :name,
                    slug = :slug,
                    domain = :domain,
                    accent_color = :accent_color,
                    timezone = :timezone,
                    contact_email = :contact_email,
                    academic_term = :academic_term,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ");
            $st->execute([
                'name'          => mb_substr($name, 0, 150, 'UTF-8'),
                'slug'          => $slug,
                'domain'        => $domain !== '' ? $domain : null,
                'accent_color'  => $accent_color !== '' ? $accent_color : null,
                'timezone'      => $timezone,
                'contact_email' => $contact_email !== '' ? $contact_email : null,
                'academic_term' => $academic_term !== '' ? mb_substr($academic_term, 0, 100, 'UTF-8') : null,
                'id'            => $id,
            ]);

            log_audit('university_updated', "Updated university ID $id ($slug)", null, $_SESSION['user_id']);
            header('Location: ' . url('/superadmin/universities?success=university_updated'));
        } catch (Exception $e) {
            error_log("Failed to update university: " . $e->getMessage());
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
                SELECT u.id, u.university_id, u.student_id, u.full_name, u.email, u.status, u.commissioner_scope, u.commissioner_departments, univ.name as university_name 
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
        if (
            strlen($student_id) > 50 ||
            mb_strlen($full_name, 'UTF-8') > 150 ||
            strlen($email) > 150 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            !in_array($commissioner_scope, ['university', 'department', 'combined'], true)
        ) {
            header('Location: ' . url('/superadmin/commissioners?error=invalid_fields'));
            exit;
        }

        if (!is_strong_password($password)) {
            header('Location: ' . url('/superadmin/commissioners?error=weak_password'));
            exit;
        }

        // Enforce allowed_commissioner_domains global setting when configured
        $allowed_domains_raw = trim(get_global_setting('allowed_commissioner_domains', ''));
        if ($allowed_domains_raw !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $email_domain = strtolower(substr(strrchr($email, '@') ?: '', 1));
            $allowed_domains = array_values(array_filter(array_map(fn($d) => ltrim(strtolower(trim($d)), '.'), explode(',', $allowed_domains_raw))));
            $domain_ok = false;
            foreach ($allowed_domains as $allowed) {
                if ($email_domain === $allowed || str_ends_with($email_domain, '.' . $allowed)) {
                    $domain_ok = true;
                    break;
                }
            }
            if (!$domain_ok) {
                header('Location: ' . url('/superadmin/commissioners?error=disallowed_email_domain'));
                exit;
            }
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
            $new_comm_id = (int)$db->lastInsertId();
            if ($new_comm_id > 0) {
                User::syncCommissionerDepartments($new_comm_id, (string)($commissioner_departments ?? ''));
            }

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

        require_once dirname(__DIR__) . '/services/MailService.php';
        $email_status = MailService::isConfigured();
        $email_public_cfg = MailService::getPublicConfig();
        $email_queue_summary = MailService::getQueueSummary();

        $csrf_token = generate_csrf_token();

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/superadmin/settings.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    /**
     * POST: Save AES-256-GCM encrypted mail transport settings in DB (optional immediate test send).
     */
    public function save_mail_config(): void {
        $this->checkAccess();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/superadmin/settings?error=invalid_request#email-diagnostics'));
            exit;
        }
        require_once dirname(__DIR__) . '/services/MailService.php';
        $saved = MailService::saveConfig([
            'driver'          => $_POST['mail_driver'] ?? 'log',
            'smtp_host'       => $_POST['smtp_host'] ?? '',
            'smtp_port'       => $_POST['smtp_port'] ?? 587,
            'smtp_encryption' => $_POST['smtp_encryption'] ?? 'tls',
            'smtp_user'       => $_POST['smtp_user'] ?? '',
            'smtp_pass'       => $_POST['smtp_pass'] ?? '',
            'resend_api_key'  => $_POST['resend_api_key'] ?? '',
            'mail_from'       => $_POST['mail_from'] ?? '',
            'mail_from_name'  => $_POST['mail_from_name'] ?? 'UEMP Electoral Portal',
        ]);
        if (!$saved) {
            header('Location: ' . url('/superadmin/settings?error=mail_config_invalid#email-diagnostics'));
            exit;
        }
        $cfg = MailService::isConfigured();
        log_audit('mail_config_updated', "Updated encrypted mail config (driver={$cfg['driver']}, configured=" . ($cfg['configured'] ? 'yes' : 'no') . ")", null, $_SESSION['user_id']);

        $test_to = trim((string)($_POST['send_test_to'] ?? ''));
        if ($test_to !== '' && filter_var($test_to, FILTER_VALIDATE_EMAIL) && $cfg['configured'] && $cfg['driver'] !== 'log') {
            $tpl = MailService::buildTemplate('UEMP Live Mail Test', "Your mail transport ({$cfg['label']}) is working! Sent at " . gmdate('Y-m-d H:i:s') . ' UTC.');
            $res = MailService::sendNow($test_to, 'UEMP Live Mail Test', $tpl['text'], $tpl['html']);
            if ($res['ok']) {
                $_SESSION['mail_queue_msg'] = "Mail settings saved and test email delivered to {$test_to} via {$cfg['label']}.";
                header('Location: ' . url('/superadmin/settings?success=test_email_sent#email-diagnostics'));
                exit;
            }
            $_SESSION['mail_test_error'] = "Settings saved, but test send failed: {$res['error']}";
            header('Location: ' . url('/superadmin/settings?error=test_email_failed#email-diagnostics'));
            exit;
        }

        header('Location: ' . url('/superadmin/settings?success=mail_config_saved#email-diagnostics'));
        exit;
    }

    /**
     * POST: Send a live diagnostic test email using the active MailService transport.
     */
    public function send_test_email(): void {
        $this->checkAccess();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/superadmin/settings?error=invalid_request'));
            exit;
        }
        $to = trim((string)($_POST['test_email'] ?? ''));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            header('Location: ' . url('/superadmin/settings?error=invalid_test_email'));
            exit;
        }
        require_once dirname(__DIR__) . '/services/MailService.php';
        $cfg = MailService::isConfigured();
        if ($cfg['driver'] === 'log' || !$cfg['configured']) {
            $_SESSION['mail_test_error'] = $cfg['reason'];
            header('Location: ' . url('/superadmin/settings?error=mail_not_configured'));
            exit;
        }
        $tpl = MailService::buildTemplate(
            'UEMP Mail Delivery Test',
            "Success! Your UEMP mail transport ({$cfg['label']}) delivered this test message at " . gmdate('Y-m-d H:i:s') . " UTC."
        );
        $res = MailService::sendNow($to, 'UEMP Mail Delivery Test', $tpl['text'], $tpl['html']);
        if ($res['ok']) {
            log_audit('test_email_sent', "Sent test email to {$to} via {$cfg['driver']}", null, $_SESSION['user_id']);
            header('Location: ' . url('/superadmin/settings?success=test_email_sent'));
        } else {
            $_SESSION['mail_test_error'] = $res['error'];
            header('Location: ' . url('/superadmin/settings?error=test_email_failed'));
        }
        exit;
    }

    /**
     * POST: Process pending emails in email_queue immediately.
     */
    public function process_email_queue(): void {
        $this->checkAccess();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/superadmin/settings?error=invalid_request'));
            exit;
        }
        require_once dirname(__DIR__) . '/services/MailService.php';
        $res = MailService::processQueue(50, true);
        if ($res['skipped_reason'] !== '') {
            $_SESSION['mail_test_error'] = $res['skipped_reason'];
            header('Location: ' . url('/superadmin/settings?error=mail_not_configured'));
        } else {
            log_audit('email_queue_processed', "Processed={$res['processed']}, sent={$res['sent']}, failed={$res['failed']}", null, $_SESSION['user_id']);
            $_SESSION['mail_queue_msg'] = "Processed {$res['processed']} queued email(s): {$res['sent']} sent, {$res['failed']} failed.";
            header('Location: ' . url('/superadmin/settings?success=email_queue_processed'));
        }
        exit;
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

            $stmt_upd = $db->prepare("
                UPDATE settings
                SET setting_value = :value, updated_at = CURRENT_TIMESTAMP
                WHERE university_id IS NULL AND setting_key = :key
            ");
            $stmt_ins = $db->prepare("
                INSERT INTO settings (setting_key, setting_value, university_id)
                VALUES (:key, :value, NULL)
            ");

            foreach ($configs as $key => $value) {
                $key_str = trim((string)$key);
                if ($key_str === '') {
                    continue;
                }
                $stmt_upd->execute([
                    'key'   => $key_str,
                    'value' => (string)$value
                ]);
                if ($stmt_upd->rowCount() === 0) {
                    $stmt_ins->execute([
                        'key'   => $key_str,
                        'value' => (string)$value
                    ]);
                }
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
                'voters' => (int)$db->query("
                    SELECT COUNT(*) FROM users u
                    JOIN roles r ON u.role_id = r.id
                    WHERE r.name = 'student' AND u.status = 'verified'
                ")->fetchColumn(),
                'elections' => (int)$db->query("SELECT COUNT(*) FROM elections")->fetchColumn(),
                'votes' => (int)$db->query("SELECT COUNT(*) FROM votes")->fetchColumn()
            ];

            // Fetch per-university statistics (unique voters participated fixes >100% multi-position turnout bug)
            $univ_stats = $db->query("
                SELECT univ.id, univ.name, univ.slug, univ.status,
                       COUNT(DISTINCT u.id) as total_voters,
                       (SELECT COUNT(*) FROM elections WHERE university_id = univ.id) as total_elections,
                       (SELECT COUNT(*) FROM votes WHERE election_id IN (SELECT id FROM elections WHERE university_id = univ.id)) as total_votes,
                       (SELECT COUNT(DISTINCT vl.user_id) FROM vote_logs vl JOIN elections el ON vl.election_id = el.id WHERE el.university_id = univ.id) as unique_voters_participated
                FROM universities univ
                LEFT JOIN (
                    SELECT u2.id, u2.university_id
                    FROM users u2
                    JOIN roles r2 ON u2.role_id = r2.id
                    WHERE r2.name = 'student' AND u2.status = 'verified'
                ) u ON univ.id = u.university_id
                GROUP BY univ.id, univ.name, univ.slug, univ.status
                ORDER BY univ.name ASC
            ")->fetchAll() ?: [];

            // Compute top 10 active tenants for horizontal bar chart
            $top_sorted = $univ_stats;
            usort($top_sorted, fn($a, $b) => ((int)$b['total_voters'] <=> (int)$a['total_voters']) ?: ((int)$b['total_votes'] <=> (int)$a['total_votes']));
            $top_universities = array_slice(array_filter($top_sorted, fn($r) => (int)$r['total_voters'] > 0 || (int)$r['total_elections'] > 0), 0, 10);

            // Paginate the full table (25 rows per page)
            $page = max(1, (int)($_GET['page'] ?? 1));
            $per_page = 25;
            $total_univ_stats = count($univ_stats);
            $total_pages = max(1, (int)ceil($total_univ_stats / $per_page));
            if ($page > $total_pages) $page = $total_pages;
            $univ_stats = array_slice($univ_stats, ($page - 1) * $per_page, $per_page);

        } catch (Exception $e) {
            error_log("Failed to load global analytics: " . $e->getMessage());
            $totals = ['universities' => 0, 'commissioners' => 0, 'voters' => 0, 'elections' => 0, 'votes' => 0];
            $univ_stats = [];
            $top_universities = [];
            $page = 1;
            $total_univ_stats = 0;
            $total_pages = 1;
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

        $health = [
            'db_driver'     => defined('DB_DRIVER') ? DB_DRIVER : 'unknown',
            'db_online'     => false,
            'db_version'    => '',
            'db_latency_ms' => null,
            'ssl_mode'      => (defined('DB_DRIVER') && DB_DRIVER === 'pgsql' && defined('DB_SSLMODE')) ? DB_SSLMODE : 'n/a (local)',
            'memory_limit'  => ini_get('memory_limit') ?: 'n/a',
            'disk_free'     => 'n/a',
        ];
        $disk_bytes = @disk_free_space(dirname(__DIR__));
        if ($disk_bytes !== false) {
            $health['disk_free'] = round($disk_bytes / (1024 * 1024 * 1024), 2) . ' GB free';
        }

        try {
            $db = Database::getInstance();
            $t0 = microtime(true);
            $db_ver = $db->getAttribute(PDO::ATTR_SERVER_VERSION);
            $db->query("SELECT 1")->fetchColumn();
            $health['db_latency_ms'] = round((microtime(true) - $t0) * 1000, 1);
            $health['db_online'] = true;
            $health['db_version'] = (string)$db_ver;
            $health['db_driver'] = (string)$db->getAttribute(PDO::ATTR_DRIVER_NAME);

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
                $log_sql .= " AND (LOWER(al.action) LIKE LOWER(:search) OR LOWER(al.details) LIKE LOWER(:search) OR LOWER(u.full_name) LIKE LOWER(:search) OR LOWER(univ.name) LIKE LOWER(:search))";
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
                $count_sql .= " AND (LOWER(al.action) LIKE LOWER(:search) OR LOWER(al.details) LIKE LOWER(:search) OR LOWER(u.full_name) LIKE LOWER(:search) OR LOWER(univ.name) LIKE LOWER(:search))";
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
            json_response(false, 'Unable to load academic units right now.', [], 500);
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
        if (
            strlen($student_id) > 50 ||
            mb_strlen($full_name, 'UTF-8') > 150 ||
            strlen($email) > 150 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            !validate_phone($phone) ||
            !in_array($status, ['pending', 'verified', 'suspended', 'rejected'], true) ||
            !in_array($commissioner_scope, ['university', 'department', 'combined'], true) ||
            !is_valid_tenant_academic_unit($uni_id, $dept_id > 0 ? $dept_id : null, $batch_id > 0 ? $batch_id : null)
        ) {
            header('Location: ' . url('/superadmin/users?error=invalid_fields'));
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

            $target_role_name = Policy::getRoleNameById($role_id);
            if ($target_role_name === null) {
                header('Location: ' . url('/superadmin/users?error=invalid_role'));
                exit;
            }

            if ($target_role_name === 'election_commissioner') {
                $user_data['commissioner_scope'] = $commissioner_scope;
                $user_data['commissioner_departments'] = $commissioner_departments;
            } else {
                $user_data['commissioner_scope'] = 'university';
                $user_data['commissioner_departments'] = null;
            }

            $new_user_id = User::create($user_data);
            if ($new_user_id > 0) {
                User::syncCommissionerDepartments($new_user_id, (string)($user_data['commissioner_departments'] ?? ''));
                // If it is non-student, verify email automatically
                if ($target_role_name !== 'student') {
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
        if (
            strlen($student_id) > 50 ||
            mb_strlen($full_name, 'UTF-8') > 150 ||
            strlen($email) > 150 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            !validate_phone($phone) ||
            !in_array($status, ['pending', 'verified', 'suspended', 'rejected'], true) ||
            !in_array($commissioner_scope, ['university', 'department', 'combined'], true)
        ) {
            header('Location: ' . url('/superadmin/users?error=invalid_fields'));
            exit;
        }

        try {
            $db = Database::getInstance();
            
            // Get original user details including role name
            $stmt_orig = $db->prepare("
                SELECT u.university_id, u.email, u.student_id, u.status, r.name AS role_name
                FROM users u
                JOIN roles r ON u.role_id = r.id
                WHERE u.id = :id LIMIT 1
            ");
            $stmt_orig->execute(['id' => $id]);
            $orig = $stmt_orig->fetch();
            if (!$orig) {
                header('Location: ' . url('/superadmin/users?error=user_not_found'));
                exit;
            }

            $target_role_name = Policy::getRoleNameById($role_id);
            if ($target_role_name === null) {
                header('Location: ' . url('/superadmin/users?error=invalid_role'));
                exit;
            }

            // Prevent self-lockout and protect last verified super_admin
            if ($id === (int)$_SESSION['user_id'] && ($target_role_name !== 'super_admin' || $status !== 'verified')) {
                header('Location: ' . url('/superadmin/users?error=cannot_lock_out_self'));
                exit;
            }
            if (
                $orig['role_name'] === 'super_admin' &&
                $orig['status'] === 'verified' &&
                ($target_role_name !== 'super_admin' || $status !== 'verified') &&
                $this->countVerifiedSuperAdmins() <= 1
            ) {
                header('Location: ' . url('/superadmin/users?error=cannot_remove_last_superadmin'));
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

            if ($target_role_name === 'election_commissioner') {
                $update_data['commissioner_scope'] = $commissioner_scope;
                $update_data['commissioner_departments'] = $commissioner_departments;
            } else {
                $update_data['commissioner_scope'] = 'university';
                $update_data['commissioner_departments'] = null;
            }

            if (User::updateUser($id, $update_data)) {
                User::syncCommissionerDepartments($id, (string)($update_data['commissioner_departments'] ?? ''));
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
            // Get details for audit logging and last-superadmin check
            $user = User::findById($id);
            if (!$user) {
                header('Location: ' . url('/superadmin/users?error=user_not_found'));
                exit;
            }
            if (
                ($user['role_name'] ?? '') === 'super_admin' &&
                ($user['status'] ?? '') === 'verified' &&
                $this->countVerifiedSuperAdmins() <= 1
            ) {
                header('Location: ' . url('/superadmin/users?error=cannot_remove_last_superadmin'));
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
     * POST: Switch session context to a specific university tenant or global system mode.
     */
    public function switch_context(): void {
        $this->checkAccess();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/superadmin/universities?error=invalid_request'));
            exit;
        }

        $uni_id = (int)($_POST['university_id'] ?? 0);
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if ($uni_id === 0) {
            $_SESSION['university_id']   = 0;
            $_SESSION['global_mode']     = true;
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
                unset($_SESSION['global_mode']);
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
        if ($user_id <= 0) {
            header('Location: ' . url('/superadmin/users?error=action_failed'));
            exit;
        }
        if ($user_id === (int)$_SESSION['user_id']) {
            header('Location: ' . url('/superadmin/users?error=cannot_lock_out_self'));
            exit;
        }
        try {
            $target = User::findById($user_id);
            if (!$target) {
                header('Location: ' . url('/superadmin/users?error=user_not_found'));
                exit;
            }
            if (
                ($target['role_name'] ?? '') === 'super_admin' &&
                ($target['status'] ?? '') === 'verified' &&
                $this->countVerifiedSuperAdmins() <= 1
            ) {
                header('Location: ' . url('/superadmin/users?error=cannot_remove_last_superadmin'));
                exit;
            }
            $uni_id = (int)$target['university_id'];

            if (User::updateStatus($user_id, 'suspended', $uni_id)) {
                log_audit('user_suspended', "Suspended user ID: $user_id", $uni_id, $_SESSION['user_id']);
                header('Location: ' . url('/superadmin/users?success=user_suspended'));
                exit;
            }
        } catch (Exception $e) {
            error_log("SuperAdminController::suspend_user error: " . $e->getMessage());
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
        if ($user_id <= 0) {
            header('Location: ' . url('/superadmin/users?error=action_failed'));
            exit;
        }
        if ($user_id === (int)$_SESSION['user_id']) {
            header('Location: ' . url('/superadmin/users?error=cannot_lock_out_self'));
            exit;
        }
        try {
            $target = User::findById($user_id);
            if (!$target) {
                header('Location: ' . url('/superadmin/users?error=user_not_found'));
                exit;
            }
            if (
                ($target['role_name'] ?? '') === 'super_admin' &&
                ($target['status'] ?? '') === 'verified' &&
                $this->countVerifiedSuperAdmins() <= 1
            ) {
                header('Location: ' . url('/superadmin/users?error=cannot_remove_last_superadmin'));
                exit;
            }
            $uni_id = (int)$target['university_id'];

            if (User::updateStatus($user_id, 'rejected', $uni_id)) {
                log_audit('user_rejected', "Rejected user ID: $user_id", $uni_id, $_SESSION['user_id']);
                header('Location: ' . url('/superadmin/users?success=user_rejected'));
                exit;
            }
        } catch (Exception $e) {
            error_log("SuperAdminController::reject_user error: " . $e->getMessage());
        }
        header('Location: ' . url('/superadmin/users?error=action_failed'));
        exit;
    }
}

