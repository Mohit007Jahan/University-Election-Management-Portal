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
header("Permissions-Policy: camera=(), microphone=(), geolocation=()");
header("Cross-Origin-Opener-Policy: same-origin");
header("Cross-Origin-Resource-Policy: same-origin");
header("X-Permitted-Cross-Domain-Policies: none");
if ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ||
    (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')) {
    header("Strict-Transport-Security: max-age=31536000; includeSubDomains");
}
// Removed 'unsafe-eval'; 'unsafe-inline' will be replaced with nonces when inline scripts/styles move out (Phases 13.4/14.3)
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data:; connect-src 'self'; base-uri 'self'; object-src 'none'; form-action 'self'; frame-ancestors 'none';");

// Load app configuration and helpers
require_once __DIR__ . '/config/app_config.php';
require_once __DIR__ . '/helpers.php';

// Correlation Request ID + Global Exception Handler
$uemp_request_id = bin2hex(random_bytes(8));
define('UEMP_REQUEST_ID', $uemp_request_id);
header('X-Request-Id: ' . $uemp_request_id);

set_exception_handler(function (Throwable $e): void {
    $req_id = defined('UEMP_REQUEST_ID') ? UEMP_REQUEST_ID : 'unknown';
    error_log("[req_id={$req_id}] Uncaught " . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    $wants_json = (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);
    if ($wants_json) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success'    => false,
            'message'    => (defined('UEMP_DEBUG') && UEMP_DEBUG) ? $e->getMessage() : 'Internal server error.',
            'request_id' => $req_id,
        ]);
        exit;
    }
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Server Error | UEMP</title><style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#0b0f19;color:#f3f4f6;font-family:system-ui,sans-serif;padding:24px}.card{max-width:480px;background:#111827;border:1px solid rgba(255,255,255,.08);border-radius:14px;padding:32px;text-align:center}h1{font-size:22px;margin:0 0 12px;color:#ef4444}p{font-size:14px;line-height:1.6;color:#9ca3af;margin:0 0 10px}code{font-size:12px;color:#60a5fa}</style></head><body><div class="card"><h1>Something Went Wrong</h1><p>'
        . ((defined('UEMP_DEBUG') && UEMP_DEBUG) ? esc($e->getMessage()) : 'An unexpected error occurred while processing your request.')
        . '</p><p>Reference ID: <code>' . esc($req_id) . '</code></p></div></body></html>';
    exit;
});

// Redirect to installer if not installed (avoid redirect loop if requesting installer)
if (!file_exists(__DIR__ . '/config/install.lock')) {
    $current_url = $_GET['url'] ?? '';
    if (strpos($current_url, 'install.php') === false && strpos($_SERVER['SCRIPT_NAME'], 'install.php') === false) {
        header('Location: ' . BASE_URL . '/install.php');
        exit;
    }
}

