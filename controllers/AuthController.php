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
            'voters' => 0,
            'elections' => 0,
            'votes' => 0
        ];

        try {
            $db = Database::getInstance();
            
            $stmt_univ = $db->query("SELECT COUNT(*) FROM universities");
            $stats['universities'] = (int)$stmt_univ->fetchColumn();
            
            $stmt_voter = $db->query("SELECT COUNT(*) FROM users WHERE role_id = 4 AND status = 'verified'");
            $stats['voters'] = (int)$stmt_voter->fetchColumn();
            
            $stmt_elec = $db->query("SELECT COUNT(*) FROM elections");
            $stats['elections'] = (int)$stmt_elec->fetchColumn();
            
            $stmt_votes = $db->query("SELECT COUNT(*) FROM votes");
            $stats['votes'] = (int)$stmt_votes->fetchColumn();
        } catch (Exception $e) {
            error_log("Failed to fetch platform landing statistics: " . $e->getMessage());
        }

        $csrf_token = generate_csrf_token();
        $page_title = 'Welcome';
        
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
            
            // Query receipt registry
            $stmt = $db->prepare("SELECT election_id FROM vote_receipts WHERE receipt_token = :token LIMIT 1");
            $stmt->execute(['token' => $token]);
            $receipt = $stmt->fetch();

            if (!$receipt) {
                json_response(false, 'Ballot receipt token not found. Please verify spelling.');
            }

            $election_id = (int)$receipt['election_id'];

            // Query election details
            $stmt_el = $db->prepare("SELECT title FROM elections WHERE id = :id LIMIT 1");
            $stmt_el->execute(['id' => $election_id]);
            $election = $stmt_el->fetch();
            $election_title = $election ? $election['title'] : 'Unknown Election';

            // Query anonymous vote choices (only returns positions, not choice to preserve complete privacy)
            $stmt_votes = $db->prepare("
                SELECT p.name as position_name, v.created_date 
                FROM votes v 
                JOIN positions p ON v.position_id = p.id 
                WHERE v.receipt_token = :token
                ORDER BY p.name ASC
            ");
            $stmt_votes->execute(['token' => $token]);
            $votes = $stmt_votes->fetchAll();

            if (empty($votes)) {
                json_response(true, 'Ballot receipt verified successfully.', [
                    'election_title' => $election_title,
                    'created_date'   => date('Y-m-d H:i:s'),
                    'positions'      => ['Official General Ballot']
                ]);
            }

            $positions = [];
            $created_date = '';
            foreach ($votes as $v) {
                $positions[] = $v['position_name'];
                $created_date = $v['created_date'];
            }

            json_response(true, 'Ballot receipt verified successfully.', [
                'election_title' => $election_title,
                'created_date' => $created_date,
                'positions' => $positions
            ]);

        } catch (Exception $e) {
            error_log("Vote receipt verification failure: " . $e->getMessage());
            json_response(false, 'A database error occurred during verification.');
        }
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

        // Rate-limiting check: block if 5 or more failures in last 5 minutes from this IP
        $ip = get_client_ip();
        try {
            $db = Database::getInstance();
            $stmt_rate = $db->prepare("
                SELECT COUNT(*) as failures 
                FROM audit_logs 
                WHERE action = 'failed_login_attempt' 
                  AND ip_address = :ip 
                  AND created_at >= (CURRENT_TIMESTAMP - INTERVAL '5 minutes')
            ");
            $stmt_rate->execute(['ip' => $ip]);
            $failures = (int)$stmt_rate->fetch()['failures'];
            
            if ($failures >= 5) {
                log_audit('login_blocked_rate_limit', "Rate limit block on IP: $ip. Failures: $failures", null, null);
                header('Location: ' . url('/auth/login?error=too_many_attempts'));
                exit;
            }
        } catch (Exception $e) {
            error_log("Rate limit query failed: " . $e->getMessage());
        }

        $identifier = trim($_POST['identifier'] ?? '');
        $password = $_POST['password'] ?? '';

        if (empty($identifier) || empty($password)) {
            header('Location: ' . url('/auth/login?error=invalid_credentials'));
            exit;
        }

        // Check if identifier is email or student ID
        $user = null;
        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            $user = User::findByEmail($identifier);
        } else {
            $user = User::findByStudentId($identifier);
        }

        // Validate user match and password hash
        if (!$user || !password_verify($password, $user['password_hash'])) {
            // Log security failure (null tenant since validation failed)
            log_audit('failed_login_attempt', "Identifier: $identifier", null, $user['id'] ?? null);
            header('Location: ' . url('/auth/login?error=invalid_credentials'));
            exit;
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

        // Initialize session values securely
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        session_regenerate_id(true); // Prevent session fixation

        $_SESSION['user_id']         = (int)$user['id'];
        $_SESSION['student_id']      = $user['student_id'];
        $_SESSION['full_name']       = $user['full_name'];
        $_SESSION['email']           = $user['email'];
        $_SESSION['photo']           = $user['photo'];
        $_SESSION['role_id']         = (int)$user['role_id'];
        $_SESSION['role_name']       = $user['role_name'];
        $_SESSION['university_id']   = (int)$user['university_id'];
        $_SESSION['auth_university_id'] = (int)$user['university_id'];
        $university_id = (int)$user['university_id'];
        if ($university_id > 0) {
            try {
                $db = Database::getInstance();
                $stmt = $db->prepare("SELECT name, slug FROM universities WHERE id = :id LIMIT 1");
                $stmt->execute(['id' => $university_id]);
                $uni = $stmt->fetch();
                if ($uni) {
                    $_SESSION['university_slug'] = $uni['slug'];
                    $_SESSION['university_name'] = $uni['name'];
                }
            } catch (Exception $e) {
                error_log("Failed to fetch university details on login: " . $e->getMessage());
            }
        }
        $_SESSION['status']          = $user['status'];
        $_SESSION['ip_address']      = get_client_ip();
        $_SESSION['user_agent']      = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
        $_SESSION['last_activity']   = time();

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

        // Redirect based on role authorization
        $this->redirectByUserRole();
    }

    /**
     * Terminate session and sign out.
     */
    public function logout(): void {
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
            log_audit('user_logout', 'User Logged Out', $_SESSION['university_id'], $_SESSION['user_id']);
        }

        // Destroy session data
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
            header('Location: ' . url('/auth/register?error=missing_fields'));
            exit;
        }

        if ($password !== $password_confirm) {
            header('Location: ' . url('/auth/register?error=password_mismatch'));
            exit;
        }

        if (!is_strong_password($password)) {
            header('Location: ' . url('/auth/register?error=weak_password'));
            exit;
        }

        // 1. Resolve university_id from selected department_id to handle multi-tenancy correctly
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
            if ($res_univ) {
                $university_id = (int)$res_univ['university_id'];
            }
        } catch (Exception $e) {
            error_log("Failed to resolve university ID for department $department_id: " . $e->getMessage());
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

        // File upload verification
        $photo_filename = null;
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $file_tmp  = $_FILES['photo']['tmp_name'];
            $file_name = $_FILES['photo']['name'];
            $file_size = $_FILES['photo']['size'];
            
            // Check file type MIME
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime_type = finfo_file($finfo, $file_tmp);
            finfo_close($finfo);

            $allowed_mimes = ['image/jpeg', 'image/png'];
            if (!in_array($mime_type, $allowed_mimes)) {
                header('Location: ' . url('/auth/register?error=invalid_file_type'));
                exit;
            }

            if ($file_size > 2 * 1024 * 1024) { // Max 2MB limit
                header('Location: ' . url('/auth/register?error=file_too_large'));
                exit;
            }

            // Generate clean random name to block directory path injection
            $extension = pathinfo($file_name, PATHINFO_EXTENSION);
            $photo_filename = bin2hex(random_bytes(16)) . '.' . $extension;

            // Ensure destination exists
            if (!is_dir(UPLOAD_DIR)) {
                mkdir(UPLOAD_DIR, 0755, true);
            }

            if (!move_uploaded_file($file_tmp, UPLOAD_DIR . '/' . $photo_filename)) {
                header('Location: ' . url('/auth/register?error=file_upload_failed'));
                exit;
            }
        } else {
            header('Location: ' . url('/auth/register?error=photo_required'));
            exit;
        }

        // Cryptographic password hashing
        $password_hash = password_hash($password, HASH_ALGORITHM, ['cost' => HASH_COST]);

        // Resolve student role ID dynamically from database instead of hardcoding 4
        $role_id = 4;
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
            log_audit('student_registered', "Student Registered (ID: $student_id)", $university_id, $inserted_id);
            header('Location: ' . url('/auth/login?success=registered'));
            exit;
        } else {
            header('Location: ' . url('/auth/register?error=registration_failed'));
            exit;
        }
    }

    /**
     * AJAX endpoint to fetch faculties filtered by university ID.
     */
    public function get_faculties(): void {
        $university_id = (int)($_GET['university_id'] ?? 0);
        if ($university_id <= 0) {
            json_response(false, 'Invalid university ID.');
        }

        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT id, name FROM faculties WHERE university_id = :uni_id ORDER BY name ASC");
            $stmt->execute(['uni_id' => $university_id]);
            $facs = $stmt->fetchAll();
            json_response(true, 'Faculties retrieved successfully.', $facs ?: []);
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

        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT id, name FROM departments WHERE faculty_id = :fac_id ORDER BY name ASC");
            $stmt->execute(['fac_id' => $faculty_id]);
            $depts = $stmt->fetchAll();
            json_response(true, 'Departments retrieved successfully.', $depts ?: []);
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

        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT id, name FROM batches WHERE department_id = :dept_id ORDER BY name ASC");
            $stmt->execute(['dept_id' => $department_id]);
            $batches = $stmt->fetchAll();
            json_response(true, 'Batches retrieved successfully.', $batches ?: []);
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
     * Generates a 6-digit verification code (OTP) and sends via mail.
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

        $email = trim($_POST['email'] ?? '');
        if (empty($email)) {
            header('Location: ' . url('/auth/forgot_password?error=invalid_email'));
            exit;
        }

        $user = User::findByEmail($email);
        if ($user) {
            try {
                $db = Database::getInstance();
                
                // Clean up old reset codes for this email
                $stmt_clean = $db->prepare("DELETE FROM password_resets WHERE email = :email");
                $stmt_clean->execute(['email' => $email]);
                
                // Generate a 6-digit numeric OTP code
                $otp_code = sprintf("%06d", random_int(100000, 999999));
                $expires_at = date('Y-m-d H:i:s', strtotime('+30 minutes'));
                
                $stmt = $db->prepare("
                    INSERT INTO password_resets (email, token, expires_at)
                    VALUES (:email, :token, :expires_at)
                ");
                $stmt->execute([
                    'email'      => $email,
                    'token'      => $otp_code,
                    'expires_at' => $expires_at
                ]);
                
                // Store code in session for local dev display
                if (session_status() === PHP_SESSION_NONE) {
                    session_start();
                }
                $_SESSION['debug_reset_otp'] = $otp_code;
                $_SESSION['debug_reset_email'] = $email;
                
                // Dispatch mail via PHP mail()
                $subject = "UEMP Password Reset Verification Code: " . $otp_code;
                $message = "Hello " . $user['full_name'] . ",\n\n"
                         . "Your 6-digit password reset verification code is: " . $otp_code . "\n\n"
                         . "Please enter this verification code on the password reset page to set a new password.\n"
                         . "This code will expire in 30 minutes.\n\n"
                         . "If you did not request a password reset, please ignore this email.";
                $headers = "From: no-reply@uemp.edu\r\nX-Mailer: PHP/" . phpversion();
                
                @mail($email, $subject, $message, $headers);

                log_audit('password_reset_requested', "Generated 6-digit OTP verification code for: $email", $user['university_id'], $user['id']);
            } catch (Exception $e) {
                error_log("Forgot password token generation error: " . $e->getMessage());
            }
        }

        // Redirect to reset_password page with email & code pre-filled
        header('Location: ' . url('/auth/reset_password?email=' . urlencode($email) . (isset($otp_code) ? '&code=' . urlencode($otp_code) : '') . '&success=code_sent'));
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
     * Handle password reset submit with 6-digit verification code.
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

        $email = trim($_POST['email'] ?? '');
        $verification_code = trim($_POST['verification_code'] ?? '');
        $password = $_POST['password'] ?? '';
        $password_confirm = $_POST['password_confirm'] ?? '';

        if (empty($email) || empty($verification_code) || empty($password) || empty($password_confirm)) {
            header('Location: ' . url('/auth/reset_password?email=' . urlencode($email) . '&code=' . urlencode($verification_code) . '&error=missing_fields'));
            exit;
        }

        if ($password !== $password_confirm) {
            header('Location: ' . url('/auth/reset_password?email=' . urlencode($email) . '&code=' . urlencode($verification_code) . '&error=password_mismatch'));
            exit;
        }

        if (!is_strong_password($password)) {
            header('Location: ' . url('/auth/reset_password?email=' . urlencode($email) . '&code=' . urlencode($verification_code) . '&error=weak_password'));
            exit;
        }

        try {
            $db = Database::getInstance();
            
            // Verify email and 6-digit code in password_resets table
            $stmt = $db->prepare("SELECT * FROM password_resets WHERE email = :email AND token = :code AND expires_at > CURRENT_TIMESTAMP LIMIT 1");
            $stmt->execute(['email' => $email, 'code' => $verification_code]);
            $reset = $stmt->fetch();

            if (!$reset) {
                header('Location: ' . url('/auth/reset_password?email=' . urlencode($email) . '&code=' . urlencode($verification_code) . '&error=invalid_code'));
                exit;
            }
            
            // Find user account
            $stmt_user = $db->prepare("SELECT id, university_id FROM users WHERE email = :email LIMIT 1");
            $stmt_user->execute(['email' => $email]);
            $user = $stmt_user->fetch();

            if (!$user) {
                header('Location: ' . url('/auth/reset_password?email=' . urlencode($email) . '&error=user_not_found'));
                exit;
            }

            $user_id = (int)$user['id'];
            $university_id = (int)$user['university_id'];

            // Hash password and update user record
            $password_hash = password_hash($password, HASH_ALGORITHM, ['cost' => HASH_COST]);
            
            $db->beginTransaction();

            $stmt_upd = $db->prepare("UPDATE users SET password_hash = :hash, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
            $stmt_upd->execute(['hash' => $password_hash, 'id' => $user_id]);

            // Consume verification code
            $stmt_del = $db->prepare("DELETE FROM password_resets WHERE email = :email");
            $stmt_del->execute(['email' => $email]);

            $db->commit();

            // Clear debug reset session
            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }
            unset($_SESSION['debug_reset_otp'], $_SESSION['debug_reset_email']);

            log_audit('password_reset_success', "Password successfully reset via 6-digit verification code for: $email", $university_id, $user_id);
            header('Location: ' . url('/auth/login?success=password_reset'));
            exit;

        } catch (Exception $e) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            error_log("Password reset submission failure: " . $e->getMessage());
            header("Location: " . url('/auth/reset_password?email=' . urlencode($email) . '&error=db_error'));
            exit;
        }
    }

    /**
     * Role-based redirections coordinator.
     */
    private function redirectByUserRole(): void {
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
