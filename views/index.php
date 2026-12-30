<?php
/**
 * University Election Management Platform (UEMP)
 * Hardened Views Fallback (auth-gated, strict allowlist — no direct admin bypass)
 */

if (!defined('UEMP_ALLOWED')) {
    http_response_code(403);
    exit('No direct script access allowed');
}

// Always return 404 directly; direct unauthenticated view dispatching is disabled.
http_response_code(404);
$page_title = '404 Not Found';
require_once __DIR__ . '/templates/header.php';
?>
<div class="error-container" style="max-width: 600px; margin: 80px auto; padding: 40px; text-align: center; background: rgba(255,255,255,0.05); border-radius: 12px; backdrop-filter: blur(10px);">
    <h1 style="font-size: 72px; margin: 0; color: #EF4444;">404</h1>
    <h2 style="font-size: 24px; margin-top: 10px;">Page Not Found</h2>
    <p style="color: #9CA3AF; margin: 20px 0 30px 0;">The page you are looking for does not exist or has been moved.</p>
    <a href="<?= url('/auth/login') ?>" style="display: inline-block; padding: 12px 24px; background: #2563EB; color: white; text-decoration: none; border-radius: 6px; font-weight: 600;">Return to Safety</a>
</div>
<?php
require_once __DIR__ . '/templates/footer.php';
exit;