// Election lifecycle auto-transitions run via CLI cron: scripts/cron_update_elections.php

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
    $is_global_superadmin = has_role('super_admin') && !empty($_SESSION['global_mode']);
    if (!$is_global_superadmin && (empty($_SESSION['university_id']) || (int)$_SESSION['university_id'] === 0)) {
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

// Helper to fully tear down a session AND expire the browser session cookie
function uemp_destroy_session(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

// Session Hijacking Protection & Inactivity Expiry Checks
if (is_authenticated()) {
    // Prevent Back-button / shared campus-lab caching on ALL authenticated responses
    header('Cache-Control: no-store, no-cache, must-revalidate, private');
    header('Pragma: no-cache');
    header('Expires: 0');

    $ip = get_client_ip();
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';

    // Verify session signatures (IP + User-Agent)
    if (!isset($_SESSION['ip_address']) || !isset($_SESSION['user_agent'])) {
        uemp_destroy_session();
        header('Location: ' . BASE_URL . '/auth/login?error=session_corrupted');
        exit;
    }

    if ($_SESSION['ip_address'] !== $ip || !hash_equals((string)$_SESSION['user_agent'], (string)$ua)) {
        $reason = ($_SESSION['ip_address'] !== $ip)
            ? "IP changed: {$_SESSION['ip_address']} -> $ip"
            : "User-Agent changed";
        log_audit('session_hijack_detected', $reason, $_SESSION['university_id'] ?? null, $_SESSION['user_id']);
        uemp_destroy_session();
        header('Location: ' . BASE_URL . '/auth/login?error=session_compromised');
        exit;
    }

    // Inactivity Timeout Verification (reads global session_lifetime setting, clamped 60..86400s)
    $configured_lifetime = (int)get_global_setting('session_lifetime', (string)SESSION_LIFETIME);
    $effective_lifetime = max(60, min(86400, $configured_lifetime > 0 ? $configured_lifetime : SESSION_LIFETIME));
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $effective_lifetime)) {
        log_audit('session_timeout', 'User session expired due to inactivity', $_SESSION['university_id'] ?? null, $_SESSION['user_id']);
        uemp_destroy_session();
        header('Location: ' . BASE_URL . '/auth/login?error=session_expired');
        exit;
    }
    
    // Verify session exists in DB sessions table (concurrency / admin revocation check)
    try {
        $db = Database::getInstance();
        $stmt_sess = $db->prepare("SELECT id FROM sessions WHERE id = :id LIMIT 1");
        $stmt_sess->execute(['id' => session_id()]);
        if (!$stmt_sess->fetch()) {
            uemp_destroy_session();
            header('Location: ' . BASE_URL . '/auth/login?error=session_terminated');
            exit;
        }

        // Throttle last_activity DB writes to at most once every 60s (avoids per-GET write amplification)
        $now_ts = time();
        $last_sync = (int)($_SESSION['_db_activity_synced_at'] ?? 0);
        if (($now_ts - $last_sync) >= 60) {
            $stmt_upd = $db->prepare("UPDATE sessions SET last_activity = CURRENT_TIMESTAMP WHERE id = :id");
            $stmt_upd->execute(['id' => session_id()]);
            $_SESSION['_db_activity_synced_at'] = $now_ts;
        }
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
// Explicit controller allowlist (supports singular & plural aliases; blocks arbitrary class loading)
$controller_map = [
    'auth'         => 'AuthController',
    'user'         => 'UserController',
    'admin'        => 'AdminController',
    'election'     => 'ElectionController',
    'elections'    => 'ElectionController',
    'candidate'    => 'CandidateController',
    'candidates'   => 'CandidateController',
    'vote'         => 'VoteController',
    'votes'        => 'VoteController',
    'superadmin'   => 'SuperAdminController',
    'commissioner' => 'CommissionerController',
    'pages'        => 'PagesController',
    'api'          => 'ApiController',
];
$reserved_controllers = array_keys($controller_map);

if (count($url_segments) > 0 && !in_array(strtolower($url_segments[0]), $reserved_controllers, true)) {
    // Treat first segment as University Slug
    $university_slug = strtolower(array_shift($url_segments));
    
    // Set global tenant context in session
    if ($university_slug) {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT id, name, status FROM universities WHERE LOWER(slug) = :slug LIMIT 1");
            $stmt->execute(['slug' => $university_slug]);
            $university = $stmt->fetch();
            
            if ($university) {
                if ($university['status'] === 'suspended') {
                    http_response_code(403);
                    $error_code = 403;
                    $error_title = 'Portal Suspended';
                    $error_message = 'This university portal is currently suspended. Please contact your administrator.';
                    $error_cta_href = BASE_URL . '/auth/login';
                    $error_cta_label = 'Return to Login';
                    $page_title = 'Portal Suspended';
                    require_once __DIR__ . '/views/templates/header.php';
                    require_once __DIR__ . '/views/errors/error.php';
                    require_once __DIR__ . '/views/templates/footer.php';
                    exit;
                }
                unset($_SESSION['global_mode']);
                $_SESSION['university_slug'] = $university_slug;
                $_SESSION['university_id']   = (int)$university['id'];
                $_SESSION['university_name'] = $university['name'];
            } else {
                // Unknown university slug — return 404 without altering active authenticated session context
                if (!is_authenticated()) {
                    unset($_SESSION['university_slug']);
                    $_SESSION['university_id'] = 0;
                    unset($_SESSION['university_name']);
                }
                http_response_code(404);
                $error_code = 404;
                $error_title = 'University Not Found';
                $error_message = "The university portal /{$university_slug} does not exist.";
                $error_cta_href = BASE_URL . '/';
                $error_cta_label = 'Return Home';
                $page_title = 'University Not Found';
                require_once __DIR__ . '/views/templates/header.php';
                require_once __DIR__ . '/views/errors/error.php';
                require_once __DIR__ . '/views/templates/footer.php';
                exit;
            }
        } catch (Exception $e) {
            error_log("Tenant resolution DB error: " . $e->getMessage());
            http_response_code(503);
            exit('Service temporarily unavailable.');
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

// Enforce global maintenance_mode (super_admin & /auth/* login routes remain accessible so admins can turn it off)
$controller_key = strtolower($controller_segment);
if (
    get_global_setting('maintenance_mode', 'off') === 'on' &&
    !has_role('super_admin') &&
    $controller_key !== 'auth'
) {
    $maint_msg = get_global_setting('maintenance_message', 'The system is undergoing scheduled maintenance. Please check back later.');
    http_response_code(503);
    header('Retry-After: 300');
    $error_code = 503;
    $error_title = 'Scheduled Maintenance';
    $error_message = $maint_msg;
    $error_cta_href = BASE_URL . '/auth/login?portal=admin';
    $error_cta_label = 'Admin Sign In';
    $page_title = 'Scheduled Maintenance';
    require_once __DIR__ . '/views/templates/header.php';
    require_once __DIR__ . '/views/errors/error.php';
    require_once __DIR__ . '/views/templates/footer.php';
    exit;
}

// Enforce no-store headers on sensitive guest routes (login, reset, receipt verification)
if (in_array($controller_key, ['auth', 'vote', 'votes'], true)) {
    header('Cache-Control: no-store, no-cache, must-revalidate, private');
    header('Pragma: no-cache');
    header('Expires: 0');
}

// Resolve controller strictly from explicit allowlist map
$controller_class = $controller_map[$controller_key] ?? '';
$controller_path = $controller_class !== '' ? (__DIR__ . '/controllers/' . $controller_class . '.php') : '';

if ($controller_class !== '' && file_exists($controller_path)) {
    require_once $controller_path;
    
    if (class_exists($controller_class) && $method_segment !== '' && $method_segment[0] !== '_') {
        try {
            $ref = new ReflectionMethod($controller_class, $method_segment);
            if (
                $ref->isPublic() &&
                !$ref->isStatic() &&
                $ref->getDeclaringClass()->getName() === $controller_class
            ) {
                $controller_instance = new $controller_class();
                call_user_func_array([$controller_instance, $method_segment], $params);
                exit;
            }
        } catch (ReflectionException $e) {
            // Fall through to 404
        }
    }
}

// Final 404 Fallback (no unauthenticated views/index.php dispatch)
http_response_code(404);
$error_code = 404;
$error_title = 'Page Not Found';
$error_message = "The requested route /{$url} was not found on this server.";
$error_cta_href = url('/');
$error_cta_label = 'Return Home';
$page_title = 'Page Not Found';
require_once __DIR__ . '/views/templates/header.php';
require_once __DIR__ . '/views/errors/error.php';
require_once __DIR__ . '/views/templates/footer.php';
exit;
