<?php
/**
 * University Election Management Platform (UEMP)
 * Front Controller & Router Entry Point
 */

define('UEMP_ALLOWED', true);

// Strict Security Headers
header("X-Frame-Options: SAMEORIGIN");
header("X-Content-Type-Options: nosniff");
header("Referrer-Policy: strict-origin-when-cross-origin");
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none';");

// Load app configuration and helpers
require_once __DIR__ . '/config/app_config.php';
require_once __DIR__ . '/helpers.php';

// Redirect to installer if not installed (avoid redirect loop if requesting installer)
if (!file_exists(__DIR__ . '/config/install.lock')) {
    $current_url = $_GET['url'] ?? '';
    if (strpos($current_url, 'install.php') === false && strpos($_SERVER['SCRIPT_NAME'], 'install.php') === false) {
        header('Location: ' . BASE_URL . '/install.php');
        exit;
    }
}

// Run time-based election status auto-scheduler
require_once __DIR__ . '/models/Election.php';
Election::autoUpdateStatuses();

// Secure Session Initialization
ini_set('session.cookie_httponly', 1);
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_samesite', 'Lax');

// If HTTPS is active or forwarded via proxy HTTPS (e.g. ngrok), set secure cookie
if ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') || 
    (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')) {
    ini_set('session.cookie_secure', 1);
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Establish safe fallback defaults for university context
if (is_authenticated()) {
    if (empty($_SESSION['university_id']) || $_SESSION['university_id'] === 0) {
        $_SESSION['university_id'] = $_SESSION['auth_university_id'] ?? 1;
    }
} else {
    if (!isset($_SESSION['university_id'])) {
        $_SESSION['university_id'] = 0;
    }
}
if (!isset($_SESSION['university_slug'])) {
    $_SESSION['university_slug'] = '';
}
if (!isset($_SESSION['university_name'])) {
    $_SESSION['university_name'] = '';
}

// Session Hijacking Protection & Inactivity Expiry Checks
if (is_authenticated()) {
    $ip = get_client_ip();
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';

    // Verify session signatures
    if (!isset($_SESSION['ip_address']) || !isset($_SESSION['user_agent'])) {
        // Uninitialized session signatures, destroy session
        session_unset();
        session_destroy();
        header('Location: /auth/login?error=session_corrupted');
        exit;
    }

    if ($_SESSION['ip_address'] !== $ip) {
        // Session hijacking signature mismatch (IP changed), log threat and terminate
        log_audit('session_hijack_detected', "IP changed: {$_SESSION['ip_address']} -> $ip", null, $_SESSION['user_id']);
        session_unset();
        session_destroy();
        header('Location: /auth/login?error=session_compromised');
        exit;
    }

    // Inactivity Timeout Verification
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > SESSION_LIFETIME)) {
        log_audit('session_timeout', 'User session expired due to inactivity', $_SESSION['university_id'] ?? null, $_SESSION['user_id']);
        session_unset();
        session_destroy();
        header('Location: /auth/login?error=session_expired');
        exit;
    }
    
    // Verify session exists in DB sessions table (concurrency / admin revocation check)
    try {
        $db = Database::getInstance();
        $stmt_sess = $db->prepare("SELECT id FROM sessions WHERE id = :id LIMIT 1");
        $stmt_sess->execute(['id' => session_id()]);
        if (!$stmt_sess->fetch()) {
            session_unset();
            session_destroy();
            header('Location: /auth/login?error=session_terminated');
            exit;
        }

        // Update DB session activity
        $stmt_upd = $db->prepare("UPDATE sessions SET last_activity = CURRENT_TIMESTAMP, session_data = :data WHERE id = :id");
        $stmt_upd->execute([
            'id'   => session_id(),
            'data' => serialize($_SESSION)
        ]);
    } catch (Exception $e) {
        error_log("Database session check failed: " . $e->getMessage());
    }

    // Update last activity timestamp
    $_SESSION['last_activity'] = time();
}

// Route Parsing & University Tenant Context Resolution
$url = $_GET['url'] ?? '';
$url = filter_var(trim($url, '/'), FILTER_SANITIZE_URL);
$url_segments = !empty($url) ? explode('/', $url) : [];

