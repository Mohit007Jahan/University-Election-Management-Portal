<?php
/**
 * University Election Management Platform (UEMP)
 * User Login Page
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$page_title = 'Sign In';
$extra_css = ['auth'];

// Process error or success query alerts
$error_msg = '';
$success_msg = '';

if (isset($_GET['error'])) {
    switch ($_GET['error']) {
        case 'session_expired':
            $error_msg = 'Your session has expired due to inactivity. Please log in again.';
            break;
        case 'session_compromised':
            $error_msg = 'Security warning: Session signature mismatch detected. Access terminated.';
            break;
        case 'invalid_credentials':
            $error_msg = 'Invalid Student ID/Email or Password. Please try again.';
            break;
        case 'account_suspended':
            $error_msg = 'Your account has been suspended. Please contact the Election Commissioner.';
            break;
        case 'account_rejected':
            $error_msg = 'Your registration was rejected. Please re-register or contact support.';
            break;
        case 'account_pending':
            $error_msg = 'Your registration is pending administrator review and verification.';
            break;
        default:
            $error_msg = 'An error occurred. Please try again.';
    }
}

if (isset($_GET['success'])) {
    switch ($_GET['success']) {
        case 'registered':
            $success_msg = 'Registration successful! Your account is pending review.';
            break;
        case 'password_reset_sent':
            $token_param = $_GET['reset_token'] ?? '';
            if (!empty($token_param)) {
                $reset_url = url('/auth/reset_password?token=' . urlencode($token_param));
                $success_msg = 'Password recovery link generated! <a href="' . esc($reset_url) . '" style="color: #60a5fa; font-weight: bold; text-decoration: underline; margin-left: 4px;">Click here to reset your password →</a>';
            } else {
                $success_msg = 'Password recovery instructions have been generated for your account.';
            }
            break;
        case 'password_reset':
            $success_msg = 'Your password has been successfully reset. Log in with your new password.';
            break;
        case 'logged_out':
            $success_msg = 'You have successfully logged out.';
            break;
    }
}
?>

<div class="auth-wrapper">
    <div class="auth-card" id="auth-card-element">
        <div class="auth-header">
            <h1 class="auth-title">Welcome Back</h1>
            <p class="auth-subtitle" id="login-subtitle">Sign in to access your election portal</p>
        </div>

        <!-- Portal Navigation Tabs -->
        <div class="portal-tabs" style="display: flex; border-bottom: 2px solid var(--border-color); margin-bottom: 28px; gap: 8px;">
            <button type="button" class="portal-tab active" id="tab-student" style="flex: 1; padding: 12px; background: none; border: none; font-family: var(--font-heading); font-size: 13px; font-weight: 700; color: rgb(var(--color-secondary-rgb)); border-bottom: 2px solid rgb(var(--color-secondary-rgb)); margin-bottom: -2px; cursor: pointer; transition: all 0.2s; outline: none;">🎓 Student Voter</button>
            <button type="button" class="portal-tab" id="tab-admin" style="flex: 1; padding: 12px; background: none; border: none; font-family: var(--font-heading); font-size: 13px; font-weight: 700; color: var(--text-muted); border-bottom: 2px solid transparent; margin-bottom: -2px; cursor: pointer; transition: all 0.2s; outline: none;">🔑 Staff Admin</button>
        </div>

        <!-- System Alerts -->
        <?php if (!empty($error_msg)): ?>
            <div class="auth-status status-error">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="12" y1="8" x2="12" y2="12"></line>
                    <line x1="12" y1="16" x2="12.01" y2="16"></line>
                </svg>
                <span><?php echo esc($error_msg); ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($success_msg)): ?>
            <div class="auth-status status-success">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                    <polyline points="22 4 12 14.01 9 11.01"></polyline>
                </svg>
                <span><?php echo $success_msg; ?></span>
            </div>
        <?php endif; ?>

        <form action="<?= url('/auth/login_submit') ?>" method="POST" id="login-form">
            <!-- CSRF Token Input -->
            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">

            <div class="form-group">
                <label for="identifier" class="form-label" id="label-identifier">Student ID or Email</label>
                <input type="text" name="identifier" id="identifier" class="form-input" placeholder="e.g. CSE-2201 or student@univ.edu" required autofocus autocomplete="username">
            </div>

            <div class="form-group">
                <div class="form-label-row" style="display: flex; justify-content: space-between; align-items: center;">
                    <label for="password" class="form-label">Password</label>
                </div>
                <div class="password-input-container">
                    <input type="password" name="password" id="password" class="form-input" placeholder="••••••••" required autocomplete="current-password">
                    <button type="button" class="btn-toggle-password" onclick="togglePasswordVisibility(this)" title="Show password">👁️</button>
                </div>
            </div>

            <button type="submit" class="btn btn-primary btn-block" id="login-btn">Sign In</button>
        </form>

        <div class="auth-footer-links">
            <a href="<?= url('/auth/forgot_password') ?>" class="auth-link">Forgot password?</a>
            <span id="register-footer-text" style="color: var(--text-muted);">New student? <a href="<?= url('/auth/register') ?>" class="auth-link">Register</a></span>
        </div>
    </div>
</div>

<script>
window.runWhenReady(() => {
    const tabStudent = document.getElementById('tab-student');
    const tabAdmin = document.getElementById('tab-admin');
    const labelIdentifier = document.getElementById('label-identifier');
    const inputIdentifier = document.getElementById('identifier');
    const loginSubtitle = document.getElementById('login-subtitle');
    const loginBtn = document.getElementById('login-btn');
    const registerFooterText = document.getElementById('register-footer-text');
    const authCard = document.getElementById('auth-card-element');

    // Parse URL to check pre-selected portal query
    const urlParams = new URLSearchParams(window.location.search);
    const portal = urlParams.get('portal');
    
    if (portal === 'admin') {
        setPortalMode('admin');
    } else {
        setPortalMode('student');
    }

    tabStudent.addEventListener('click', () => setPortalMode('student'));
    tabAdmin.addEventListener('click', () => setPortalMode('admin'));

    function setPortalMode(mode) {
        if (mode === 'admin') {
            // Update active states
            tabStudent.classList.remove('active');
            tabStudent.style.color = 'var(--text-muted)';
            tabStudent.style.borderBottomColor = 'transparent';

            tabAdmin.classList.add('active');
            tabAdmin.style.color = 'rgb(var(--color-accent-rgb))';
            tabAdmin.style.borderBottomColor = 'rgb(var(--color-accent-rgb))';

            // Change UI text
            loginSubtitle.innerText = 'Sign in to access the Administration portal';
            labelIdentifier.innerText = 'Administrator Email Address';
            inputIdentifier.placeholder = 'e.g. admin@univ.edu';
            inputIdentifier.type = 'email';
            
            // Adjust card color cues
            authCard.style.borderTopColor = 'rgb(var(--color-accent-rgb))';
            loginBtn.style.background = 'linear-gradient(135deg, rgb(var(--color-accent-rgb)), #d97706)';
            loginBtn.style.boxShadow = '0 4px 12px rgba(var(--color-accent-rgb), 0.2)';

            // Hide registration footer since admins are seeded
            registerFooterText.style.display = 'none';
        } else {
            // Update active states
            tabAdmin.classList.remove('active');
            tabAdmin.style.color = 'var(--text-muted)';
            tabAdmin.style.borderBottomColor = 'transparent';

            tabStudent.classList.add('active');
            tabStudent.style.color = 'rgb(var(--color-secondary-rgb))';
            tabStudent.style.borderBottomColor = 'rgb(var(--color-secondary-rgb))';

            // Change UI text
            loginSubtitle.innerText = 'Sign in to access your student voter portal';
            labelIdentifier.innerText = 'Student ID or Email';
            inputIdentifier.placeholder = 'e.g. CSE-2201 or student@univ.edu';
            inputIdentifier.type = 'text';

            // Adjust card color cues
            authCard.style.borderTopColor = '';
            loginBtn.style.background = '';
            loginBtn.style.boxShadow = '';

            // Show registration footer
            registerFooterText.style.display = 'inline';
        }
    }
});
</script>
