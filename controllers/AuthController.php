<?php
/**
 * University Election Management Platform (UEMP)
 * Authentication Controller
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/models/User.php';
require_once dirname(__DIR__) . '/services/UploadService.php';
require_once dirname(__DIR__) . '/middleware/Policy.php';

class AuthController {
    /**
     * Load dynamic landing home page view with live platform statistics.
     */
    public function index(): void {
        if (is_authenticated()) {
            $this->redirectByUserRole();
        }
        
        $stats = [
            'universities' => 0,
            'faculties' => 0,
            'departments' => 0,
            'voters' => 0,
            'elections' => 0,
            'votes' => 0
        ];

        if (get_global_setting('public_turnout_metrics', 'on') === 'on') {
            try {
                $db = Database::getInstance();
                $row = $db->query("
                    SELECT
                        (SELECT COUNT(*) FROM universities) AS universities,
                        (SELECT COUNT(*) FROM faculties WHERE is_archived = FALSE) AS faculties,
                        (SELECT COUNT(*) FROM departments WHERE is_archived = FALSE) AS departments,
                        (SELECT COUNT(*) FROM users u JOIN roles r ON u.role_id = r.id WHERE r.name = 'student' AND u.status = 'verified') AS voters,
                        (SELECT COUNT(*) FROM elections) AS elections,
                        (SELECT COUNT(*) FROM votes) AS votes
                ")->fetch(PDO::FETCH_ASSOC);
                if ($row) {
                    foreach ($stats as $k => $v) {
                        $stats[$k] = (int)($row[$k] ?? 0);
                    }
                }
            } catch (Exception $e) {
                error_log("Failed to fetch platform landing statistics: " . $e->getMessage());
            }
        }

        $csrf_token = generate_csrf_token();
        $page_title = 'Welcome';
        $extra_css = ['home'];
        
        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/auth/home.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    /**
     * Cryptographic Vote Receipt Verification Page (GET) & API Endpoint (AJAX POST)
     */
    public function verify_receipt(): void {
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $csrf_token = generate_csrf_token();
            $page_title = 'Cryptographic Ballot Verifier';
            
            require_once dirname(__DIR__) . '/views/templates/header.php';
            require_once dirname(__DIR__) . '/views/auth/verify_receipt.php';
            require_once dirname(__DIR__) . '/views/templates/footer.php';
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            json_response(false, 'Invalid request method.', [], 405);
        }

        $csrf_token = $_POST['csrf_token'] ?? '';
        if (!verify_csrf_token($csrf_token)) {
            json_response(false, 'CSRF verification failed.', [], 403);
        }

        $token = trim($_POST['token'] ?? '');
        if (empty($token) || strlen($token) < 10) {
            json_response(false, 'Please enter a valid receipt token.');
        }

        try {
            $db = Database::getInstance();

            // Per-IP rate limiting on receipt verification (15 requests / 15 min)
            $ip = get_client_ip();
            $cutoff = gmdate('Y-m-d H:i:sP', time() - 900);
            $stmt_rate = $db->prepare("
                SELECT COUNT(*) FROM audit_logs
                WHERE action = 'receipt_verify_attempt'
                  AND ip_address = :ip
                  AND created_at >= :cutoff
            ");
            $stmt_rate->execute(['ip' => $ip, 'cutoff' => $cutoff]);
            if ((int)$stmt_rate->fetchColumn() >= 15) {
                json_response(false, 'Too many verification attempts. Please wait a few minutes and try again.', [], 429);
            }
            // Record rate-limit event WITHOUT storing the submitted receipt token
            log_audit('receipt_verify_attempt', 'Receipt lookup attempted', null, null);

            // Query hashed receipt registry (NO candidate_id link exists)
            $receipt_hash = hash_receipt_token($token);
            $stmt = $db->prepare("
                SELECT vr.election_id, vr.positions_summary, vr.created_date, e.title AS election_title
                FROM vote_receipts vr
                LEFT JOIN elections e ON vr.election_id = e.id
                WHERE vr.receipt_hash = :rh
                LIMIT 1
            ");
            $stmt->execute(['rh' => $receipt_hash]);
            $receipt = $stmt->fetch();

            if (!$receipt) {
                json_response(false, 'Ballot receipt token not found. Please verify spelling.', [], 404);
            }

            $summary = trim((string)($receipt['positions_summary'] ?? ''));
            if ($summary === '') {
                // Never fabricate a fake 'Official General Ballot' or current timestamp
                json_response(false, 'Integrity error: receipt metadata is incomplete. Please contact the Election Commission.', [], 500);
            }

            $positions = array_values(array_filter(array_map('trim', explode(',', $summary)), fn(string $p): bool => $p !== ''));
            $created_date = (string)($receipt['created_date'] ?? '');

            json_response(true, 'Ballot receipt verified successfully.', [
                'election_title' => (string)($receipt['election_title'] ?? 'Unknown Election'),
                'created_date'   => $created_date !== '' ? ($created_date . ' (UTC)') : 'Unknown (UTC)',
                'positions'      => $positions,
            ]);

        } catch (Exception $e) {
            error_log("Vote receipt verification failure: " . $e->getMessage());
            json_response(false, 'Verification service is temporarily unavailable.', [], 503);
        }
    }

    /**
     * Render login page with optional tenant selector (restored explicit route).
     */
    public function login(): void {
        if (is_authenticated()) {
            $this->redirectByUserRole();
        }

        $universities = [];
        try {
            $db = Database::getInstance();
            $stmt = $db->query("SELECT id, name, slug FROM universities WHERE status = 'active' ORDER BY name ASC");
            $universities = $stmt->fetchAll() ?: [];
        } catch (Exception $e) {
            error_log("Failed to fetch universities for login selector: " . $e->getMessage());
        }

        $selected_uni_id = (int)($_SESSION['university_id'] ?? 0);
        $csrf_token = generate_csrf_token();
        $page_title = 'Sign In';
        $extra_css = ['auth'];

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/auth/login.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    /**
     * Render registration page (restored explicit route).
     */
    public function register(): void {
        if (is_authenticated()) {
            $this->redirectByUserRole();
        }

        $csrf_token = generate_csrf_token();
        $page_title = 'Register';
        $extra_css = ['auth'];

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/auth/register.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    /**
     * Process sign-in submit credentials.
     */
    public function login_submit(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . url('/auth/login'));
            exit;
        }

        // Verify CSRF token
        $csrf_token = $_POST['csrf_token'] ?? '';
        if (!verify_csrf_token($csrf_token)) {
            header('Location: ' . url('/auth/login?error=session_corrupted'));
            exit;
        }

        // Rate-limiting check: block if >=5 failures in 5 min (IP) or >=5 in 15 min (identifier)
        $ip = get_client_ip();
        $identifier = trim($_POST['identifier'] ?? '');
        $password = $_POST['password'] ?? '';

        if (empty($identifier) || empty($password)) {
            header('Location: ' . url('/auth/login?error=invalid_credentials'));
            exit;
        }

        try {
            $db = Database::getInstance();
            $ip_cutoff = gmdate('Y-m-d H:i:sP', time() - 300);
            $acct_cutoff = gmdate('Y-m-d H:i:sP', time() - 900);

            $stmt_rate = $db->prepare("
                SELECT COUNT(*) as failures 
                FROM audit_logs 
                WHERE action = 'failed_login_attempt' 
                  AND ip_address = :ip 
                  AND created_at >= :cutoff
            ");
            $stmt_rate->execute(['ip' => $ip, 'cutoff' => $ip_cutoff]);
            $ip_failures = (int)$stmt_rate->fetchColumn();

            $stmt_acct = $db->prepare("
                SELECT COUNT(*) as failures 
                FROM audit_logs 
                WHERE action = 'failed_login_attempt' 
                  AND details = :detail 
                  AND created_at >= :cutoff
            ");
            $stmt_acct->execute([
                'detail' => 'Identifier: ' . strtolower($identifier),
                'cutoff' => $acct_cutoff
            ]);
            $acct_failures = (int)$stmt_acct->fetchColumn();

            if ($ip_failures >= 5 || $acct_failures >= 5) {
                log_audit('login_blocked_rate_limit', "Rate limit block on IP: $ip", null, null);
                header('Location: ' . url('/auth/login?error=too_many_attempts'));
                exit;
            }
        } catch (Exception $e) {
            error_log("Rate limit query failed (failing closed): " . $e->getMessage());
            header('Location: ' . url('/auth/login?error=service_unavailable'));
            exit;
        }

        // Check if identifier is email or student ID (scoped to selected or session tenant)
        $posted_uni_id = isset($_POST['university_id']) && $_POST['university_id'] !== ''
            ? (int)$_POST['university_id']
            : 0;
        $session_uni_id = (isset($_SESSION['university_id']) && (int)$_SESSION['university_id'] > 0)
            ? (int)$_SESSION['university_id']
            : 0;
        $login_uni_id = $posted_uni_id > 0 ? $posted_uni_id : ($session_uni_id > 0 ? $session_uni_id : null);

        $user = null;
        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            $user = User::findForAuthByEmail($identifier, $login_uni_id);
            if (!$user && $login_uni_id !== null) {
                // Allow super_admin sign-in even when a specific university is selected or visited via slug
                $global_cand = User::findForAuthByEmail($identifier, null);
                if ($global_cand && $global_cand['role_name'] === 'super_admin') {
                    $user = $global_cand;
                }
            }
        } else {
            $user = User::findForAuthByStudentId($identifier, $login_uni_id);
        }

        // Constant-time dummy verify when user does not exist to mitigate timing enumeration
        $dummy_hash = '$2y$12$CwTycUXWue0Thq9StjUM0uJ8aC4X6v3T0O.9o5nZ8zL3x1y8y9y2a';
        $password_ok = $user
            ? password_verify($password, (string)$user['password_hash'])
            : (password_verify($password, $dummy_hash) && false);

        // Validate user match and password hash
        if (!$user || !$password_ok) {
            flash_old(['identifier' => $identifier, 'university_id' => $posted_uni_id > 0 ? (string)$posted_uni_id : '']);
            log_audit('failed_login_attempt', 'Identifier: ' . strtolower($identifier), null, $user['id'] ?? null);
            header('Location: ' . url('/auth/login?error=invalid_credentials'));
            exit;
        }

        // Transparently rehash password if HASH_COST / algorithm changed
        if (password_needs_rehash($user['password_hash'], HASH_ALGORITHM, ['cost' => HASH_COST])) {
            try {
                $new_hash = password_hash($password, HASH_ALGORITHM, ['cost' => HASH_COST]);
                User::changePassword((int)$user['id'], $new_hash);
            } catch (Exception $e) {
                error_log("Password rehash failed: " . $e->getMessage());
            }
        }

        // Validate user account status
        if ($user['status'] === 'suspended') {
            header('Location: ' . url('/auth/login?error=account_suspended'));
            exit;
        } elseif ($user['status'] === 'rejected') {
            header('Location: ' . url('/auth/login?error=account_rejected'));
            exit;
        } elseif ($user['status'] === 'pending') {
            header('Location: ' . url('/auth/login?error=account_pending'));
            exit;
        }

        // Block login for suspended universities (except super_admin)
        $university_id = (int)$user['university_id'];
        $uni_row = null;
        if ($university_id > 0) {
            try {
                $db = Database::getInstance();
                $stmt = $db->prepare("SELECT name, slug, status FROM universities WHERE id = :id LIMIT 1");
                $stmt->execute(['id' => $university_id]);
                $uni_row = $stmt->fetch();
                if ($uni_row && $uni_row['status'] === 'suspended' && $user['role_name'] !== 'super_admin') {
                    log_audit('login_blocked_university_suspended', "University suspended (ID: $university_id)", $university_id, (int)$user['id']);
                    header('Location: ' . url('/auth/login?error=university_suspended'));
                    exit;
                }
            } catch (Exception $e) {
                error_log("Failed to fetch university details on login: " . $e->getMessage());
            }
        }

        // Optional MFA (TOTP) challenge when user has enabled 2FA
        try {
            $db = Database::getInstance();
            $st_mfa = $db->prepare("SELECT enabled FROM user_mfa WHERE user_id = :u AND enabled = TRUE LIMIT 1");
            $st_mfa->execute(['u' => (int)$user['id']]);
            if ($st_mfa->fetchColumn()) {
                if (session_status() === PHP_SESSION_NONE) {
                    session_start();
                }
                session_regenerate_id(true);
                regenerate_csrf_token();
                $_SESSION['mfa_pending_login'] = [
                    'user_id'       => (int)$user['id'],
                    'university_id' => $university_id,
                    'expires_at'    => time() + 300,
                    'attempts'      => 0,
                ];
                header('Location: ' . url('/auth/mfa_verify'));
                exit;
            }
        } catch (Throwable $e) {
            error_log('MFA check failed during login: ' . $e->getMessage());
        }

        $this->completeAuthenticatedLogin($user, $uni_row);
    }

    /**
     * GET: Render TOTP MFA challenge page for pending logins.
     */
    public function mfa_verify(): void {
        if (is_authenticated()) {
            $this->redirectByUserRole();
        }
        $pending = $_SESSION['mfa_pending_login'] ?? null;
        if (!is_array($pending) || time() > (int)($pending['expires_at'] ?? 0)) {
            unset($_SESSION['mfa_pending_login']);
            header('Location: ' . url('/auth/login?error=session_expired'));
            exit;
        }
        $csrf_token = generate_csrf_token();
        $page_title = 'Two-Factor Verification';
        $extra_css = ['auth'];

        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/auth/mfa_verify.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    /**
     * POST: Verify TOTP 6-digit code or single-use recovery code to finish login.
     */
    public function mfa_verify_submit(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/auth/login?error=invalid_request'));
            exit;
        }
        $pending = $_SESSION['mfa_pending_login'] ?? null;
        if (!is_array($pending) || time() > (int)($pending['expires_at'] ?? 0)) {
            unset($_SESSION['mfa_pending_login']);
            header('Location: ' . url('/auth/login?error=session_expired'));
            exit;
        }
        $attempts = (int)($pending['attempts'] ?? 0);
        if ($attempts >= 5) {
            unset($_SESSION['mfa_pending_login']);
            log_audit('mfa_locked_out', 'Too many MFA verification failures', (int)($pending['university_id'] ?? 0), (int)($pending['user_id'] ?? 0));
            header('Location: ' . url('/auth/login?error=too_many_attempts'));
            exit;
        }

        $code = trim((string)($_POST['mfa_code'] ?? ''));
        $uid = (int)($pending['user_id'] ?? 0);
        if ($uid <= 0 || $code === '') {
            header('Location: ' . url('/auth/mfa_verify?error=invalid_code'));
            exit;
        }

        require_once dirname(__DIR__) . '/services/TotpService.php';
        try {
            $db = Database::getInstance();
            $st = $db->prepare("SELECT secret_enc, recovery_hashes, enabled FROM user_mfa WHERE user_id = :u LIMIT 1");
            $st->execute(['u' => $uid]);
            $mfa = $st->fetch(PDO::FETCH_ASSOC);
            if (!$mfa || !$mfa['enabled']) {
                unset($_SESSION['mfa_pending_login']);
                header('Location: ' . url('/auth/login?error=invalid_request'));
                exit;
            }

            $verified = false;
            $secret = TotpService::decryptSecret((string)$mfa['secret_enc']);
            $digits_only = preg_replace('/\D/', '', $code);
            if ($secret !== null && strlen($digits_only) === 6 && TotpService::verifyCode($secret, $digits_only, 1)) {
                $verified = true;
            } else {
                // Fallback: single-use recovery code
                $clean_rec = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
                $hashes = json_decode((string)($mfa['recovery_hashes'] ?? '[]'), true);
                if (is_array($hashes) && strlen($clean_rec) >= 8) {
                    foreach ($hashes as $idx => $h) {
                        if (is_string($h) && password_verify($clean_rec, $h)) {
                            $verified = true;
                            array_splice($hashes, $idx, 1);
                            $db->prepare("UPDATE user_mfa SET recovery_hashes = :rh, updated_at = CURRENT_TIMESTAMP WHERE user_id = :u")
                               ->execute(['rh' => json_encode(array_values($hashes)), 'u' => $uid]);
                            log_audit('mfa_recovery_code_used', 'User signed in with a recovery code', (int)($pending['university_id'] ?? 0), $uid);
                            break;
                        }
                    }
                }
            }

            if (!$verified) {
                $_SESSION['mfa_pending_login']['attempts'] = $attempts + 1;
                log_audit('mfa_verify_failed', 'Invalid TOTP or recovery code', (int)($pending['university_id'] ?? 0), $uid);
                if ($attempts + 1 >= 5) {
                    unset($_SESSION['mfa_pending_login']);
                    header('Location: ' . url('/auth/login?error=too_many_attempts'));
                } else {
                    header('Location: ' . url('/auth/mfa_verify?error=invalid_code'));
                }
                exit;
            }

            $user = User::findById($uid);
            if (!$user || $user['status'] !== 'verified') {
                unset($_SESSION['mfa_pending_login']);
                header('Location: ' . url('/auth/login?error=account_suspended'));
                exit;
            }
            $uni_row = null;
            if ((int)$user['university_id'] > 0) {
                $st_u = $db->prepare("SELECT name, slug, status FROM universities WHERE id = :id LIMIT 1");
                $st_u->execute(['id' => (int)$user['university_id']]);
                $uni_row = $st_u->fetch() ?: null;
            }
            unset($_SESSION['mfa_pending_login']);
            $this->completeAuthenticatedLogin($user, $uni_row);
        } catch (Throwable $e) {
            error_log('MFA verify submit error: ' . $e->getMessage());
            header('Location: ' . url('/auth/mfa_verify?error=service_unavailable'));
            exit;
        }
    }

    /**
     * Establish authenticated session safely with single-session enforcement.
     */
    private function completeAuthenticatedLogin(array $user, ?array $uni_row): void {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        session_regenerate_id(true); // Prevent session fixation
        regenerate_csrf_token();     // Rotate CSRF token on authentication

        $university_id = (int)$user['university_id'];
        $_SESSION['user_id']            = (int)$user['id'];
        $_SESSION['student_id']         = $user['student_id'];
        $_SESSION['full_name']          = $user['full_name'];
        $_SESSION['email']              = $user['email'];
        $_SESSION['photo']              = $user['photo'];
        $_SESSION['role_id']            = (int)$user['role_id'];
        $_SESSION['role_name']          = $user['role_name'];
        $_SESSION['university_id']      = $university_id;
        $_SESSION['auth_university_id'] = $university_id;
        if ($uni_row) {
            $_SESSION['university_slug'] = $uni_row['slug'];
            $_SESSION['university_name'] = $uni_row['name'];
        }
        $_SESSION['status']             = $user['status'];
        $_SESSION['ip_address']         = get_client_ip();
        $_SESSION['user_agent']         = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
        $_SESSION['last_activity']      = time();

        // Enforce single session per user: Delete existing session records for this user
        try {
            $db = Database::getInstance();
            $stmt_del = $db->prepare("DELETE FROM sessions WHERE user_id = :user_id");
            $stmt_del->execute(['user_id' => $_SESSION['user_id']]);

            // Insert new session record
            $stmt_ins = $db->prepare("
                INSERT INTO sessions (id, user_id, ip_address, user_agent, last_activity, session_data)
                VALUES (:id, :user_id, :ip_address, :user_agent, CURRENT_TIMESTAMP, :session_data)
            ");
            $stmt_ins->execute([
                'id'           => session_id(),
                'user_id'      => $_SESSION['user_id'],
                'ip_address'   => $_SESSION['ip_address'],
                'user_agent'   => substr($_SESSION['user_agent'], 0, 255),
                'session_data' => serialize($_SESSION)
            ]);
        } catch (Exception $e) {
            error_log("Session database logging failed: " . $e->getMessage());
        }

        // Log successful login audit trail
        log_audit('successful_login', "User Logged In", $_SESSION['university_id'], $_SESSION['user_id']);

        // Optional policy: route staff without enrolled TOTP MFA to setup screen
        if (
            in_array($user['role_name'], ['super_admin', 'university_admin', 'election_commissioner'], true)
            && get_global_setting('require_staff_mfa', 'off') === 'on'
        ) {
            try {
                $db = Database::getInstance();
                $st_mfa = $db->prepare("SELECT enabled FROM user_mfa WHERE user_id = :u AND enabled = TRUE LIMIT 1");
                $st_mfa->execute(['u' => (int)$user['id']]);
                if (!$st_mfa->fetchColumn()) {
                    header('Location: ' . url('/user/profile?error=mfa_required_for_staff#mfa-section'));
                    exit;
                }
            } catch (Throwable $e) {
                error_log('require_staff_mfa policy check error: ' . $e->getMessage());
            }
        }

        // Redirect based on role authorization
        $this->redirectByUserRole();
    }

    /**
     * Terminate session and sign out (POST + CSRF required).
     */
    public function logout(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/auth/login?error=invalid_request'));
            exit;
        }

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (is_authenticated()) {
            try {
                $db = Database::getInstance();
                $stmt = $db->prepare("DELETE FROM sessions WHERE id = :id");
                $stmt->execute(['id' => session_id()]);
            } catch (Exception $e) {
                error_log("Failed to delete DB session on logout: " . $e->getMessage());
            }
            log_audit('user_logout', 'User Logged Out', $_SESSION['university_id'] ?? null, $_SESSION['user_id']);
        }

        // Destroy session data and expire cookie
        $_SESSION = [];
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        session_destroy();

        header('Location: ' . url('/auth/login?success=logged_out'));
        exit;
    }

    /**
     * Process student registration form input.
     */
    public function register_submit(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . url('/auth/register'));
            exit;
        }

        $csrf_token = $_POST['csrf_token'] ?? '';
        if (!verify_csrf_token($csrf_token)) {
            header('Location: ' . url('/auth/register?error=csrf_validation_failed'));
            exit;
        }

        $student_id = trim($_POST['student_id'] ?? '');
        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $department_id = (int)($_POST['department_id'] ?? 0);
        $batch_id = (int)($_POST['batch_id'] ?? 0);
        $password = $_POST['password'] ?? '';
        $password_confirm = $_POST['password_confirm'] ?? '';

        // Verification validation
        if (empty($student_id) || empty($full_name) || empty($email) || empty($password) || $department_id === 0 || $batch_id === 0) {
            flash_old($_POST);
            header('Location: ' . url('/auth/register?error=missing_fields'));
            exit;
        }

        if (empty($_POST['terms_accepted'])) {
            flash_old($_POST);
            header('Location: ' . url('/auth/register?error=terms_required'));
            exit;
        }

        if (
            strlen($student_id) > 50 ||
            mb_strlen($full_name, 'UTF-8') > 150 ||
            strlen($email) > 150 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            !validate_phone($phone)
        ) {
            flash_old($_POST);
            header('Location: ' . url('/auth/register?error=invalid_fields'));
            exit;
        }

        if ($password !== $password_confirm) {
            flash_old($_POST);
            header('Location: ' . url('/auth/register?error=password_mismatch'));
            exit;
        }

        if (!is_strong_password($password)) {
            flash_old($_POST);
            header('Location: ' . url('/auth/register?error=weak_password'));
            exit;
        }

        // 1. Resolve university_id from selected department_id AND verify batch belongs to department
        $university_id = $_SESSION['university_id'] ?? 1;
        try {
            $db = Database::getInstance();
            $stmt_univ = $db->prepare("
                SELECT f.university_id 
                FROM departments d
                JOIN faculties f ON d.faculty_id = f.id
                WHERE d.id = :dept_id
                LIMIT 1
            ");
            $stmt_univ->execute(['dept_id' => $department_id]);
            $res_univ = $stmt_univ->fetch();
            if (!$res_univ) {
                flash_old($_POST);
                header('Location: ' . url('/auth/register?error=invalid_department'));
                exit;
            }
            $university_id = (int)$res_univ['university_id'];

            if (!is_valid_tenant_academic_unit($university_id, $department_id, $batch_id)) {
                flash_old($_POST);
                header('Location: ' . url('/auth/register?error=invalid_batch'));
                exit;
            }
        } catch (Exception $e) {
            error_log("Failed to resolve university ID for department $department_id: " . $e->getMessage());
            flash_old($_POST);
            header('Location: ' . url('/auth/register?error=registration_failed'));
            exit;
        }

        // 2. Perform specific check for existing student_id or email within the resolved university context
        try {
            $db = Database::getInstance();
            
            // Check student_id uniqueness
            $stmt_check_id = $db->prepare("SELECT id FROM users WHERE university_id = :uni_id AND student_id = :student_id LIMIT 1");
            $stmt_check_id->execute(['uni_id' => $university_id, 'student_id' => $student_id]);
            if ($stmt_check_id->fetch()) {
                header('Location: ' . url('/auth/register?error=student_id_exists'));
                exit;
            }

            // Check email uniqueness
            $stmt_check_email = $db->prepare("SELECT id FROM users WHERE university_id = :uni_id AND email = :email LIMIT 1");
            $stmt_check_email->execute(['uni_id' => $university_id, 'email' => $email]);
            if ($stmt_check_email->fetch()) {
                header('Location: ' . url('/auth/register?error=email_exists'));
                exit;
            }
        } catch (Exception $e) {
            error_log("Pre-registration existence checks failed: " . $e->getMessage());
        }

        // File upload verification via centralized UploadService (prevents polyglot/extension RCE)
        $photo_filename = null;
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $upload = UploadService::storeImage($_FILES['photo'], 2 * 1024 * 1024);
            if (!$upload['ok']) {
                header('Location: ' . url('/auth/register?error=' . urlencode($upload['error'])));
                exit;
            }
            $photo_filename = $upload['filename'];
        } else {
            header('Location: ' . url('/auth/register?error=photo_required'));
            exit;
        }

        // Cryptographic password hashing
        $password_hash = password_hash($password, HASH_ALGORITHM, ['cost' => HASH_COST]);

        // Resolve student role ID dynamically from database instead of hardcoding 4
        // Look up canonical Student role ID dynamically (no hardcoded magic number)
        $role_id = Policy::getRoleIdByName('student');
        if ($role_id <= 0) {
            UploadService::delete($photo_filename);
            header('Location: ' . url('/auth/register?error=registration_failed'));
            exit;
        }
        try {
            $db = Database::getInstance();
            $stmt_role = $db->prepare("SELECT id FROM roles WHERE name = 'student' LIMIT 1");
            $stmt_role->execute();
            $res_role = $stmt_role->fetch();
            if ($res_role) {
                $role_id = (int)$res_role['id'];
            }
        } catch (Exception $e) {
            error_log("Failed to resolve student role ID: " . $e->getMessage());
        }

        $user_data = [
            'university_id' => $university_id,
            'student_id'    => $student_id,
            'full_name'     => $full_name,
            'email'         => $email,
            'phone'         => $phone,
            'department_id' => $department_id,
            'batch_id'      => $batch_id,
            'photo'         => $photo_filename,
            'password_hash' => $password_hash,
            'role_id'       => $role_id,
            'status'        => 'pending' // Review status initial parameter
        ];

        $inserted_id = User::create($user_data);

        if ($inserted_id > 0) {
            // Record Terms & Privacy consent timestamp and issue email verification token
            try {
                $db = Database::getInstance();
                $db->prepare("UPDATE users SET terms_accepted_at = CURRENT_TIMESTAMP WHERE id = :id")
                   ->execute(['id' => $inserted_id]);

                $raw_token = bin2hex(random_bytes(32));
                $token_hash = hash('sha256', $raw_token);
                $db->prepare("
                    INSERT INTO email_verification_tokens (user_id, email, token_hash, expires_at)
                    VALUES (:uid, :email, :th, CURRENT_TIMESTAMP + INTERVAL '24 hours')
                ")->execute(['uid' => $inserted_id, 'email' => $email, 'th' => $token_hash]);

                require_once dirname(__DIR__) . '/services/MailService.php';
                $verify_link = absolute_url('/auth/verify_email?token=' . urlencode($raw_token));
                MailService::queue(
                    $email,
                    'Verify your UEMP email address',
                    "Welcome to UEMP, {$full_name}!\n\nPlease verify your email address within 24 hours:\n{$verify_link}\n\nYour account will be reviewed by your university administrator.",
                    null,
                    true
                );
            } catch (Throwable $e) {
                error_log('Email verification dispatch failed: ' . $e->getMessage());
            }

            log_audit('student_registered', "Student Registered (ID: $student_id)", $university_id, $inserted_id);
            header('Location: ' . url('/auth/login?success=registered'));
            exit;
        } else {
            // Remove orphaned uploaded photo when DB insert fails
            UploadService::delete($photo_filename);
            header('Location: ' . url('/auth/register?error=registration_failed'));
            exit;
        }
    }

    /**
     * GET: Verify a user's email address from a single-use SHA-256 token link.
     */
    public function verify_email(): void {
        $token = trim((string)($_GET['token'] ?? ''));
        $verified = false;
        $status_message = 'Invalid or expired verification link.';

        if ($token !== '' && preg_match('/^[a-f0-9]{64}$/', $token)) {
            try {
                $db = Database::getInstance();
                $hash = hash('sha256', $token);
                $st = $db->prepare("
                    SELECT id, user_id, email
                    FROM email_verification_tokens
                    WHERE token_hash = :th
                      AND used_at IS NULL
                      AND expires_at > CURRENT_TIMESTAMP
                    LIMIT 1
                ");
                $st->execute(['th' => $hash]);
                $row = $st->fetch();
                if ($row) {
                    $db->beginTransaction();
                    $db->prepare("UPDATE email_verification_tokens SET used_at = CURRENT_TIMESTAMP WHERE id = :id")
                       ->execute(['id' => (int)$row['id']]);
                    $db->prepare("UPDATE users SET email_verified = TRUE WHERE id = :uid")
                       ->execute(['uid' => (int)$row['user_id']]);
                    $db->commit();
                    $verified = true;
                    $status_message = 'Your email address has been verified successfully.';
                    log_audit('email_verified', 'User verified email address', null, (int)$row['user_id']);
                }
            } catch (Throwable $e) {
                if (isset($db) && $db->inTransaction()) {
                    $db->rollBack();
                }
                error_log('AuthController::verify_email error: ' . $e->getMessage());
            }
        }

        $csrf_token = generate_csrf_token();
        $page_title = 'Email Verification';
        $extra_css = ['auth'];
        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/auth/verify_email.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    /**
     * POST: Resend email verification link (anti-enumeration, CSRF protected).
     */
    public function resend_verification(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
            header('Location: ' . url('/auth/login?error=invalid_request'));
            exit;
        }
        $email = trim(strtolower((string)($_POST['email'] ?? '')));
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            try {
                $db = Database::getInstance();
                $st = $db->prepare("SELECT id, full_name, email FROM users WHERE LOWER(email) = :e AND email_verified = FALSE LIMIT 1");
                $st->execute(['e' => $email]);
                $u = $st->fetch();
                if ($u) {
                    $raw_token = bin2hex(random_bytes(32));
                    $token_hash = hash('sha256', $raw_token);
                    $db->prepare("
                        INSERT INTO email_verification_tokens (user_id, email, token_hash, expires_at)
                        VALUES (:uid, :email, :th, CURRENT_TIMESTAMP + INTERVAL '24 hours')
                    ")->execute(['uid' => (int)$u['id'], 'email' => $u['email'], 'th' => $token_hash]);

                    require_once dirname(__DIR__) . '/services/MailService.php';
                    $verify_link = absolute_url('/auth/verify_email?token=' . urlencode($raw_token));
                    MailService::queue(
                        (string)$u['email'],
                        'Verify your UEMP email address',
                        "Hello {$u['full_name']},\n\nClick the link below to verify your email address:\n{$verify_link}\n\nThis link expires in 24 hours.",
                        null,
                        true
                    );
                }
            } catch (Throwable $e) {
                error_log('AuthController::resend_verification error: ' . $e->getMessage());
            }
        }
        $redirect = is_authenticated() ? '/user/profile?success=verification_sent' : '/auth/login?success=verification_sent';
        header('Location: ' . url($redirect));
        exit;
    }

    /**
     * AJAX endpoint to fetch faculties filtered by university ID.
     */
    public function get_faculties(): void {
        $university_id = (int)($_GET['university_id'] ?? 0);
        if ($university_id <= 0) {
            json_response(false, 'Invalid university ID.');
        }

        $cache_key = 'fac_' . $university_id;
        $cached = uemp_catalog_cache_get($cache_key, 300);
        if ($cached !== null) {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
                header('Cache-Control: public, max-age=300');
                header('X-Catalog-Cache: HIT');
            }
            echo json_encode($cached);
            exit;
        }

        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT id, name FROM faculties WHERE university_id = :uni_id AND is_archived = FALSE ORDER BY name ASC");
            $stmt->execute(['uni_id' => $university_id]);
            $facs = $stmt->fetchAll();

            $ustmt = $db->prepare("SELECT academic_term FROM universities WHERE id = :uni_id LIMIT 1");
            $ustmt->execute(['uni_id' => $university_id]);
            $academicTerm = (string)($ustmt->fetchColumn() ?: 'Semester');

            $payload = [
                'success' => true,
                'message' => 'Faculties retrieved successfully.',
                'data' => $facs ?: [],
                'academic_term' => $academicTerm,
            ];
            uemp_catalog_cache_set($cache_key, $payload);

            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
                header('Cache-Control: public, max-age=300');
                header('X-Catalog-Cache: MISS');
            }
            echo json_encode($payload);
            exit;
        } catch (Exception $e) {
            error_log("Failed to fetch faculties: " . $e->getMessage());
            json_response(false, 'A database error occurred.');
        }
    }

    /**
     * AJAX endpoint to fetch departments filtered by faculty ID.
     */
    public function get_departments(): void {
        $faculty_id = (int)($_GET['faculty_id'] ?? 0);
        if ($faculty_id <= 0) {
            json_response(false, 'Invalid faculty ID.');
        }

        $cache_key = 'dept_' . $faculty_id;
        $cached = uemp_catalog_cache_get($cache_key, 300);
        if ($cached !== null) {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
                header('Cache-Control: public, max-age=300');
                header('X-Catalog-Cache: HIT');
            }
            echo json_encode($cached);
            exit;
        }

        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT id, name FROM departments WHERE faculty_id = :fac_id AND is_archived = FALSE ORDER BY name ASC");
            $stmt->execute(['fac_id' => $faculty_id]);
            $depts = $stmt->fetchAll();
            $payload = [
                'success' => true,
                'message' => 'Departments retrieved successfully.',
                'data' => $depts ?: [],
            ];
            uemp_catalog_cache_set($cache_key, $payload);
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
                header('Cache-Control: public, max-age=300');
                header('X-Catalog-Cache: MISS');
            }
            echo json_encode($payload);
            exit;
        } catch (Exception $e) {
            error_log("Failed to fetch departments: " . $e->getMessage());
            json_response(false, 'A database error occurred.');
        }
    }

    /**
     * AJAX endpoint to fetch batches filtered by department ID.
     */
    public function get_batches(): void {
        $department_id = (int)($_GET['department_id'] ?? 0);
        if ($department_id <= 0) {
            json_response(false, 'Invalid department ID.');
        }

        $cache_key = 'bat_' . $department_id;
        $cached = uemp_catalog_cache_get($cache_key, 300);
        if ($cached !== null) {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
                header('Cache-Control: public, max-age=300');
                header('X-Catalog-Cache: HIT');
            }
            echo json_encode($cached);
            exit;
        }

        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT id, name FROM batches WHERE department_id = :dept_id AND is_archived = FALSE");
            $stmt->execute(['dept_id' => $department_id]);
            $batches = $stmt->fetchAll() ?: [];

            // Chronological sort: newest year first, then Fall/Autumn (3) > Summer (2) > Spring (1) > Session/Year (0)
            usort($batches, static function (array $a, array $b): int {
                $parse = static function (string $name): array {
                    $year = 0;
                    $term = 0;
                    // Match "Session 2025-26" -> use ending year 2026 (start 2025)
                    if (preg_match('/Session\s+(\d{4})-(\d{2})/i', $name, $m)) {
                        $year = (int)$m[1];
                        $term = 0;
                    } elseif (preg_match('/\((Spring|Summer|Fall|Autumn|Winter)\s+(\d{4})\)/i', $name, $m)) {
                        $year = (int)$m[2];
                        $t = strtolower($m[1]);
                        $term = ($t === 'fall' || $t === 'autumn' || $t === 'winter') ? 3 : ($t === 'summer' ? 2 : ($t === 'spring' ? 1 : 0));
                    } elseif (preg_match('/^(Spring|Summer|Fall|Autumn|Winter)\s+(\d{4})$/i', trim($name), $m)) {
                        $year = (int)$m[2];
                        $t = strtolower($m[1]);
                        $term = ($t === 'fall' || $t === 'autumn' || $t === 'winter') ? 3 : ($t === 'summer' ? 2 : ($t === 'spring' ? 1 : 0));
                    } elseif (preg_match('/(\d{4})/', $name, $m)) {
                        $year = (int)$m[1];
                        $term = 0;
                    }
                    return [$year, $term];
                };
                [$ya, $ta] = $parse((string)($a['name'] ?? ''));
                [$yb, $tb] = $parse((string)($b['name'] ?? ''));
                if ($ya !== $yb) {
                    return $yb <=> $ya;
                }
                if ($ta !== $tb) {
                    return $tb <=> $ta;
                }
                return strnatcasecmp((string)($b['name'] ?? ''), (string)($a['name'] ?? ''));
            });

            $payload = [
                'success' => true,
                'message' => 'Batches retrieved successfully.',
                'data' => $batches,
            ];
            uemp_catalog_cache_set($cache_key, $payload);
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
                header('Cache-Control: public, max-age=300');
                header('X-Catalog-Cache: MISS');
            }
            echo json_encode($payload);
            exit;
        } catch (Exception $e) {
            error_log("Failed to fetch batches: " . $e->getMessage());
            json_response(false, 'A database error occurred.');
        }
    }


    /**
     * Renders forgot password view.
     */
    public function forgot_password(): void {
        if (is_authenticated()) {
            $this->redirectByUserRole();
        }
        $csrf_token = generate_csrf_token();
        $page_title = 'Recover Password';
        $extra_css = ['auth'];
        
        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/auth/forgot_password.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    /**
     * Handle forgot password submit.
     */
    /**
     * Handle forgot password form submit.
     * Generates a 6-digit verification code (OTP), stores only its HMAC-SHA256
     * digest at rest, rate-limits requests, and never leaks the code in URL/HTML/session.
     */
    public function forgot_password_submit(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . url('/auth/forgot_password'));
            exit;
        }

        $csrf_token = $_POST['csrf_token'] ?? '';
        if (!verify_csrf_token($csrf_token)) {
            header('Location: ' . url('/auth/forgot_password?error=csrf_failed'));
            exit;
        }

        $email = strtolower(trim($_POST['email'] ?? ''));
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            header('Location: ' . url('/auth/forgot_password?error=invalid_email'));
            exit;
        }

        $ip = get_client_ip();
        try {
            $db = Database::getInstance();
            $cutoff = gmdate('Y-m-d H:i:sP', time() - 900);

            $stmt_ip = $db->prepare("
                SELECT COUNT(*) FROM audit_logs
                WHERE action IN ('password_reset_requested', 'password_reset_rate_check')
                  AND ip_address = :ip
                  AND created_at >= :cutoff
            ");
            $stmt_ip->execute(['ip' => $ip, 'cutoff' => $cutoff]);
            $ip_reqs = (int)$stmt_ip->fetchColumn();

            $stmt_em = $db->prepare("
                SELECT COUNT(*) FROM audit_logs
                WHERE action IN ('password_reset_requested', 'password_reset_rate_check')
                  AND details = :detail
                  AND created_at >= :cutoff
            ");
            $stmt_em->execute(['detail' => 'Reset requested for: ' . $email, 'cutoff' => $cutoff]);
            $em_reqs = (int)$stmt_em->fetchColumn();

            if ($ip_reqs >= 5 || $em_reqs >= 3) {
                header('Location: ' . url('/auth/reset_password?success=code_sent'));
                exit;
            }
        } catch (Exception $e) {
            error_log("Forgot password rate limit check error: " . $e->getMessage());
            header('Location: ' . url('/auth/reset_password?success=code_sent'));
            exit;
        }

        $session_uni_id = (isset($_SESSION['university_id']) && (int)$_SESSION['university_id'] > 0)
            ? (int)$_SESSION['university_id']
            : null;
        $user = User::findByEmail($email, $session_uni_id);
        if (!$user && $session_uni_id !== null) {
            $global_cand = User::findByEmail($email, null);
            if ($global_cand && $global_cand['role_name'] === 'super_admin') {
                $user = $global_cand;
            }
        }

        if ($user) {
            try {
                $db = Database::getInstance();
                $stmt_clean = $db->prepare("DELETE FROM password_resets WHERE LOWER(email) = :email");
                $stmt_clean->execute(['email' => $email]);

                $otp_code = sprintf("%06d", random_int(100000, 999999));
                $otp_hash = hash_otp($otp_code);
                $expires_at = gmdate('Y-m-d H:i:sP', time() + 900); // 15 minutes

                $stmt = $db->prepare("
                    INSERT INTO password_resets (university_id, email, token, attempts, used_at, expires_at)
                    VALUES (:uni_id, :email, :token, 0, NULL, :expires_at)
                ");
                $stmt->execute([
                    'uni_id'     => (int)$user['university_id'],
                    'email'      => $email,
                    'token'      => $otp_hash,
                    'expires_at' => $expires_at
                ]);

                $subject = "UEMP Password Reset Verification Code";
                $reset_link = absolute_url('/auth/reset_password');
                $message = "Hello " . $user['full_name'] . ",\n\n"
                         . "Your 6-digit password reset verification code is: " . $otp_code . "\n\n"
                         . "Enter your code here: " . $reset_link . "\n\n"
                         . "This code will expire in 15 minutes.\n\n"
                         . "If you did not request a password reset, please ignore this email.";

                require_once dirname(__DIR__) . '/services/MailService.php';
                $mail_driver = MailService::isConfigured()['driver'];
                if ($mail_driver === 'log' && defined('APP_ENV') && APP_ENV === 'local') {
                    // Local dev-only sink inside gitignored, HTTP-403-blocked storage/logs/
                    $log_line = '[' . gmdate('c') . '] TO=' . $email . ' SUBJECT=' . $subject . ' OTP=' . $otp_code . "\n";
                    @file_put_contents(LOG_DIR . '/mail_dev.log', $log_line, FILE_APPEND | LOCK_EX);
                } else {
                    MailService::queue($email, $subject, $message, null, true);
                }

                log_audit('password_reset_requested', 'Reset requested for: ' . $email, (int)$user['university_id'], (int)$user['id']);
            } catch (Exception $e) {
                error_log("Forgot password token generation error: " . $e->getMessage());
            }
        } else {
            // Identical audit pacing without confirming account existence in response
            log_audit('password_reset_rate_check', 'Reset requested for: ' . $email, null, null);
        }

        // Identical redirect regardless of whether email exists (no OTP leak, no enumeration)
        header('Location: ' . url('/auth/reset_password?success=code_sent'));
        exit;
    }

    /**
     * Renders reset password page with 6-digit verification code field.
     */
    public function reset_password(): void {
        if (is_authenticated()) {
            $this->redirectByUserRole();
        }
        
        $csrf_token = generate_csrf_token();
        $page_title = 'Reset Password';
        $extra_css = ['auth'];
        
        require_once dirname(__DIR__) . '/views/templates/header.php';
        require_once dirname(__DIR__) . '/views/auth/reset_password.php';
        require_once dirname(__DIR__) . '/views/templates/footer.php';
    }

    /**
     * Handle password reset submit with hashed 6-digit OTP, attempt lockout,
     * rate limiting, and full session revocation on success.
     */
    public function reset_password_submit(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . url('/auth/login'));
            exit;
        }

        $csrf_token = $_POST['csrf_token'] ?? '';
        if (!verify_csrf_token($csrf_token)) {
            header('Location: ' . url('/auth/login?error=csrf_failed'));
            exit;
        }

        $email = strtolower(trim($_POST['email'] ?? ''));
        $verification_code = trim($_POST['verification_code'] ?? '');
        $password = $_POST['password'] ?? '';
        $password_confirm = $_POST['password_confirm'] ?? '';

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^\d{6}$/', $verification_code) || empty($password) || empty($password_confirm)) {
            header('Location: ' . url('/auth/reset_password?error=missing_fields'));
            exit;
        }

        if ($password !== $password_confirm) {
            header('Location: ' . url('/auth/reset_password?error=password_mismatch'));
            exit;
        }

        if (!is_strong_password($password)) {
            header('Location: ' . url('/auth/reset_password?error=weak_password'));
            exit;
        }

        try {
            $db = Database::getInstance();
            $ip = get_client_ip();
            $cutoff = gmdate('Y-m-d H:i:sP', time() - 900);
            $now_utc = gmdate('Y-m-d H:i:sP');

            // Per-IP rate limit on OTP verification attempts
            $stmt_rate = $db->prepare("
                SELECT COUNT(*) FROM audit_logs
                WHERE action = 'password_reset_failed_attempt'
                  AND ip_address = :ip
                  AND created_at >= :cutoff
            ");
            $stmt_rate->execute(['ip' => $ip, 'cutoff' => $cutoff]);
            if ((int)$stmt_rate->fetchColumn() >= 10) {
                header('Location: ' . url('/auth/reset_password?error=too_many_attempts'));
                exit;
            }

            $session_uni_id = (isset($_SESSION['university_id']) && (int)$_SESSION['university_id'] > 0)
                ? (int)$_SESSION['university_id']
                : null;

            // Fetch latest unused, unexpired reset record for this email
            $sql_reset = "
                SELECT id, university_id, token, attempts
                FROM password_resets
                WHERE LOWER(email) = :email
                  AND used_at IS NULL
                  AND expires_at > :now_utc
            ";
            $params_reset = ['email' => $email, 'now_utc' => $now_utc];
            if ($session_uni_id !== null) {
                $sql_reset .= " AND (university_id = :uni_id OR university_id IS NULL)";
                $params_reset['uni_id'] = $session_uni_id;
            }
            $sql_reset .= " ORDER BY created_at DESC LIMIT 1";

            $stmt = $db->prepare($sql_reset);
            $stmt->execute($params_reset);
            $reset = $stmt->fetch();

            if (!$reset || (int)$reset['attempts'] >= 5) {
                log_audit('password_reset_failed_attempt', 'Invalid/expired/locked code for: ' . $email, null, null);
                header('Location: ' . url('/auth/reset_password?error=' . ($reset ? 'code_locked' : 'invalid_code')));
                exit;
            }

            $submitted_hash = hash_otp($verification_code);
            if (!hash_equals((string)$reset['token'], $submitted_hash)) {
                $new_attempts = (int)$reset['attempts'] + 1;
                if ($new_attempts >= 5) {
                    $db->prepare("UPDATE password_resets SET attempts = :a, used_at = :now WHERE id = :id")
                       ->execute(['a' => $new_attempts, 'now' => $now_utc, 'id' => $reset['id']]);
                } else {
                    $db->prepare("UPDATE password_resets SET attempts = :a WHERE id = :id")
                       ->execute(['a' => $new_attempts, 'id' => $reset['id']]);
                }
                log_audit('password_reset_failed_attempt', 'Wrong OTP for: ' . $email, $reset['university_id'] ? (int)$reset['university_id'] : null, null);
                header('Location: ' . url('/auth/reset_password?error=' . ($new_attempts >= 5 ? 'code_locked' : 'invalid_code')));
                exit;
            }

            // Locate user matching reset record's university scope
            $target_uni = $reset['university_id'] ? (int)$reset['university_id'] : $session_uni_id;
            $user = User::findByEmail($email, $target_uni);
            if (!$user) {
                header('Location: ' . url('/auth/reset_password?error=invalid_code'));
                exit;
            }

            $user_id = (int)$user['id'];
            $university_id = (int)$user['university_id'];
            $password_hash = password_hash($password, HASH_ALGORITHM, ['cost' => HASH_COST]);

            $db->beginTransaction();

            $stmt_upd = $db->prepare("UPDATE users SET password_hash = :hash, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
            $stmt_upd->execute(['hash' => $password_hash, 'id' => $user_id]);

            // Consume all reset codes for this email
            $stmt_del = $db->prepare("DELETE FROM password_resets WHERE LOWER(email) = :email");
            $stmt_del->execute(['email' => $email]);

            // Revoke ALL active sessions for this user (kicks out attackers)
            $stmt_sess = $db->prepare("DELETE FROM sessions WHERE user_id = :user_id");
            $stmt_sess->execute(['user_id' => $user_id]);

            $db->commit();

            log_audit('password_reset_success', "Password reset via hashed OTP for: $email (sessions revoked)", $university_id, $user_id);
            header('Location: ' . url('/auth/login?success=password_reset'));
            exit;

        } catch (Exception $e) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            error_log("Password reset submission failure: " . $e->getMessage());
            header('Location: ' . url('/auth/reset_password?error=db_error'));
            exit;
        }
    }

    /**
     * Role-based redirections coordinator.
     */
    private function redirectByUserRole(): void {
        if (!empty($_SESSION['redirect_url']) && is_string($_SESSION['redirect_url'])) {
            $target = $_SESSION['redirect_url'];
            unset($_SESSION['redirect_url']);
            if (is_safe_redirect_path($target)) {
                header('Location: ' . $target);
                exit;
            }
        }
        $role = $_SESSION['role_name'] ?? 'student';
        if ($role === 'super_admin') {
            header('Location: ' . url('/superadmin/universities'));
        } elseif ($role === 'election_commissioner') {
            header('Location: ' . url('/commissioner/dashboard'));
        } elseif ($role === 'university_admin') {
            header('Location: ' . url('/admin/dashboard'));
        } else {
            header('Location: ' . url('/user/profile'));
        }
        exit;
    }
}
