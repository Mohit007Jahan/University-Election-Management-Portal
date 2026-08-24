<?php
/**
 * University Election Management Platform (UEMP)
 * Application Configuration Settings
 */

// Prevent direct access
if (!defined('UEMP_ALLOWED')) {
    define('UEMP_ALLOWED', true);
}

// Error reporting configuration
define('UEMP_DEBUG', true);
if (UEMP_DEBUG) {
    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', 0);
    ini_set('display_startup_errors', 0);
    error_reporting(0);
}

// Database configuration constants (PostgreSQL / Supabase Session Pooler)
define('DB_HOST', 'aws-1-ap-northeast-2.pooler.supabase.com');  // Supabase Session Pooler Host
define('DB_PORT', '5432');                                      // PostgreSQL standard port
define('DB_USER', 'postgres.uijdesauhrzezombzlvr');             // Pooler user (postgres.project-ref)
define('DB_PASS', 'gB+nk5K6m7*At#$');                           // Supabase database password
define('DB_NAME', 'postgres');                                  // Supabase default database name
define('DB_SSLMODE', 'require');                                // Supabase requires SSL encryption

// Base URL - change this if hosting under a subfolder (e.g., '/uemp' for XAMPP)
define('BASE_URL', '');

// System Directories
define('ROOT_DIR', dirname(__DIR__));
define('UPLOAD_DIR', ROOT_DIR . '/Public/uploads');
define('UPLOAD_URL', BASE_URL . '/Public/uploads');

// Session & Security Settings
define('SESSION_LIFETIME', 900); // 15 minutes of inactivity (in seconds)
define('HASH_ALGORITHM', PASSWORD_BCRYPT);
define('HASH_COST', 12);

// Timezone configuration
date_default_timezone_set('Asia/Dhaka');
