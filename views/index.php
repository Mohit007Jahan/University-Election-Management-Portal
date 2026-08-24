<?php
/**
 * University Election Management Platform (UEMP)
 * Views Router & Template Coordinator
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

// Extract view path from URL query parameter
$url = $_GET['url'] ?? '';
$url = filter_var(trim($url, '/'), FILTER_SANITIZE_URL);
$segments = !empty($url) ? explode('/', $url) : [];

// If the first segment is a university slug, strip it for view matching
$reserved_folders = ['auth', 'admin', 'user', 'superadmin', 'commissioner'];
if (count($segments) > 0 && !in_array($segments[0], $reserved_folders)) {
    array_shift($segments); // Remove university slug
}

// Determine default folder and page
$folder = count($segments) > 0 ? $segments[0] : 'auth';
$page   = count($segments) > 1 ? $segments[1] : 'login';

// Map specific requests
if ($folder === 'auth' && !in_array($page, ['login', 'register', 'forgot_password', 'reset_password'])) {
    $page = 'login';
}
if ($folder === 'admin' && !in_array($page, ['dashboard', 'user_management', 'election_management', 'sessions', 'analytics', 'announcements', 'audit_logs', 'backups'])) {
    $page = 'dashboard';
}
if ($folder === 'user' && !in_array($page, ['voting_booth', 'profile', 'candidates', 'campaign_edit', 'apply_candidate'])) {
    $page = 'profile';
}
if ($folder === 'superadmin' && !in_array($page, ['universities', 'commissioners', 'settings', 'analytics', 'monitoring'])) {
    $page = 'universities';
}
if ($folder === 'commissioner' && !in_array($page, ['dashboard'])) {
    $page = 'dashboard';
}

// Build final view absolute file path
$view_file = __DIR__ . '/' . $folder . '/' . $page . '.php';

if (file_exists($view_file)) {
    // Inject headers, include the actual view, then inject footers
    require_once __DIR__ . '/templates/header.php';
    require_once $view_file;
    require_once __DIR__ . '/templates/footer.php';
    exit;
}

// 404 error if template file is missing
http_response_code(404);
require_once __DIR__ . '/templates/header.php';
?>
<div class="error-container" style="max-width: 600px; margin: 80px auto; padding: 40px; text-align: center; background: rgba(255,255,255,0.05); border-radius: 12px; backdrop-filter: blur(10px);">
    <h1 style="font-size: 72px; margin: 0; color: #EF4444;">404</h1>
    <h2 style="font-size: 24px; margin-top: 10px;">Page Not Found</h2>
    <p style="color: #9CA3AF; margin: 20px 0 30px 0;">The page you are looking for does not exist or has been moved.</p>
    <a href="/auth/login" style="display: inline-block; padding: 12px 24px; background: #2563EB; color: white; text-decoration: none; border-radius: 6px; font-weight: 600; transition: background 0.2s;">Return to Safety</a>
</div>
<?php
require_once __DIR__ . '/templates/footer.php';
exit;
?>
