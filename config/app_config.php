<?php
/**
 * University Election Management Platform (UEMP)
 * Application Configuration Settings (Environment-Driven)
 */

// Prevent direct access
if (!defined('UEMP_ALLOWED')) {
    http_response_code(403);
    exit('No direct script access allowed');
}

// System Directories (defined early so .env and logs can resolve)
define('ROOT_DIR', dirname(__DIR__));
define('STORAGE_DIR', ROOT_DIR . '/storage');
define('LOG_DIR', STORAGE_DIR . '/logs');

/**
 * Lightweight, zero-dependency .env file loader.
 * Real OS environment variables take precedence over .env entries.
 */
if (!function_exists('uemp_load_env')) {
    function uemp_load_env(string $env_path): void {
        if (!is_file($env_path) || !is_readable($env_path)) {
            return;
        }
        $lines = file($env_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || $trimmed[0] === '#') {
                continue;
            }
            $eq_pos = strpos($trimmed, '=');
            if ($eq_pos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $eq_pos));
            if ($key === '' || !preg_match('/^[A-Z0-9_]+$/i', $key)) {
                continue;
            }
            $raw = trim(substr($trimmed, $eq_pos + 1));
            $len = strlen($raw);
            if ($len >= 2 && $raw[0] === "'" && $raw[$len - 1] === "'") {
                $val = str_replace("'\\''", "'", substr($raw, 1, -1));
            } elseif ($len >= 2 && $raw[0] === '"' && $raw[$len - 1] === '"') {
                $val = str_replace(['\\"', '\\\\', '\\$'], ['"', '\\', '$'], substr($raw, 1, -1));
            } else {
                $comment_pos = strpos($raw, ' #');
                if ($comment_pos !== false) {
                    $raw = trim(substr($raw, 0, $comment_pos));
                }
                $val = $raw;
            }

            if (getenv($key) === false && !array_key_exists($key, $_ENV)) {
                putenv($key . '=' . $val);
                $_ENV[$key] = $val;
            }
        }
    }
}

if (!function_exists('uemp_env')) {
    function uemp_env(string $key, string $default = ''): string {
        $val = $_ENV[$key] ?? getenv($key);
        if ($val === false || $val === null) {
            return $default;
        }
        return (string)$val;
    }
}

uemp_load_env(ROOT_DIR . '/.env');

// Environment & error reporting configuration
define('APP_ENV', uemp_env('APP_ENV', 'production'));
$debug_flag = filter_var(uemp_env('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN);
define('UEMP_DEBUG', $debug_flag);

if (!is_dir(LOG_DIR)) {
    @mkdir(LOG_DIR, 0750, true);
}
ini_set('log_errors', '1');
if (is_dir(LOG_DIR) && is_writable(LOG_DIR)) {
    ini_set('error_log', LOG_DIR . '/php_errors.log');
}

if (UEMP_DEBUG) {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    error_reporting(E_ALL);
}

// Application Key (for HMAC / cryptographic operations)
define('APP_KEY', uemp_env('APP_KEY', ''));

// Database configuration constants (explicit driver: pgsql or sqlite)
define('DB_DRIVER', strtolower(uemp_env('DB_DRIVER', 'pgsql')));
define('DB_HOST', uemp_env('DB_HOST', 'localhost'));
define('DB_PORT', uemp_env('DB_PORT', '5432'));
define('DB_USER', uemp_env('DB_USER', ''));
define('DB_PASS', uemp_env('DB_PASS', ''));
define('DB_NAME', uemp_env('DB_NAME', 'postgres'));
define('DB_SSLMODE', uemp_env('DB_SSLMODE', 'require'));
define('DB_SSLROOTCERT', uemp_env('DB_SSLROOTCERT', ''));
define('DB_TIMEOUT', max(1, (int)uemp_env('DB_TIMEOUT', '5')));

// Base URL - set in .env if hosting under a subfolder (e.g., '/uemp')
define('BASE_URL', rtrim(uemp_env('BASE_URL', ''), '/'));

// Uploads directory constants
define('UPLOAD_DIR', ROOT_DIR . '/Public/uploads');
define('UPLOAD_URL', BASE_URL . '/Public/uploads');

// Session & Security Settings
define('TRUSTED_PROXIES', uemp_env('TRUSTED_PROXIES', ''));
define('SESSION_LIFETIME', max(60, (int)uemp_env('SESSION_LIFETIME', '900')));
define('HASH_ALGORITHM', PASSWORD_BCRYPT);
define('HASH_COST', max(10, min(14, (int)uemp_env('HASH_COST', '12'))));

// Timezone configuration
date_default_timezone_set(uemp_env('APP_TIMEZONE', 'Asia/Dhaka'));
