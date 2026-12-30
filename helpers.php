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
    
    // Avoid prefixing global routes with the university slug context
    $segments = explode('/', ltrim($path_clean, '/'));
    if (isset($segments[0]) && in_array($segments[0], ['superadmin', 'auth', 'pages'], true)) {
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
 * Generate a root-relative asset URL that is NEVER prefixed with a university slug.
 * Works identically on root and subfolder deployments via BASE_URL.
 *
 * @param string $path Relative asset path (e.g., '/assets/images/logo.png')
 * @return string
 */
function asset_url(string $path): string {
    $clean = '/' . ltrim($path, '/');
    $url = BASE_URL . $clean;
    // Append cache-busting mtime version for static assets under /assets/ or /Public/
    if (str_starts_with($clean, '/assets/') || (str_starts_with($clean, '/Public/') && !str_starts_with($clean, '/Public/uploads/'))) {
        $full = __DIR__ . $clean;
        if (is_file($full)) {
            $mtime = @filemtime($full);
            if ($mtime !== false) {
                $url .= '?v=' . $mtime;
            }
        }
    }
    return $url;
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
 * Forces rotation of the session CSRF token (call on login/logout/privilege change).
 *
 * @return string
 */
function regenerate_csrf_token(): string {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}

/**
 * Computes a keyed HMAC-SHA256 digest for one-time codes (OTPs) stored at rest.
 *
 * @param string $code
 * @return string
 */
function hash_otp(string $code): string {
    $key = (defined('APP_KEY') && APP_KEY !== '') ? APP_KEY : hash('sha256', __FILE__ . 'uemp-otp');
    return hash_hmac('sha256', $code, $key);
}

/**
 * Computes a domain-separated keyed HMAC-SHA256 digest for ballot receipt tokens
 * stored in vote_receipts (prevents plaintext token exposure at rest).
 *
 * @param string $token
 * @return string
 */
function hash_receipt_token(string $token): string {
    $base = (defined('APP_KEY') && APP_KEY !== '') ? APP_KEY : hash('sha256', __FILE__ . 'uemp-receipt');
    return hash_hmac('sha256', $token, $base . ':receipt');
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
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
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

        $ip_address = get_client_ip();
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
    $len = strlen($password);
    if ($len < 8 || $len > 72) {
        return false;
    }
    // Match uppercase, lowercase, numbers, and non-whitespace special characters
    $has_uppercase = preg_match('@[A-Z]@', $password);
    $has_lowercase = preg_match('@[a-z]@', $password);
    $has_number    = preg_match('@[0-9]@', $password);
    $has_special   = preg_match('@[^A-Za-z0-9\s]@', $password);
    
    return $has_uppercase && $has_lowercase && $has_number && $has_special;
}

/**
 * Get client IP address safely.
 * Proxy headers are ONLY trusted when REMOTE_ADDR is in TRUSTED_PROXIES.
 * 
 * @return string
 */
function get_client_ip(): string {
    $remote = trim((string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
    if ($remote === '::1') {
        $remote = '127.0.0.1';
    }

    $trusted_raw = defined('TRUSTED_PROXIES') ? trim(TRUSTED_PROXIES) : '';
    $trusted_proxies = $trusted_raw === '' ? [] : array_filter(array_map('trim', explode(',', $trusted_raw)));

    if (!empty($trusted_proxies) && in_array($remote, $trusted_proxies, true)) {
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $candidates = array_map('trim', explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']));
            foreach ($candidates as $cand) {
                if (filter_var($cand, FILTER_VALIDATE_IP)) {
                    return $cand === '::1' ? '127.0.0.1' : $cand;
                }
            }
        }
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            $cand = trim((string)$_SERVER['HTTP_CLIENT_IP']);
            if (filter_var($cand, FILTER_VALIDATE_IP)) {
                return $cand === '::1' ? '127.0.0.1' : $cand;
            }
        }
    }

    return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '127.0.0.1';
}

/**
 * Reserved route/system slugs that university tenants may never claim.
 */
const UEMP_RESERVED_SLUGS = [
    'admin', 'auth', 'superadmin', 'commissioner', 'user', 'users',
    'candidate', 'candidates', 'election', 'elections', 'vote', 'votes',
    'pages', 'assets', 'public', 'api', 'install', 'sw', 'health',
    'favicon', 'login', 'logout', 'register', 'robots', 'sitemap',
    'static', 'uploads', 'uemp', 'storage', 'config', 'controllers',
    'models', 'middleware', 'services', 'views', 'tests', 'logo',
    'manifest', 'offline',
];

function get_global_setting(string $key, string $default = ''): string {
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            $db = Database::getInstance();
            $rows = $db->query("SELECT setting_key, setting_value FROM settings WHERE university_id IS NULL")->fetchAll();
            foreach ($rows as $row) {
                $cache[(string)$row['setting_key']] = (string)($row['setting_value'] ?? '');
            }
        } catch (Exception $e) {
            error_log("get_global_setting error: " . $e->getMessage());
        }
    }
    return array_key_exists($key, $cache) ? $cache[$key] : $default;
}

/**
 * Validate that a saved redirect URL is a safe single-slash relative path
 * (blocks open redirects like //evil.com or https://evil.com).
 */
function is_safe_redirect_path(string $path): bool {
    return $path !== ''
        && $path[0] === '/'
        && !str_starts_with($path, '//')
        && strpos($path, '://') === false
        && strpos($path, "\r") === false
        && strpos($path, "\n") === false;
}

/**
 * Store a one-time session flash message (replaces spoofable query-string alerts).
 */
function flash_set(string $type, string $message): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $_SESSION['_flash'][$type] = $message;
}

