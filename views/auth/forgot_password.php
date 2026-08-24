<?php
/**
 * University Election Management Platform (UEMP)
 * Forgot Password Page
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$page_title = 'Recover Password';
$extra_css = ['auth'];
?>

<div class="auth-wrapper">
    <div class="auth-card">
        <div class="auth-header">
            <h1 class="auth-title">Forgot Password?</h1>
            <p class="auth-subtitle">Enter your registered email address to receive a 6-digit verification code</p>
        </div>

        <form action="<?= url('/auth/forgot_password_submit') ?>" method="POST" id="forgot-password-form">
            <!-- CSRF Token Input -->
            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">

            <div class="form-group">
                <label for="email" class="form-label">Email Address</label>
                <input type="email" name="email" id="email" class="form-input" placeholder="student@univ.edu" required autofocus>
            </div>

            <button type="submit" class="btn btn-primary btn-block">Send 6-Digit Verification Code</button>
        </form>

        <div class="auth-footer-links" style="justify-content: center; gap: 6px;">
            <span style="color: var(--text-muted);">Already have a code? <a href="<?= url('/auth/reset_password') ?>" class="auth-link">Enter Code & Reset Password</a></span>
        </div>
    </div>
</div>
