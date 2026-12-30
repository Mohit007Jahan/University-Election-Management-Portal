<?php
/**
 * University Election Management Platform (UEMP)
 * Forgot Password Page (Split-Screen v2)
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$page_title = 'Recover Password';
$extra_css = ['auth'];
?>

<div class="auth-wrapper">
    <div class="auth-split">
        <aside class="auth-aside">
            <div>
                <div class="auth-aside-badge">Account Recovery</div>
                <h2 class="auth-aside-title">Secure OTP Password Reset</h2>
                <p class="auth-aside-copy">We send a single-use, 6-digit verification code that expires in 15 minutes and locks after 5 incorrect attempts.</p>
                <ul class="auth-trust-list">
                    <li class="auth-trust-item"><span class="auth-trust-icon">✓</span><span>Codes are cryptographically hashed in the database</span></li>
                    <li class="auth-trust-item"><span class="auth-trust-icon">✓</span><span>All active sessions are revoked after a password reset</span></li>
                    <li class="auth-trust-item"><span class="auth-trust-icon">✓</span><span>Zero user-enumeration leaks on reset requests</span></li>
                </ul>
            </div>
            <div class="auth-aside-footer">
                <span>UEMP Security</span>
                <span>UTC Rate-Limited</span>
            </div>
        </aside>

        <div class="auth-card in-split">
            <div class="auth-header">
                <h1 class="auth-title">Forgot Password?</h1>
                <p class="auth-subtitle">Enter your registered email to receive a 6-digit verification code</p>
            </div>

            <form action="<?= url('/auth/forgot_password_submit') ?>" method="POST" id="forgot-password-form">
                <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">

                <div class="form-group">
                    <label for="email" class="form-label">Email Address</label>
                    <input type="email" name="email" id="email" class="form-input" value="<?php echo esc(old('email')); ?>" placeholder="student@univ.edu" required autofocus autocomplete="email">
                </div>

                <button type="submit" class="btn btn-primary btn-block">Send 6-Digit Verification Code</button>
            </form>

            <div class="auth-footer-links">
                <a href="<?= url('/auth/login') ?>" class="auth-link">← Back to Sign In</a>
                <a href="<?= url('/auth/reset_password') ?>" class="auth-link">I have a code</a>
            </div>
        </div>
    </div>
</div>