/**
 * Retrieve and clear a one-time session flash message.
 */
function flash_get(string $type): ?string {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (!isset($_SESSION['_flash'][$type])) {
        return null;
    }
    $val = (string)$_SESSION['_flash'][$type];
    unset($_SESSION['_flash'][$type]);
    return $val;
}

/**
 * Store sanitized previous POST values in session flash (NEVER passwords or CSRF tokens).
 */
function flash_old(array $values, array $exclude = ['password', 'password_confirm', 'current_password', 'new_password', 'confirm_password', 'csrf_token']): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $safe = [];
    foreach ($values as $k => $v) {
        if (!is_string($k) || in_array($k, $exclude, true)) {
            continue;
        }
        if (is_scalar($v)) {
            $safe[$k] = substr((string)$v, 0, 5000);
        }
    }
    $_SESSION['_old_input'] = $safe;
}

/**
 * Retrieve a previously flashed form input value (one-shot read).
 */
function old(string $key, string $default = ''): string {
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_start();
    }
    if (!isset($_SESSION['_old_input'][$key])) {
        return $default;
    }
    $val = (string)$_SESSION['_old_input'][$key];
    unset($_SESSION['_old_input'][$key]);
    return $val;
}

/**
 * Validate optional phone number format (digits, spaces, +, -, parentheses; 7..20 chars).
 */
function validate_phone(string $phone): bool {
    if ($phone === '') {
        return true;
    }
    return strlen($phone) <= 20 && preg_match('/^[0-9+\-\s()]{7,20}$/', $phone) === 1;
}

/**
 * Verify that optional department_id belongs to university_id and batch_id belongs to department_id.
 */
function is_valid_tenant_academic_unit(int $uni_id, ?int $dept_id, ?int $batch_id): bool {
    if ($dept_id === null || $dept_id <= 0) {
        return ($batch_id === null || $batch_id <= 0);
    }
    try {
        $db = Database::getInstance();
        $st = $db->prepare("
            SELECT 1 FROM departments d
            JOIN faculties f ON d.faculty_id = f.id
            WHERE d.id = :did AND f.university_id = :uid
            LIMIT 1
        ");
        $st->execute(['did' => $dept_id, 'uid' => $uni_id]);
        if (!$st->fetchColumn()) {
            return false;
        }
        if ($batch_id !== null && $batch_id > 0) {
            $sb = $db->prepare("SELECT 1 FROM batches WHERE id = :bid AND department_id = :did LIMIT 1");
            $sb->execute(['bid' => $batch_id, 'did' => $dept_id]);
            if (!$sb->fetchColumn()) {
                return false;
            }
        }
        return true;
    } catch (Exception $e) {
        error_log("is_valid_tenant_academic_unit error: " . $e->getMessage());
        return false;
    }
}

/**
 * Convert comma-separated department IDs to their human-readable names,
 * optionally scoped to a specific university tenant.
 * 
 * @param string|null $ids_str
 * @param int|null $university_id
 * @return string
 */
/**
 * Translate a UI key from lang/{locale}.php (allowlisted locales, falls back to 'en').
 */
function t(string $key, ?string $locale = null): string {
    static $bundles = [];
    $loc = $locale ?? ($_SESSION['locale'] ?? 'en');
    if (!in_array($loc, ['en', 'bn'], true)) {
        $loc = 'en';
    }
    if (!isset($bundles[$loc])) {
        $path = __DIR__ . '/lang/' . $loc . '.php';
        $bundles[$loc] = file_exists($path) ? (array)(require $path) : [];
    }
    if (!isset($bundles['en'])) {
        $en_path = __DIR__ . '/lang/en.php';
        $bundles['en'] = file_exists($en_path) ? (array)(require $en_path) : [];
    }
    return (string)($bundles[$loc][$key] ?? $bundles['en'][$key] ?? $key);
}

/**
 * Neutralize CSV formula injection (CWE-1236) by prefixing cells that begin
 * with =, +, -, @, tab, or CR with a leading single quote.
 */
function csv_escape_cell(mixed $value): string {
    $str = (string)($value ?? '');
    if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $str;
    }
    return $str;
}

