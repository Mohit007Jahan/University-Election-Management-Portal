<?php
/**
 * University Election Management Platform (UEMP)
 * Two-Factor Authentication (TOTP) Login Challenge
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$page_title = 'Two-Factor Verification';
$extra_css = ['auth'];

$error_msg = '';
switch ($_GET['error'] ?? '') {
    case 'invalid_code':        $error_msg = 'Invalid 6-digit authenticator code or recovery code. Please try again.'; break;
    case 'service_unavailable': $error_msg = 'Verification service is temporarily unavailable.'; break;
    case 'invalid_request':     $error_msg = 'Invalid or expired security request.'; break;
}
?>

<div class="auth-wrapper">
    <div class="auth-split">
        <aside class="auth-aside">
            <div>
                <div class="auth-aside-badge">Enhanced Security</div>
                <h2 class="auth-aside-title">Two-Factor Verification</h2>
                <p class="auth-aside-copy">Your account is protected with RFC 6238 TOTP two-factor authentication. Confirm your identity to open your session.</p>
                <ul class="auth-trust-list">
                    <li class="auth-trust-item"><span class="auth-trust-icon">1</span><span>Open your authenticator app and read the 6-digit code</span></li>
                    <li class="auth-trust-item"><span class="auth-trust-icon">2</span><span>Lost your device? Enter a single-use recovery code</span></li>
                    <li class="auth-trust-item"><span class="auth-trust-icon">3</span><span>Challenge expires automatically after 5 minutes</span></li>
                </ul>
            </div>
            <div class="auth-aside-footer">
                <span>Protected by UEMP</span>
                <a href="<?= url('/auth/login') ?>" class="auth-link" style="font-size: 12px;">Back to Sign In →</a>
            </div>
        </aside>

        <div class="auth-card in-split">
            <div class="auth-header">
                <h1 class="auth-title">Verify Your Identity</h1>
                <p class="auth-subtitle">Enter the 6-digit code from your authenticator app or a recovery code</p>
            </div>

            <?php if ($error_msg !== ''): ?>
                <div class="auth-status status-error"><span>!</span><span><?= esc($error_msg) ?></span></div>
            <?php endif; ?>

            <form action="<?= url('/auth/mfa_verify_submit') ?>" method="POST" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= esc($csrf_token) ?>">
                <div class="form-group">
                    <label for="mfa_code" class="form-label">Authenticator or Recovery Code</label>
                    <input type="text" name="mfa_code" id="mfa_code" class="form-input tabular-nums"
                           placeholder="123456 or A1B2C3D4E5" maxlength="16"
                           autocomplete="one-time-code" required autofocus
                           style="text-align:center; font-size:18px; letter-spacing:0.14em; font-weight:600;">
                </div>
                <button type="submit" class="btn btn-primary btn-block" style="margin-top:8px;">Verify &amp; Continue</button>
            </form>

            <div class="auth-footer-links" style="justify-content:center;">
                <a href="<?= url('/auth/login') ?>" class="auth-link">Cancel and return to Sign In</a>
            </div>
        </div>
    </div>
</div>
