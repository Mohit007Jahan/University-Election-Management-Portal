<?php
/**
 * University Election Management Platform (UEMP)
 * Global Helper & Utility Functions
 */

if (!defined('UEMP_ALLOWED')) {
    define('UEMP_ALLOWED', true);
}

require_once __DIR__ . '/config/app_config.php';
require_once __DIR__ . '/config/database.php';

/**
 * Generate a URL path relative to the application root.
 * Uses BASE_URL constant for portability between environments.
 * 
 * @param string $path Relative path (e.g., '/auth/login')
 * @return string Full URL path
 */
function base_url(string $path = ''): string {
    return BASE_URL . $path;
}

/**
 * Generate a slug-aware relative URL path.
 * 
 * @param string $path Relative path (e.g., '/auth/login')
 * @return string Slug-prefixed URL path
 */
function url(string $path = ''): string {
    $base = BASE_URL; // e.g. '' or '/uemp'
    $path_clean = '/' . ltrim($path, '/');
    
    // Avoid prefixing global superadmin or authentication routes with the university slug context
    $segments = explode('/', ltrim($path_clean, '/'));
    if (isset($segments[0]) && in_array($segments[0], ['superadmin', 'auth'])) {
        return $base . $path_clean;
    }
    
    // Check if university slug context is present in session
    if (isset($_SESSION['university_slug']) && !empty($_SESSION['university_slug'])) {
        $slug = $_SESSION['university_slug'];
        
        // Avoid double-prefixing if the path already starts with the slug
        if (isset($segments[0]) && $segments[0] === $slug) {
            return $base . $path_clean;
        }
        
        return $base . '/' . $slug . $path_clean;
    }
    
    return $base . $path_clean;
}

/**
 * Escapes HTML output to protect against Cross-Site Scripting (XSS).
 * 
 * @param string|null $value
 * @return string
 */
function esc(?string $value): string {
    if ($value === null) {
        return '';
    }
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

/**
 * Generates a cryptographically secure CSRF token and registers it in the session.
 * 
 * @return string
 */
function generate_csrf_token(): string {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validates the provided CSRF token against the registered session token.
 * 
 * @param string|null $token
 * @return bool
 */
function verify_csrf_token(?string $token): bool {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Outputs a standardized JSON response and terminates execution.
 * 
 * @param bool $success
 * @param string $message
 * @param array $data
 * @param int $status_code
 * @return void
 */
function json_response(bool $success, string $message, array $data = [], int $status_code = 200): void {
    http_response_code($status_code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data'    => $data
    ]);
    exit;
}

/**
 * Checks if the user is authenticated.
 * 
 * @return bool
 */
function is_authenticated(): bool {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    return isset($_SESSION['user_id']);
}

/**
 * Checks if the current authenticated user has a specific role.
 * Roles: 'super_admin', 'election_commissioner', 'university_admin', 'student'
 * 
 * @param string $role_name
 * @return bool
 */
function has_role(string $role_name): bool {
    if (!is_authenticated()) {
        return false;
    }
    return isset($_SESSION['role_name']) && $_SESSION['role_name'] === $role_name;
}

/**
 * Logs an event to the database audit_logs table.
 * 
 * @param string $action The action description
 * @param string $details Extra context or metadata
 * @param int|null $university_id University tenant association
 * @param int|null $user_id User carrying out action
 * @return bool
 */
function log_audit(string $action, string $details = '', ?int $university_id = null, ?int $user_id = null): bool {
    try {
        $db = Database::getInstance();
        
        // Try resolving tenant details if not explicitly supplied
        if ($university_id === null && isset($_SESSION['university_id'])) {
            $university_id = $_SESSION['university_id'];
        }
        if ($user_id === null && isset($_SESSION['user_id'])) {
            $user_id = $_SESSION['user_id'];
        }

        // Map 0 or empty to null to avoid foreign key violations on global system events
        if ($university_id === 0 || $university_id === '') {
            $university_id = null;
        }

        $ip_address = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        // Handle IPv6 local addresses
        if ($ip_address === '::1') {
            $ip_address = '127.0.0.1';
        }
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';

        $stmt = $db->prepare("
            INSERT INTO audit_logs (university_id, user_id, action, details, ip_address, user_agent)
            VALUES (:university_id, :user_id, :action, :details, :ip_address, :user_agent)
        ");

        return $stmt->execute([
            'university_id' => $university_id,
            'user_id'       => $user_id,
            'action'        => $action,
            'details'       => $details,
            'ip_address'    => $ip_address,
            'user_agent'    => substr($user_agent, 0, 255)
        ]);
    } catch (Exception $e) {
        // Fallback to error log if database is unavailable
        error_log("Failed to write to audit log: " . $e->getMessage());
        return false;
    }
}

/**
 * Validates password strength according to safety rules.
 * Requires min 8 characters, 1 uppercase, 1 lowercase, 1 digit, and 1 special symbol.
 * 
 * @param string $password
 * @return bool
 */
function is_strong_password(string $password): bool {
    if (strlen($password) < 8) {
        return false;
    }
    // Match uppercase, lowercase, numbers, and special characters
    $has_uppercase = preg_match('@[A-Z]@', $password);
    $has_lowercase = preg_match('@[a-z]@', $password);
    $has_number    = preg_match('@[0-9]@', $password);
    $has_special   = preg_match('@[^\w]@', $password);
    
    return $has_uppercase && $has_lowercase && $has_number && $has_special;
}

/**
 * Get client IP address accurately, taking proxy headers into account.
 * 
 * @return string
 */
function get_client_ip(): string {
    if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
        $ip = $_SERVER['HTTP_CLIENT_IP'];
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ip = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0];
    } else {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    }
    return $ip === '::1' ? '127.0.0.1' : $ip;
}

/**
 * Convert comma-separated department IDs to their human-readable names.
 * 
 * @param string|null $ids_str
 * @return string
 */
function get_department_names_by_ids(?string $ids_str): string {
    if (empty($ids_str)) {
        return '';
    }
    try {
        $db = Database::getInstance();
        $ids = array_map('intval', explode(',', $ids_str));
        if (empty($ids)) {
            return '';
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $db->prepare("SELECT name FROM departments WHERE id IN ($placeholders) ORDER BY name ASC");
        $stmt->execute($ids);
        $names = $stmt->fetchAll(PDO::FETCH_COLUMN);
        return implode(', ', $names);
    } catch (Exception $e) {
        error_log("get_department_names_by_ids error: " . $e->getMessage());
        return 'Unknown';
    }
}