/**
 * Resolve department names for comma-separated IDs within a university tenant.
 */
function get_department_names_by_ids(?string $ids_str, ?int $university_id = null): string {
    if (empty($ids_str)) {
        return '';
    }
    try {
        $db = Database::getInstance();
        $ids = array_values(array_filter(array_map('intval', explode(',', $ids_str)), fn($id) => $id > 0));
        if (empty($ids)) {
            return '';
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "SELECT d.name FROM departments d";
        $params = $ids;
        if ($university_id !== null && $university_id > 0) {
            $sql .= " JOIN faculties f ON d.faculty_id = f.id WHERE d.id IN ($placeholders) AND f.university_id = ?";
            $params[] = $university_id;
        } else {
            $sql .= " WHERE d.id IN ($placeholders)";
        }
        $sql .= " ORDER BY d.name ASC";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $names = $stmt->fetchAll(PDO::FETCH_COLUMN);
        return implode(', ', $names);
    } catch (Exception $e) {
        error_log("get_department_names_by_ids error: " . $e->getMessage());
        return 'Unknown';
    }
}

/**
 * Render a crisp monochrome 1.5px stroke SVG icon (Lucide-style).
 * Eliminates raw Unicode emojis across core navigation, dashboards, and landing UI.
 */
function uemp_icon(string $name, int $size = 18, string $class = ''): string {
    static $paths = [
        'shield'        => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'shield-check'  => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
        'lock'          => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'check'         => '<polyline points="20 6 9 17 4 12"/>',
        'check-circle'  => '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
        'x-circle'      => '<circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/>',
        'x'             => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
        'users'         => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'user'          => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'user-check'    => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><polyline points="16 11 18 13 22 9"/>',
        'clock'         => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'ballot'        => '<rect x="3" y="3" width="18" height="18" rx="3"/><path d="m9 12 2 2 4-4"/>',
        'vote'          => '<path d="m9 12 2 2 4-4"/><path d="M5 7c0-1.1.9-2 2-2h10a2 2 0 0 1 2 2v12H5V7Z"/><path d="M22 19H2"/>',
        'chart'         => '<path d="M3 3v18h18"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/>',
        'building'      => '<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4"/><path d="M8 6h.01"/><path d="M16 6h.01"/><path d="M12 6h.01"/><path d="M12 10h.01"/><path d="M12 14h.01"/><path d="M16 10h.01"/><path d="M16 14h.01"/><path d="M8 10h.01"/><path d="M8 14h.01"/>',
        'search'        => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        'arrow-right'   => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
        'arrow-left'    => '<path d="m12 19-7-7 7-7"/><path d="M19 12H5"/>',
        'chevron-down'  => '<path d="m6 9 6 6 6-6"/>',
        'file-text'     => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
        'key'           => '<circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6"/><path d="m15.5 7.5 3 3L22 7l-3-3"/>',
        'globe'         => '<circle cx="12" cy="12" r="10"/><path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20"/><path d="M2 12h20"/>',
        'activity'      => '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>',
        'layers'        => '<polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/>',
        'settings'      => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.604.852.997 1.51 1H21a2 2 0 0 1 0 4h-.09c-.658.003-1.25.396-1.51 1z"/>',
        'message'       => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'calendar'      => '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
        'megaphone'     => '<path d="m3 11 18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/>',
        'book'          => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
        'scale'         => '<path d="m16 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"/><path d="m2 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"/><path d="M7 21h10"/><path d="M12 3v18"/><path d="M3 7h2c2 0 5-1 7-2 2 1 5 2 7 2h2"/>',
        'log-out'       => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        'database'      => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/>',
        'award'         => '<circle cx="12" cy="8" r="6"/><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"/>',
        'alert'         => '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
        'inbox'         => '<polyline points="22 12 16 12 14 15 10 15 8 12 2 12"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/>',
        'graduation'    => '<path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/>',
        'fingerprint'   => '<path d="M12 10a2 2 0 0 0-2 2c0 1.02-.1 2.51-.26 4"/><path d="M14 13.12c0 2.38 0 6.38-1 8.88"/><path d="M17.29 21.02c.12-.6.43-2.3.5-3.02"/><path d="M2 12a10 10 0 0 1 18-6"/><path d="M2 16h.01"/><path d="M21.8 16c.2-2 .131-5.354 0-6"/><path d="M5 19.5C5.5 18 6 15 6 12a6 6 0 0 1 .34-2"/><path d="M8.65 22c.21-.66.45-1.32.57-2"/><path d="M9 6.8a6 6 0 0 1 9 5.2v2"/>',
        'code'          => '<polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/>',
        'external'      => '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/>',
        'sun'           => '<circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/>',
        'moon'          => '<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>',
        'menu'          => '<line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/>',
        'layout'        => '<rect x="3" y="3" width="18" height="18" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="9" y1="21" x2="9" y2="9"/>',
        'copy'          => '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
        'upload'        => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>',
    ];
    $d = $paths[$name] ?? $paths['shield'];
    $cls = $class !== '' ? ' class="uemp-icon ' . esc($class) . '"' : ' class="uemp-icon"';
    return '<svg' . $cls . ' width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
}

/**
 * Build a full absolute URL (scheme + host + BASE_URL + path) for email links.
 */
function absolute_url(string $path = '/'): string {
    $env_base = rtrim(uemp_env('APP_URL', ''), '/');
    if ($env_base !== '' && preg_match('#^https?://[a-zA-Z0-9.\-:]+(?:/[a-zA-Z0-9._\-/]*)?$#', $env_base)) {
        return $env_base . '/' . ltrim($path, '/');
    }
    $is_https = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
    $scheme = $is_https ? 'https' : 'http';
    $raw_host = (string)($_SERVER['HTTP_HOST'] ?? '127.0.0.1:8000');
    $host = preg_match('/^[a-zA-Z0-9.\-]+(?::[0-9]{1,5})?$/', $raw_host) ? $raw_host : '127.0.0.1:8000';
    $base = rtrim((string)BASE_URL, '/');
    return $scheme . '://' . $host . $base . '/' . ltrim($path, '/');
}

/**
 * Format a UTC database timestamp into the active university's timezone.
 */
function uemp_format_dt(?string $timestamp, string $format = 'M d, Y H:i', ?string $tz = null): string {
    if ($timestamp === null || trim($timestamp) === '') {
        return '—';
    }
    $targetTz = $tz ?: (string)($_SESSION['university_timezone'] ?? 'Asia/Dhaka');
    try {
        $zone = new DateTimeZone($targetTz);
    } catch (Throwable $e) {
        $zone = new DateTimeZone('Asia/Dhaka');
    }
    try {
        $dt = new DateTimeImmutable($timestamp, new DateTimeZone('UTC'));
        return $dt->setTimezone($zone)->format($format);
    } catch (Throwable $e) {
        return $timestamp;
    }
}

/**
 * Lightweight file-based cache for public academic catalog dropdowns.
 */
function uemp_catalog_cache_dir(): string {
    return __DIR__ . '/storage/cache/catalog';
}

function uemp_catalog_cache_get(string $key, int $ttl = 300): ?array {
    if (!preg_match('/^[a-z0-9_\-]+$/i', $key)) {
        return null;
    }
    $file = uemp_catalog_cache_dir() . '/' . $key . '.json';
    if (!is_file($file) || (time() - (int)@filemtime($file)) > $ttl) {
        return null;
    }
    $raw = @file_get_contents($file);
    if ($raw === false || $raw === '') {
        return null;
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
}

function uemp_catalog_cache_set(string $key, array $payload): void {
    if (!preg_match('/^[a-z0-9_\-]+$/i', $key)) {
        return;
    }
    $dir = uemp_catalog_cache_dir();
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    @file_put_contents($dir . '/' . $key . '.json', json_encode($payload), LOCK_EX);
}

function uemp_catalog_cache_clear(): void {
    $dir = uemp_catalog_cache_dir();
    if (!is_dir($dir)) {
        return;
    }
    foreach (glob($dir . '/*.json') ?: [] as $f) {
        @unlink($f);
    }
}
