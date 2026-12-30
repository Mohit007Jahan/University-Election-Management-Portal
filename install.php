<?php
/**
 * University Election Management Platform (UEMP)
 * Self-Contained Setup & Installation Wizard
 */

define('UEMP_ALLOWED', true);
define('INSTALL_LOCK_FILE', __DIR__ . '/config/install.lock');
define('ENV_FILE', __DIR__ . '/.env');
define('CONFIG_FILE', __DIR__ . '/config/app_config.php');

// Start secure session for step state tracking
ini_set('session.cookie_httponly', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_samesite', 'Lax');
if ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ||
    (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')) {
    ini_set('session.cookie_secure', '1');
}
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 1. Check if installer is already locked
if (file_exists(INSTALL_LOCK_FILE)) {
    http_response_code(403);
    die('<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>UEMP Installer Locked</title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;600;800&family=Inter:wght@400;500&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-base: #0B0F19;
            --bg-surface: rgba(17, 24, 39, 0.75);
            --border-color: rgba(255, 255, 255, 0.08);
            --text-primary: #F3F4F6;
            --text-secondary: #9CA3AF;
            --color-danger: #EF4444;
        }
        body {
            font-family: "Inter", sans-serif;
            background-color: var(--bg-base);
            color: var(--text-primary);
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            margin: 0;
        }
        .lock-card {
            background: var(--bg-surface);
            backdrop-filter: blur(16px);
            border: 1px solid var(--border-color);
            padding: 40px;
            border-radius: 16px;
            text-align: center;
            max-width: 480px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.3);
        }
        h1 {
            font-family: "Outfit", sans-serif;
            font-weight: 800;
            color: var(--color-danger);
            margin-top: 0;
        }
        p {
            color: var(--text-secondary);
            line-height: 1.6;
            margin-bottom: 24px;
        }
        .badge {
            background: rgba(239, 68, 68, 0.15);
            color: var(--color-danger);
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-block;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="lock-card">
        <span class="badge">SECURITY EXCEPTION</span>
        <h1>Installer is Locked</h1>
        <p>The University Election Management Platform (UEMP) has already been successfully installed and configured. To prevent unauthorized database resets, the installer is locked.</p>
        <p>To protect your installation, remove <code style="color: #F59E0B; background: rgba(0,0,0,0.2); padding: 2px 6px; border-radius: 4px; font-size: 13px;">install.php</code> from the web server after deployment.</p>
    </div>
</body>
</html>');
}

// Ensure installation step and CSRF token are initialized
if (!isset($_SESSION['install_step'])) {
    $_SESSION['install_step'] = 1;
}
if (empty($_SESSION['install_csrf_token'])) {
    $_SESSION['install_csrf_token'] = bin2hex(random_bytes(32));
}
$install_csrf_token = $_SESSION['install_csrf_token'];

function verify_install_csrf(?string $token): bool {
    return !empty($token) && !empty($_SESSION['install_csrf_token']) && hash_equals($_SESSION['install_csrf_token'], $token);
}

$error_message = '';
$success_message = '';

// Helper to inspect environment requirements
function get_system_requirements() {
    return [
        'php_version' => [
            'name' => 'PHP Version (8.1+)',
            'met' => PHP_VERSION_ID >= 80100,
            'details' => 'Current version is ' . PHP_VERSION
        ],
        'pdo' => [
            'name' => 'PDO Extension',
            'met' => extension_loaded('pdo'),
            'details' => 'Required for secure database access layer'
        ],
        'pdo_pgsql' => [
            'name' => 'PDO PostgreSQL Driver',
            'met' => extension_loaded('pdo_pgsql'),
            'details' => 'Required for Cloud Supabase database connectivity'
        ],
        'config_writable' => [
            'name' => 'Environment File Writable',
            'met' => (file_exists(ENV_FILE) && is_writable(ENV_FILE)) || (!file_exists(ENV_FILE) && is_writable(__DIR__)),
            'details' => '.env (or project root to create it) must be writable by the web server'
        ],
        'uploads_writable' => [
            'name' => 'Uploads Directory Writable',
            'met' => is_writable(__DIR__ . '/Public') || (file_exists(__DIR__ . '/Public/uploads') && is_writable(__DIR__ . '/Public/uploads')),
            'details' => 'Public/uploads/ must be writable for storing candidate photos'
        ]
    ];
}

// Helper to safely read DB settings from .env (never echoes DB_PASS to HTML)
function get_current_db_config() {
    $host = 'localhost';
    $port = '5432';
    $user = 'postgres';
    $pass = '';
    $name = 'postgres';
    $sslmode = 'require';

    if (file_exists(ENV_FILE) && is_readable(ENV_FILE)) {
        $lines = file(ENV_FILE, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        foreach ($lines as $line) {
            $t = trim($line);
            if ($t === '' || $t[0] === '#' || strpos($t, '=') === false) continue;
            [$k, $v] = explode('=', $t, 2);
            $k = trim($k);
            $v = trim($v);
            if (strlen($v) >= 2 && $v[0] === "'" && $v[strlen($v) - 1] === "'") {
                $v = str_replace("'\\''", "'", substr($v, 1, -1));
            }
            if ($k === 'DB_HOST') $host = $v;
            elseif ($k === 'DB_PORT') $port = $v;
            elseif ($k === 'DB_USER') $user = $v;
            elseif ($k === 'DB_PASS') $pass = $v;
            elseif ($k === 'DB_NAME') $name = $v;
            elseif ($k === 'DB_SSLMODE') $sslmode = $v;
        }
    }

    return compact('host', 'port', 'user', 'pass', 'name', 'sslmode');
}

function env_quote_single(string $val): string {
    return "'" . str_replace("'", "'\\''", str_replace(["\r", "\n", "\0"], '', $val)) . "'";
}

// Helper to write DB configuration safely to .env (no preg_replace or PHP code injection)
function write_db_config($host, $port, $user, $pass, $name, $sslmode) {
    $allowed_ssl = ['require', 'verify-ca', 'verify-full', 'prefer', 'disable'];
    if (!in_array($sslmode, $allowed_ssl, true)) {
        $sslmode = 'require';
    }
    $port_num = max(1, min(65535, (int)$port));

    $updates = [
        'DB_DRIVER'  => 'pgsql',
        'DB_HOST'    => env_quote_single((string)$host),
        'DB_PORT'    => (string)$port_num,
        'DB_USER'    => env_quote_single((string)$user),
        'DB_PASS'    => env_quote_single((string)$pass),
        'DB_NAME'    => env_quote_single((string)$name),
        'DB_SSLMODE' => $sslmode,
    ];

    $existing = [];
    if (file_exists(ENV_FILE)) {
        $existing = file(ENV_FILE, FILE_IGNORE_NEW_LINES) ?: [];
    } else {
        $updates['APP_ENV'] = 'production';
        $updates['APP_DEBUG'] = 'false';
        $updates['APP_KEY'] = bin2hex(random_bytes(32));
    }

    $seen = [];
    $out = [];
    foreach ($existing as $line) {
        $t = trim($line);
        if ($t !== '' && $t[0] !== '#' && strpos($t, '=') !== false) {
            $k = trim(explode('=', $t, 2)[0]);
            if (array_key_exists($k, $updates)) {
                $out[] = $k . '=' . $updates[$k];
                $seen[$k] = true;
                continue;
            }
        }
        $out[] = $line;
    }
    foreach ($updates as $k => $v) {
        if (!isset($seen[$k])) {
            $out[] = $k . '=' . $v;
        }
    }

    return file_put_contents(ENV_FILE, implode("\n", $out) . "\n", LOCK_EX) !== false;
}

function is_install_strong_password(string $password): bool {
    $len = strlen($password);
    if ($len < 8 || $len > 72) return false;
    return preg_match('@[A-Z]@', $password)
        && preg_match('@[a-z]@', $password)
        && preg_match('@[0-9]@', $password)
        && preg_match('@[^A-Za-z0-9\s]@', $password);
}

// Test database connection using custom settings
function test_db_connection($host, $port, $user, $pass, $name, $sslmode) {
    try {
        $dsn = sprintf("pgsql:host=%s;port=%s;dbname=%s;sslmode=%s", $host, $port, $name, $sslmode);
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 5 // 5 seconds timeout for testing
        ];
        $conn = new PDO($dsn, $user, $pass, $options);
        return $conn;
    } catch (PDOException $e) {
        throw new Exception($e->getMessage());
    }
}

// Handle action submissions (CSRF + strict sequential step checks enforced)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $step_now = (int)($_SESSION['install_step'] ?? 1);

    if (!verify_install_csrf($_POST['csrf_token'] ?? '')) {
        $error_message = 'Security token verification failed. Please reload the page and try again.';
    } elseif ($action === 'prev_step') {
        $_SESSION['install_step'] = max(1, $step_now - 1);
        header('Location: install.php');
        exit;
    }

    // Step 1: Requirements validation
    elseif ($action === 'verify_requirements' && $step_now === 1) {
        $reqs = get_system_requirements();
        $all_met = true;
        foreach ($reqs as $r) {
            if (!$r['met']) {
                $all_met = false;
                break;
            }
        }

        if ($all_met) {
            // Create uploads directory if missing
            $uploads_dir = __DIR__ . '/Public/uploads';
            if (!file_exists($uploads_dir)) {
                mkdir($uploads_dir, 0755, true);
            }
            $_SESSION['install_step'] = 2;
            header('Location: install.php');
            exit;
        } else {
            $error_message = 'Please ensure all server and file system requirements are met before proceeding.';
        }
    }

    // Step 2: Configure & Test Database Connection
    elseif ($action === 'configure_database' && $step_now === 2) {
        $host = trim($_POST['db_host'] ?? '');
        $port = trim($_POST['db_port'] ?? '5432');
        $user = trim($_POST['db_user'] ?? '');
        $pass = $_POST['db_pass'] ?? '';
        $name = trim($_POST['db_name'] ?? '');
        $sslmode = $_POST['db_sslmode'] ?? 'require';

        try {
            // Test connection first
            test_db_connection($host, $port, $user, $pass, $name, $sslmode);
            
            // Save settings safely to .env
            if (write_db_config($host, $port, $user, $pass, $name, $sslmode)) {
                $success_message = 'Database credentials verified and saved successfully!';
                $_SESSION['install_step'] = 3;
                header('Location: install.php');
                exit;
            } else {
                $error_message = 'Failed to write configurations to .env. Check write permissions.';
            }
        } catch (Exception $e) {
            $error_message = 'Database Connection Failed: ' . $e->getMessage();
        }
    }

    // Step 3: Run Database Schema Seeding
    elseif ($action === 'initialize_database' && $step_now === 3) {
        $db_config = get_current_db_config();
        try {
            $conn = test_db_connection($db_config['host'], $db_config['port'], $db_config['user'], $db_config['pass'], $db_config['name'], $db_config['sslmode']);
            
            // Load and parse database.sql
            $sql_file = __DIR__ . '/database.sql';
            if (!file_exists($sql_file)) {
                throw new Exception('Database schema file (database.sql) not found in root directory.');
            }
            
            $sql_content = file_get_contents($sql_file);
            
            // Execute the schema script. PostgreSQL natively supports multi-statement block execution
            $conn->exec($sql_content);
            
            $success_message = 'Database schema tables, constraints, functions, and seed roles imported successfully!';
            $_SESSION['install_step'] = 4;
            header('Location: install.php');
            exit;
        } catch (Exception $e) {
            $error_message = 'Schema Initialization Error: ' . $e->getMessage();
        }
    }

    // Step 4: Create Administrator Account
    elseif ($action === 'register_admin' && $step_now === 4) {
        $full_name = trim($_POST['admin_name'] ?? '');
        $student_id = trim($_POST['admin_student_id'] ?? '');
        $email = trim($_POST['admin_email'] ?? '');
        $password = $_POST['admin_pass'] ?? '';
        $confirm_pass = $_POST['admin_pass_confirm'] ?? '';

        if (empty($full_name) || empty($student_id) || empty($email) || empty($password)) {
            $error_message = 'All fields are required to register the administrator.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error_message = 'Please enter a valid administrator email address.';
        } elseif ($password !== $confirm_pass) {
            $error_message = 'Passwords do not match.';
        } elseif (!is_install_strong_password($password)) {
            $error_message = 'Password must be 8-72 characters and include uppercase, lowercase, a number, and a special character.';
        } else {
            $db_config = get_current_db_config();
            try {
                $conn = test_db_connection($db_config['host'], $db_config['port'], $db_config['user'], $db_config['pass'], $db_config['name'], $db_config['sslmode']);
                
                // Verify if administrator role exists
                $stmt = $conn->prepare("SELECT id FROM roles WHERE name = 'super_admin' LIMIT 1");
                $stmt->execute();
                $role = $stmt->fetch(PDO::FETCH_ASSOC);
                $role_id = $role ? $role['id'] : 1; // Fallback to 1 if not found (super_admin role ID)
                
                // Check if admin email or student ID already exists
                $stmt = $conn->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(:email) OR student_id = :student_id LIMIT 1");
                $stmt->execute(['email' => $email, 'student_id' => $student_id]);
                if ($stmt->fetch()) {
                    throw new Exception('A user with this email or Student ID already exists.');
                }
                
                // Hash the password (using standard PASSWORD_BCRYPT matching app config HASH_ALGORITHM)
                $password_hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
                
                // Insert User using PostgreSQL RETURNING id
                $insert_stmt = $conn->prepare("
                    INSERT INTO users (university_id, student_id, full_name, email, password_hash, role_id, status, email_verified)
                    VALUES (1, :student_id, :full_name, :email, :password_hash, :role_id, 'verified', TRUE)
                    RETURNING id
                ");
                $insert_stmt->execute([
                    'student_id' => $student_id,
                    'full_name' => $full_name,
                    'email' => $email,
                    'password_hash' => $password_hash,
                    'role_id' => $role_id
                ]);

                // Create audit log for security record
                $user_id = (int)$insert_stmt->fetchColumn();
                $audit_stmt = $conn->prepare("
                    INSERT INTO audit_logs (university_id, user_id, action, details, ip_address, user_agent)
                    VALUES (1, :user_id, 'admin_installation_setup', 'Default administrator profile registered via installer script', :ip, :ua)
                ");
                $audit_stmt->execute([
                    'user_id' => $user_id,
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
                    'ua' => substr($_SERVER['HTTP_USER_AGENT'] ?? 'Installer Process', 0, 255)
                ]);
                
                // Installation Complete! Lock the wizard
                file_put_contents(INSTALL_LOCK_FILE, 'UEMP_INSTALLED_' . date('c'));
                
                $_SESSION['install_step'] = 5;
                header('Location: install.php');
                exit;
            } catch (Exception $e) {
                $error_message = 'Failed to create administrator account: ' . $e->getMessage();
            }
        }
    } else {
        $error_message = 'Invalid installation step requested. Please follow the wizard in order.';
    }
}

// Gather system specifications for step rendering
$system_requirements = get_system_requirements();
$db_config = get_current_db_config();
$current_step = $_SESSION['install_step'];
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>UEMP Core Installer & Setup Wizard</title>
    
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">
    
    <!-- Styles -->
    <style>
        :root {
            --font-heading: 'Outfit', sans-serif;
            --font-body: 'Inter', sans-serif;
            
            --bg-base: #0B0F19;
            --bg-surface: rgba(17, 24, 39, 0.75);
            --bg-surface-opaque: #111827;
            --border-color: rgba(255, 255, 255, 0.08);
            --border-focus: rgba(37, 99, 235, 0.5);
            --text-primary: #F3F4F6;
            --text-secondary: #9CA3AF;
            --text-muted: #6B7280;
            
            --color-primary: #1E3A8A;
            --color-secondary: #2563EB;
            --color-success: #10B981;
            --color-danger: #EF4444;
            --color-warning: #F59E0B;
            
            --glass-blur: 16px;
        }

        [data-theme="light"] {
            --bg-base: #F8FAFC;
            --bg-surface: rgba(255, 255, 255, 0.8);
            --bg-surface-opaque: #FFFFFF;
            --border-color: rgba(0, 0, 0, 0.08);
            --border-focus: rgba(37, 99, 235, 0.3);
            --text-primary: #0F172A;
            --text-secondary: #475569;
            --text-muted: #94A3B8;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: var(--font-body);
            background-color: var(--bg-base);
            color: var(--text-primary);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow-x: hidden;
            padding: 40px 20px;
        }

        /* Backdrop Glow Blobs */
        .backdrop-glow {
            position: absolute;
            width: 40vw;
            height: 40vw;
            border-radius: 50%;
            filter: blur(120px);
            z-index: -1;
            pointer-events: none;
            opacity: 0.12;
        }
        .glow-1 {
            top: -10%;
            left: -10%;
            background: var(--color-secondary);
        }
        .glow-2 {
            bottom: -10%;
            right: -10%;
            background: var(--color-warning);
        }

        /* Installation Wizard Container */
        .wizard-container {
            width: 100%;
            max-width: 650px;
            background: var(--bg-surface);
            backdrop-filter: blur(var(--glass-blur));
            border: 1px solid var(--border-color);
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.25);
            padding: 40px;
            position: relative;
            transition: all 0.3s ease;
        }

        /* Header logo */
        .wizard-header {
            text-align: center;
            margin-bottom: 35px;
        }

        .logo-icon {
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, var(--color-primary), var(--color-secondary));
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #FFFFFF;
            box-shadow: 0 8px 16px rgba(37, 99, 235, 0.25);
            margin-bottom: 15px;
        }
        .logo-icon svg {
            width: 28px;
            height: 28px;
        }

        h1 {
            font-family: var(--font-heading);
            font-size: 24px;
            font-weight: 800;
            background: linear-gradient(to right, #2563EB, #F59E0B);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 8px;
        }

        .subtitle {
            font-size: 14px;
            color: var(--text-secondary);
        }

        /* Steps progress bar */
        .steps-bar {
            display: flex;
            justify-content: space-between;
            position: relative;
            margin-bottom: 40px;
        }

        .steps-bar::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 0;
            right: 0;
            height: 2px;
            background: var(--border-color);
            z-index: 1;
            transform: translateY(-50%);
        }

        .step-node {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: var(--bg-surface-opaque);
            border: 2px solid var(--border-color);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: 700;
            color: var(--text-muted);
            position: relative;
            z-index: 2;
            transition: all 0.3s ease;
        }

        .step-node.active {
            border-color: var(--color-secondary);
            background: var(--color-secondary);
            color: #FFFFFF;
            box-shadow: 0 0 12px rgba(37, 99, 235, 0.4);
        }

        .step-node.completed {
            border-color: var(--color-success);
            background: var(--color-success);
            color: #FFFFFF;
        }

        /* Content panels */
        .step-panel {
            display: none;
        }
        .step-panel.active {
            display: block;
            animation: fadeIn 0.4s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(8px); }
            to { opacity: 1; transform: translateY(0); }
        }

        h2 {
            font-family: var(--font-heading);
            font-size: 19px;
            font-weight: 700;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        /* Message Boxes */
        .alert {
            padding: 15px;
            border-radius: 10px;
            font-size: 14px;
            line-height: 1.5;
            margin-bottom: 25px;
            border: 1px solid transparent;
        }
        .alert-error {
            background: rgba(239, 68, 68, 0.12);
            border-color: rgba(239, 68, 68, 0.25);
            color: #FF8080;
        }
        .alert-success {
            background: rgba(16, 185, 129, 0.12);
            border-color: rgba(16, 185, 129, 0.25);
            color: #A7F3D0;
        }

        /* Requirements check list */
        .req-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
            margin-bottom: 30px;
        }

        .req-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 14px;
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid var(--border-color);
        }

        .req-info {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .req-title {
            font-size: 14px;
            font-weight: 600;
        }

        .req-desc {
            font-size: 11px;
            color: var(--text-muted);
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 30px;
        }

        .status-met {
            background: rgba(16, 185, 129, 0.15);
            color: var(--color-success);
        }

        .status-failed {
            background: rgba(239, 68, 68, 0.15);
            color: var(--color-danger);
        }

        /* Form styling */
        .form-group {
            margin-bottom: 20px;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        label {
            font-size: 13px;
            font-weight: 600;
            color: var(--text-secondary);
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        input, select {
            width: 100%;
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid var(--border-color);
            padding: 12px 16px;
            border-radius: 10px;
            color: var(--text-primary);
            font-family: var(--font-body);
            font-size: 14px;
            transition: all 0.2s ease;
        }

        input:focus, select:focus {
            border-color: var(--color-secondary);
            outline: none;
            box-shadow: 0 0 8px rgba(37, 99, 235, 0.25);
            background: rgba(255, 255, 255, 0.05);
        }

        /* Action buttons */
        .actions-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 35px;
            border-top: 1px solid var(--border-color);
            padding-top: 25px;
            gap: 15px;
        }

        .btn {
            font-family: var(--font-body);
            font-size: 14px;
            font-weight: 600;
            padding: 12px 24px;
            border-radius: 10px;
            border: none;
            cursor: pointer;
            transition: all 0.25s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--color-secondary), #1d4ed8);
            color: #FFFFFF;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.2);
        }

        .btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 16px rgba(37, 99, 235, 0.35);
        }

        .btn-secondary {
            background: transparent;
            border: 1px solid var(--border-color);
            color: var(--text-secondary);
        }

        .btn-secondary:hover {
            background: rgba(255, 255, 255, 0.05);
            color: var(--text-primary);
        }

        .btn-success {
            background: linear-gradient(135deg, var(--color-success), #047857);
            color: #FFFFFF;
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.2);
        }

        .btn-success:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 16px rgba(16, 185, 129, 0.35);
        }

        .setup-console {
            background: #05070c;
            border: 1px solid rgba(255,255,255,0.05);
            border-radius: 8px;
            padding: 15px;
            font-family: monospace;
            font-size: 12px;
            color: #a7f3d0;
            max-height: 200px;
            overflow-y: auto;
            margin-bottom: 25px;
            line-height: 1.5;
        }

        .complete-status {
            text-align: center;
            padding: 20px 0;
        }

        .success-checkmark {
            width: 80px;
            height: 80px;
            background: rgba(16, 185, 129, 0.1);
            color: var(--color-success);
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 20px;
        }
        .success-checkmark svg {
            width: 44px;
            height: 44px;
        }
    </style>
