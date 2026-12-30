<?php
/**
 * UEMP - PHP Built-in Server Router
 * Used by: php -S 127.0.0.1:8000 router.php
 * Enforces an explicit allowlist of public static assets (simulates hardened .htaccess)
 * and routes all other requests through index.php.
 */

$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($uri, PHP_URL_PATH) ?: '/';
$decoded_path = rawurldecode($path);

// Reject null bytes or traversal attempts immediately
if (strpos($decoded_path, "\0") !== false || strpos($decoded_path, '..') !== false) {
    http_response_code(403);
    exit('403 Forbidden');
}

// Serve RFC 9116 security.txt explicitly before dotfile blocking
if ($decoded_path === '/.well-known/security.txt') {
    $sec_txt = __DIR__ . '/Public/.well-known/security.txt';
    if (is_file($sec_txt)) {
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        readfile($sec_txt);
        exit;
    }
}

// Serve favicon cleanly to prevent browser 404 console errors
if ($decoded_path === '/favicon.ico' && !is_file(__DIR__ . '/favicon.ico')) {
    $fav = __DIR__ . '/assets/images/logo.png';
    if (is_file($fav)) {
        header('Content-Type: image/png');
        header('Cache-Control: public, max-age=86400');
        readfile($fav);
        exit;
    }
}

// Block dotfiles and sensitive internal paths explicitly
$blocked_pattern = '#^/(?:\.|config|controllers|models|middleware|services|views|tests|storage|Logo)(?:/|$)|(?:\.(?:env|sql|sqlite|sqlite3|db|log|bak|lock|ini|sh|py|md)$)|^/(?:credentials\.txt|Update\.txt|debug_.*\.txt|LICENSE|composer\.(?:json|lock))$#i';
if (preg_match($blocked_pattern, $decoded_path)) {
    http_response_code(403);
    exit('403 Forbidden');
}

// Allowlist of public static files/prefixes served directly by the built-in server
$exact_public_files = [
    '/sw.js',
    '/favicon.ico',
    '/Public/manifest.json',
    '/Public/offline.html',
    '/install.php',
];

$public_prefixes = [
    '/assets/',
    '/Public/uploads/',
];

$is_allowed_static = in_array($decoded_path, $exact_public_files, true);
if (!$is_allowed_static) {
    foreach ($public_prefixes as $prefix) {
        if (strpos($decoded_path, $prefix) === 0) {
            $is_allowed_static = true;
            break;
        }
    }
}

if ($is_allowed_static) {
    // Always block script/executable extensions inside uploads/ (even if absent)
    if (strpos($decoded_path, '/Public/uploads/') === 0 && preg_match('/\.(php\d?|phtml|phps|cgi|pl|sh|exe|bat|cmd|msi)$/i', $decoded_path)) {
        http_response_code(403);
        exit('403 Forbidden');
    }

    $root = realpath(__DIR__);
    $full = realpath(__DIR__ . $decoded_path);

    // Prevent serving files outside the repository
    if ($full !== false && $root !== false && strpos($full, $root) === 0 && is_file($full)) {
        return false;
    }
}

// Route everything else through the front controller (index.php)
$_GET['url'] = ltrim($decoded_path, '/');
require_once __DIR__ . '/index.php';
