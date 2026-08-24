<?php
/**
 * UEMP - PHP Built-in Server Router
 * Used by: php -S localhost:8000 router.php
 * Routes all requests through index.php (simulates .htaccess mod_rewrite)
 */

$uri = $_SERVER['REQUEST_URI'];
$path = parse_url($uri, PHP_URL_PATH);

// Serve existing physical files directly (CSS, JS, images, fonts, install.php)
if ($path !== '/' && $path !== '/index.php' && file_exists(__DIR__ . $path) && is_file(__DIR__ . $path)) {
    return false;
}

// Route everything else through the front controller (index.php)
// Strip leading slash and pass as 'url' query parameter
$clean_path = ltrim($path, '/');

// Set the url parameter for the front controller
$_GET['url'] = $clean_path;

// Include the front controller
require_once __DIR__ . '/index.php';
