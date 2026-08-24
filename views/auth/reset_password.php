<?php
/**
 * University Election Management Platform (UEMP)
 * Reset Password Page with 6-Digit Verification Code
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$page_title = 'Reset Password';
$extra_css = ['auth'];

$email_param = $_GET['email'] ?? ($_SESSION['debug_reset_email'] ?? '');
$code_param = $_GET['code'] ?? ($_SESSION['debug_reset_otp'] ?? '');

$error_code = $_GET['error'] ?? '';
$error_msg = '';

if ($error_code) {
    switch ($error_code) {
        case 'missing_fields': $error_msg = 'Please fill in all required fields.'; break;
        case 'password_mismatch': $error_msg = 'New password and confirm password do not match.'; break;
        case 'weak_password': $error_msg = 'Password must be at least 8 characters and contain uppercase, lowercase, numbers, and special symbols.'; break;
        case 'invalid_code': $error_msg = 'Invalid or expired 6-digit verification code.'; break;
        case 'user_not_found': $error_msg = 'No user account found matching this email address.'; break;
        default: $error_msg = 'An error occurred. Please try again.';
    }
}

$success_code = $_GET['success'] ?? '';
$success_msg = '';
if (in_array($success_code, ['code_sent', 'otp_sent'])) {
    $success_msg = 'A 6-digit verification code has been dispatched to your email address! Please check your inbox.';
}
?>

<div class="auth-wrapper">
    <div class="auth-card">
        <div class="auth-header">
            <h1 class="auth-title">Reset Password</h1>
            <p class="auth-subtitle">Enter your 6-digit verification code and new password</p>
        </div>

        <?php if (!empty($success_msg)): ?>
            <div class="auth-status status-success" style="margin-bottom: 20px;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                    <polyline points="22 4 12 14.01 9 11.01"></polyline>
                </svg>
                <span><?php echo esc($success_msg); ?></span>
            </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['debug_reset_otp']) && !empty($_SESSION['debug_reset_otp'])): ?>
            <div style="background: rgba(96, 165, 250, 0.12); border: 1px dashed rgba(96, 165, 250, 0.4); border-radius: 8px; padding: 12px 16px; margin-bottom: 20px; font-size: 13px; color: #93c5fd;">
                🔑 <strong>Local Dev Notice:</strong> Your 6-Digit Verification Code is <span style="font-family: monospace; font-weight: 800; font-size: 16px; letter-spacing: 2px; color: #38bdf8; background: rgba(0,0,0,0.3); padding: 2px 8px; border-radius: 4px;"><?php echo esc($_SESSION['debug_reset_otp']); ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($error_msg)): ?>
            <div class="auth-status status-error" style="margin-bottom: 20px;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="12" y1="8" x2="12" y2="12"></line>
                    <line x1="12" y1="16" x2="12.01" y2="16"></line>
                </svg>
                <span><?php echo esc($error_msg); ?></span>
            </div>
        <?php endif; ?>

        <form action="<?= url('/auth/reset_password_submit') ?>" method="POST" id="reset-password-form">
            <!-- CSRF Token Input -->
            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">

            <div class="form-group">
                <label for="email" class="form-label">Registered Email Address</label>
                <input type="email" name="email" id="email" class="form-input" placeholder="student@univ.edu" required value="<?php echo esc($email_param); ?>">
            </div>

            <div class="form-group">
                <label for="verification_code" class="form-label">6-Digit Verification Code (Sent via Email)</label>
                <input type="text" name="verification_code" id="verification_code" class="form-input" placeholder="e.g. 849201" maxlength="6" pattern="[0-9]{6}" required value="<?php echo esc($code_param); ?>" style="letter-spacing: 3px; font-weight: 700; font-family: monospace; font-size: 16px;">
            </div>

            <div class="form-group">
                <label for="password" class="form-label">New Password</label>
                <div class="password-input-container">
                    <input type="password" name="password" id="password" class="form-input" placeholder="••••••••" required>
                    <button type="button" class="btn-toggle-password" onclick="togglePasswordVisibility(this)" title="Show password">👁️</button>
                </div>
            </div>

            <div class="form-group">
                <label for="password_confirm" class="form-label">Confirm New Password</label>
                <div class="password-input-container">
                    <input type="password" name="password_confirm" id="password_confirm" class="form-input" placeholder="••••••••" required>
                    <button type="button" class="btn-toggle-password" onclick="togglePasswordVisibility(this)" title="Show password">👁️</button>
                </div>
            </div>

            <button type="submit" class="btn btn-primary btn-block">Verify Code & Update Password</button>
        </form>

        <div class="auth-footer-links" style="justify-content: center; gap: 6px; margin-top: 20px;">
            <span style="color: var(--text-muted);">Need a new code? <a href="<?= url('/auth/forgot_password') ?>" class="auth-link">Request Verification Code</a></span>
        </div>
    </div>
</div>