</head>
<body>

    <div class="backdrop-glow glow-1"></div>
    <div class="backdrop-glow glow-2"></div>

    <div class="wizard-container">
        
        <div class="wizard-header">
            <div class="logo-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                    <path d="M4.75 12h14.5M12 4.75L19.25 12 12 19.25" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </div>
            <h1>UEMP Installation Wizard</h1>
            <div class="subtitle">University Election Management Platform Setup</div>
        </div>

        <!-- Progress Steps -->
        <div class="steps-bar">
            <div class="step-node <?php echo $current_step == 1 ? 'active' : ($current_step > 1 ? 'completed' : ''); ?>">1</div>
            <div class="step-node <?php echo $current_step == 2 ? 'active' : ($current_step > 2 ? 'completed' : ''); ?>">2</div>
            <div class="step-node <?php echo $current_step == 3 ? 'active' : ($current_step > 3 ? 'completed' : ''); ?>">3</div>
            <div class="step-node <?php echo $current_step == 4 ? 'active' : ($current_step > 4 ? 'completed' : ''); ?>">4</div>
            <div class="step-node <?php echo $current_step == 5 ? 'active' : ($current_step > 5 ? 'completed' : ''); ?>">5</div>
        </div>

        <?php if (!empty($error_message)): ?>
            <div class="alert alert-error">
                <strong>Installation Blocked:</strong> <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($success_message)): ?>
            <div class="alert alert-success">
                <strong>Success:</strong> <?php echo htmlspecialchars($success_message); ?>
            </div>
        <?php endif; ?>

        <!-- STEP 1: Requirements Check -->
        <div class="step-panel <?php echo $current_step === 1 ? 'active' : ''; ?>">
            <h2>System & Server Requirements</h2>
            <div class="req-list">
                <?php foreach ($system_requirements as $req): ?>
                    <div class="req-item">
                        <div class="req-info">
                            <span class="req-title"><?php echo htmlspecialchars($req['name']); ?></span>
                            <span class="req-desc"><?php echo htmlspecialchars($req['details']); ?></span>
                        </div>
                        <span class="status-badge <?php echo $req['met'] ? 'status-met' : 'status-failed'; ?>">
                            <?php echo $req['met'] ? 'PASSED' : 'FAILED'; ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>

            <form action="install.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($install_csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="action" value="verify_requirements">
                <div class="actions-row">
                    <span></span>
                    <button type="submit" class="btn btn-primary">
                        Next: Database Configuration &rarr;
                    </button>
                </div>
            </form>
        </div>

        <!-- STEP 2: Database Configuration -->
        <div class="step-panel <?php echo $current_step === 2 ? 'active' : ''; ?>">
            <h2>Database Connection Configuration</h2>
            <p style="font-size: 13px; color: var(--text-secondary); margin-bottom: 25px;">
                Configure connection parameters for the Cloud PostgreSQL / Supabase cluster. These parameters will be validated and automatically synchronized into your <code style="color: var(--color-warning);">config/app_config.php</code> file.
            </p>

            <form action="install.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($install_csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="action" value="configure_database">
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="db_host">Host</label>
                        <input type="text" id="db_host" name="db_host" value="<?php echo htmlspecialchars($db_config['host']); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="db_port">Port</label>
                        <input type="text" id="db_port" name="db_port" value="<?php echo htmlspecialchars($db_config['port']); ?>" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="db_user">Username</label>
                        <input type="text" id="db_user" name="db_user" value="<?php echo htmlspecialchars($db_config['user']); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="db_pass">Password</label>
                        <input type="password" id="db_pass" name="db_pass" value="" autocomplete="new-password" placeholder="Enter database password">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="db_name">Database Name</label>
                        <input type="text" id="db_name" name="db_name" value="<?php echo htmlspecialchars($db_config['name']); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="db_sslmode">SSL Mode</label>
                        <select id="db_sslmode" name="db_sslmode">
                            <option value="require" <?php echo $db_config['sslmode'] === 'require' ? 'selected' : ''; ?>>Require (Recommended)</option>
                            <option value="prefer" <?php echo $db_config['sslmode'] === 'prefer' ? 'selected' : ''; ?>>Prefer</option>
                            <option value="disable" <?php echo $db_config['sslmode'] === 'disable' ? 'selected' : ''; ?>>Disable</option>
                        </select>
                    </div>
                </div>

                <div class="actions-row">
                    <button type="submit" name="action" value="prev_step" class="btn btn-secondary">
                        &larr; Back
                    </button>
                    <button type="submit" class="btn btn-primary">
                        Verify & Continue &rarr;
                    </button>
                </div>
            </form>
        </div>

        <!-- STEP 3: Schema Seeding -->
        <div class="step-panel <?php echo $current_step === 3 ? 'active' : ''; ?>">
            <h2>Database Schema Seeding</h2>
            <p style="font-size: 13px; color: var(--text-secondary); margin-bottom: 20px;">
                The connection is verified. We will now initialize the tables, foreign keys, triggers, constraints, index structures, and populate initial roles from <code style="color: var(--color-warning);">database.sql</code>.
            </p>

            <div class="setup-console">
                $ pg_restore --schema-only --data-only uemp_database.sql<br>
                Ready to execute script...<br>
                - Target Connection: <?php echo htmlspecialchars($db_config['host']); ?>:<?php echo htmlspecialchars($db_config['port']); ?><br>
                - Database: <?php echo htmlspecialchars($db_config['name']); ?><br>
                Waiting for execution.
            </div>

            <form action="install.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($install_csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="action" value="initialize_database">
                <div class="actions-row">
                    <button type="submit" name="action" value="prev_step" class="btn btn-secondary">
                        &larr; Back
                    </button>
                    <button type="submit" class="btn btn-success">
                        Run Database Setup &rarr;
                    </button>
                </div>
            </form>
        </div>

        <!-- STEP 4: Admin Creation -->
        <div class="step-panel <?php echo $current_step === 4 ? 'active' : ''; ?>">
            <h2>Create Primary Administrator Profile</h2>
            <p style="font-size: 13px; color: var(--text-secondary); margin-bottom: 25px;">
                Define credentials for the master system Super Administrator. This account will have full access to manage elections, register universities, and audit voter records.
            </p>

            <form action="install.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($install_csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="action" value="register_admin">

                <div class="form-group">
                    <label for="admin_name">Administrator Full Name</label>
                    <input type="text" id="admin_name" name="admin_name" placeholder="e.g. System Administrator" required>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="admin_student_id">Administrator ID / Username</label>
                        <input type="text" id="admin_student_id" name="admin_student_id" placeholder="e.g. admin-01" required>
                    </div>
                    <div class="form-group">
                        <label for="admin_email">Administrator Email Address</label>
                        <input type="email" id="admin_email" name="admin_email" placeholder="admin@uemp.edu" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="admin_pass">Password</label>
                        <input type="password" id="admin_pass" name="admin_pass" placeholder="Min 8 characters" required>
                    </div>
                    <div class="form-group">
                        <label for="admin_pass_confirm">Confirm Password</label>
                        <input type="password" id="admin_pass_confirm" name="admin_pass_confirm" placeholder="Repeat password" required>
                    </div>
                </div>

                <div class="actions-row">
                    <button type="submit" name="action" value="prev_step" class="btn btn-secondary">
                        &larr; Back
                    </button>
                    <button type="submit" class="btn btn-primary">
                        Complete Installation &rarr;
                    </button>
                </div>
            </form>
        </div>

        <!-- STEP 5: Installation Complete -->
        <div class="step-panel <?php echo $current_step === 5 ? 'active' : ''; ?>">
            <div class="complete-status">
                <div class="success-checkmark">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3">
                        <polyline points="20 6 9 17 4 12"></polyline>
                    </svg>
                </div>
                <h2>Installation Complete!</h2>
                <p style="font-size: 14px; color: var(--text-secondary); margin-bottom: 25px; line-height: 1.6;">
                    The University Election Management Platform (UEMP) has been successfully configured and secured. Database connections and seeding are finalized.
                </p>
                <div style="background: rgba(245, 158, 11, 0.12); border: 1px solid rgba(245, 158, 11, 0.25); border-radius: 8px; padding: 15px; margin-bottom: 30px; font-size: 13px; text-align: left; line-height: 1.5; color: #FCD34D;">
                    <strong>SECURITY RECOMMENDATION:</strong><br>
                    An installation lock file has been created at <code style="background: rgba(0,0,0,0.3); padding: 1px 4px; border-radius: 3px;">config/install.lock</code>. To prevent any reverse engineering or database schema resets, it is highly recommended to <strong>manually delete the `install.php` script</strong> from your server root directory.
                </div>
                
                <a href="/" class="btn btn-success" style="width: 100%; padding: 14px;">
                    Launch UEMP Portal
                </a>
            </div>
        </div>

    </div>

</body>
</html>
