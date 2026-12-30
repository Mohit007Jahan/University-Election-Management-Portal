<?php
/**
 * University Election Management Platform (UEMP)
 * Reset Password Page (Split-Screen v2)
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$page_title = 'Reset Password';
$extra_css = ['auth'];

$email_param = $_GET['email'] ?? old('email');
$error_code = $_GET['error'] ?? '';
$error_msg = '';

if ($error_code) {
    switch ($error_code) {
        case 'missing_fields': $error_msg = 'Please fill in all required fields with a valid 6-digit code.'; break;
        case 'password_mismatch': $error_msg = 'New password and confirm password do not match.'; break;
        case 'weak_password': $error_msg = 'Password must be 8-72 characters and include uppercase, lowercase, a number, and a symbol.'; break;
        case 'invalid_code': $error_msg = 'Invalid or expired 6-digit verification code.'; break;
        case 'code_locked': $error_msg = 'Too many incorrect attempts. Please request a new verification code.'; break;
        case 'too_many_attempts': $error_msg = 'Too many verification attempts. Please wait 15 minutes and try again.'; break;
        default: $error_msg = 'An error occurred. Please try again.';
    }
}

$success_code = $_GET['success'] ?? '';
$success_msg = in_array($success_code, ['code_sent', 'otp_sent'], true)
    ? 'If an account matches that email, a 6-digit verification code has been dispatched. It expires in 15 minutes.'
    : '';
?>

<div class="auth-wrapper">
    <div class="auth-split">
        <aside class="auth-aside">
            <div>
                <div class="auth-aside-badge">Step 2 of 2</div>
                <h2 class="auth-aside-title">Set a Strong New Password</h2>
                <p class="auth-aside-copy">Enter the 6-digit code from your email and choose a unique password you do not use elsewhere.</p>
                <ul class="auth-trust-list">
                    <li class="auth-trust-item"><span class="auth-trust-icon">✓</span><span>8–72 characters with upper, lower, number &amp; symbol</span></li>
                    <li class="auth-trust-item"><span class="auth-trust-icon">✓</span><span>Existing devices will be signed out immediately</span></li>
                </ul>
            </div>
            <div class="auth-aside-footer">
                <span>UEMP Recovery</span>
                <span>15m Code Expiry</span>
            </div>
        </aside>

        <div class="auth-card in-split">
            <div class="auth-header">
                <h1 class="auth-title">Reset Password</h1>
                <p class="auth-subtitle">Enter your 6-digit verification code and new password</p>
            </div>

            <?php if ($success_msg !== ''): ?>
                <div class="auth-status status-success"><span>✓</span><span><?php echo esc($success_msg); ?></span></div>
            <?php endif; ?>
            <?php if ($error_msg !== ''): ?>
                <div class="auth-status status-error"><span>!</span><span><?php echo esc($error_msg); ?></span></div>
            <?php endif; ?>

            <form action="<?= url('/auth/reset_password_submit') ?>" method="POST" id="reset-password-form">
                <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">

                <div class="form-group">
                    <label for="email" class="form-label">Registered Email Address</label>
                    <input type="email" name="email" id="email" class="form-input" placeholder="student@univ.edu" required value="<?php echo esc($email_param); ?>">
                </div>

                <div class="form-group">
                    <label for="verification_code" class="form-label">6-Digit Verification Code</label>
                    <input type="text" name="verification_code" id="verification_code" class="form-input tabular-nums" placeholder="000000" maxlength="6" pattern="[0-9]{6}" required autocomplete="one-time-code" style="letter-spacing: 6px; font-weight: 700; font-family: monospace; font-size: 18px; text-align: center;">
                </div>

                <div class="form-group">
                    <label for="password" class="form-label">New Password</label>
                    <div class="password-input-container">
                        <input type="password" name="password" id="password" class="form-input" placeholder="••••••••" required autocomplete="new-password">
                        <button type="button" class="btn-toggle-password" onclick="togglePasswordVisibility(this)" title="Show password">Show</button>
                    </div>
                    <div class="pw-strength-wrap">
                        <div class="pw-strength-bar"><div class="pw-strength-fill" id="pw-fill"></div></div>
                        <div class="pw-strength-label"><span id="pw-text">Min 8 chars, upper, lower, number, symbol</span><span id="pw-score"></span></div>
                    </div>
                </div>

                <div class="form-group">
                    <label for="password_confirm" class="form-label">Confirm New Password</label>
                    <div class="password-input-container">
                        <input type="password" name="password_confirm" id="password_confirm" class="form-input" placeholder="••••••••" required autocomplete="new-password">
                        <button type="button" class="btn-toggle-password" onclick="togglePasswordVisibility(this)" title="Show password">Show</button>
                    </div>
                    <small id="pw-match-hint" style="display: none; font-size: 11.5px; margin-top: 4px;"></small>
                </div>

                <button type="submit" class="btn btn-primary btn-block">Verify Code &amp; Update Password</button>
            </form>

            <div class="auth-footer-links">
                <a href="<?= url('/auth/login') ?>" class="auth-link">← Sign In</a>
                <a href="<?= url('/auth/forgot_password') ?>" class="auth-link">Request New Code</a>
            </div>
        </div>
    </div>
</div>

<script>
window.runWhenReady(() => {
    const pw = document.getElementById('password');
    const pw2 = document.getElementById('password_confirm');
    const fill = document.getElementById('pw-fill');
    const scoreEl = document.getElementById('pw-score');
    const matchHint = document.getElementById('pw-match-hint');
    if (pw && fill) {
        pw.addEventListener('input', () => {
            const v = pw.value;
            let s = 0;
            if (v.length >= 8) s++;
            if (/[A-Z]/.test(v) && /[a-z]/.test(v)) s++;
            if (/[0-9]/.test(v)) s++;
            if (/[^A-Za-z0-9\s]/.test(v)) s++;
            const colors = ['#EF4444', '#F59E0B', '#3B82F6', '#10B981'];
            const labels = ['Weak', 'Fair', 'Good', 'Strong'];
            fill.style.width = (s * 25) + '%';
            fill.style.background = v ? colors[Math.max(0, s - 1)] : 'transparent';
            scoreEl.textContent = v ? labels[Math.max(0, s - 1)] : '';
        });
    }
    if (pw && pw2 && matchHint) {
        const chk = () => {
            if (!pw2.value) { matchHint.style.display = 'none'; return; }
            matchHint.style.display = 'block';
            const ok = pw.value === pw2.value;
            matchHint.style.color = ok ? '#10B981' : '#EF4444';
            matchHint.textContent = ok ? '✓ Passwords match' : 'Passwords do not match';
        };
        pw.addEventListener('input', chk);
        pw2.addEventListener('input', chk);
    }
});
</script>