/**
 * URL Schema:
 * http://localhost/uemp/{university_slug}/{controller}/{method}/{parameters}
 * or http://localhost/uemp/{controller}/{method}/{parameters} (falls back to default tenant)
 */

$university_slug = null;
$controller_segment = '';
$method_segment = '';
$params = [];

// Determine if first segment represents a university slug (mock query check or alphanumeric slug detection)
// In a real database, we would query the universities table. For now, we will handle both tenant-prefixed and direct URLs.
// A university slug matches a standard format (e.g., lower-case letters, numbers, dashes) and is not a reserved controller name.
$reserved_controllers = ['auth', 'user', 'admin', 'elections', 'candidates', 'votes', 'vote', 'superadmin', 'commissioner', 'pages'];

if (count($url_segments) > 0 && !in_array($url_segments[0], $reserved_controllers)) {
    // Treat first segment as University Slug
    $university_slug = strtolower(array_shift($url_segments));
    
    // Set global tenant context in session
    if ($university_slug) {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT id, name, status FROM universities WHERE LOWER(slug) = :slug LIMIT 1");
            $stmt->execute(['slug' => $university_slug]);
            $university = $stmt->fetch();
            
            // Temporary debug logging
            $log_data = "[" . date('Y-m-d H:i:s') . "] URL: " . ($_GET['url'] ?? '') . "\n"
                      . "Slug: " . $university_slug . "\n"
                      . "Fetched University: " . print_r($university, true) . "\n"
                      . "Session before: id=" . ($_SESSION['university_id'] ?? 'null') . ", slug=" . ($_SESSION['university_slug'] ?? 'null') . "\n\n";
            file_put_contents(__DIR__ . '/debug_routing.txt', $log_data, FILE_APPEND);
            
            if ($university) {
                if ($university['status'] === 'suspended') {
                    die("This university's portal has been suspended. Please contact your administrator.");
                }
                $_SESSION['university_slug'] = $university_slug;
                $_SESSION['university_id']   = $university['id'];
                $_SESSION['university_name'] = $university['name'];
            } else {
                // Reset context if slug not found (only for guests to preserve active session context)
                if (!is_authenticated()) {
                    unset($_SESSION['university_slug']);
                    unset($_SESSION['university_id']);
                    unset($_SESSION['university_name']);
                }
            }
        } catch (Exception $e) {
            // DB might not be initialized yet in Phase 1
            $_SESSION['university_slug'] = $university_slug;
            $_SESSION['university_id']   = 1; // Fallback default
        }
    }
}

// Extract controller segment
if (count($url_segments) > 0) {
    $controller_segment = array_shift($url_segments);
}

// Extract method segment
if (count($url_segments) > 0) {
    $method_segment = array_shift($url_segments);
}

// Remaining segments are parameters
$params = $url_segments;

// Default Routing fallback
if (empty($controller_segment)) {
    $controller_segment = 'auth'; // Default controller
}

if (empty($method_segment)) {
    $method_segment = 'index'; // Default method
}

// Map segment name to Controller Class
// E.g., 'elections' -> 'ElectionController'
$controller_class = str_replace(' ', '', ucwords(str_replace('-', ' ', $controller_segment))) . 'Controller';

// Override case mismatch for SuperAdminController
if ($controller_class === 'SuperadminController') {
    $controller_class = 'SuperAdminController';
}

// Check if Controller class file exists
$controller_path = __DIR__ . '/controllers/' . $controller_class . '.php';

if (file_exists($controller_path)) {
    require_once $controller_path;
    
    if (class_exists($controller_class)) {
        $controller_instance = new $controller_class();
        
        // Execute the method if it is callable
        if (method_exists($controller_instance, $method_segment)) {
            // Call controller action method
            call_user_func_array([$controller_instance, $method_segment], $params);
            exit;
        }
    }
}

// If no controller matched, try loading the template views router as a fallback
$views_index_path = __DIR__ . '/views/index.php';
if (file_exists($views_index_path)) {
    require_once $views_index_path;
    exit;
}

// Final 404 Fallback
http_response_code(404);
echo "<h1>404 Not Found</h1>";
echo "The requested route /" . esc($url) . " was not found on this server.";
