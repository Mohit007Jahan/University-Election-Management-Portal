<?php
/**
 * University Election Management Platform (UEMP)
 * Sign In Page (Split-Screen Institutional v2)
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$page_title = 'Sign In';
$extra_css = ['auth'];

$error_msg = '';
$success_msg = '';

if (isset($_GET['error'])) {
    switch ($_GET['error']) {
        case 'auth_required':        $error_msg = 'Please sign in to access that page.'; break;
        case 'session_expired':      $error_msg = 'Your session expired due to inactivity. Please sign in again.'; break;
        case 'session_compromised':  $error_msg = 'Security warning: session signature mismatch detected. Please sign in again.'; break;
        case 'invalid_credentials':  $error_msg = 'Invalid Student ID/Email or Password. Please try again.'; break;
        case 'account_suspended':    $error_msg = 'Your account has been suspended. Please contact your Election Commissioner.'; break;
        case 'account_rejected':     $error_msg = 'Your registration was rejected. Please contact support for details.'; break;
        case 'account_pending':      $error_msg = 'Your registration is pending administrator review and verification.'; break;
        case 'university_suspended': $error_msg = 'This university portal is currently suspended.'; break;
        case 'too_many_attempts':    $error_msg = 'Too many failed attempts. Please wait a few minutes and try again.'; break;
        case 'service_unavailable':  $error_msg = 'Authentication service is temporarily unavailable.'; break;
        case 'invalid_request':      $error_msg = 'Invalid or expired request. Please try again.'; break;
        default:                     $error_msg = 'An error occurred. Please try again.';
    }
}

if (isset($_GET['success'])) {
    switch ($_GET['success']) {
        case 'registered':        $success_msg = 'Registration complete! Check your email to verify your address while your account awaits admin approval.'; break;
        case 'password_reset':    $success_msg = 'Password updated successfully. Sign in with your new password.'; break;
        case 'logged_out':        $success_msg = 'You have been signed out securely.'; break;
        case 'verification_sent': $success_msg = 'If your email requires verification, a fresh link has been queued.'; break;
    }
}
?>

<div class="auth-wrapper">
    <div class="auth-split">
        <aside class="auth-aside">
            <div>
                <div class="auth-aside-badge">Multi-Tenant Voting Platform</div>
                <h2 class="auth-aside-title">Verifiable, Private Campus Elections</h2>
                <p class="auth-aside-copy">Access your university portal to review candidates, participate in debates, cast an anonymous ballot, and audit official election results.</p>
                <ul class="auth-trust-list">
                    <li class="auth-trust-item"><span class="auth-trust-icon">✓</span><span>Voter identity is decoupled from stored ballot choices</span></li>
                    <li class="auth-trust-item"><span class="auth-trust-icon">✓</span><span>Strict per-university isolation &amp; role-based access</span></li>
                    <li class="auth-trust-item"><span class="auth-trust-icon">✓</span><span>Cryptographic receipts &amp; HMAC-signed audit trails</span></li>
                </ul>
            </div>
            <div class="auth-aside-footer">
                <span>UEMP Portal</span>
                <a href="<?= url('/auth/verify_receipt') ?>" class="auth-link" style="font-size: 12px;">Verify a Ballot Receipt →</a>
            </div>
        </aside>

        <div class="auth-card in-split" id="auth-card-element">
            <div class="auth-header">
                <h1 class="auth-title">Welcome Back</h1>
                <p class="auth-subtitle" id="login-subtitle">Sign in to access your student voter portal</p>
            </div>

            <div class="portal-tabs" role="tablist" aria-label="Portal type">
                <button type="button" class="portal-tab active" id="tab-student" role="tab" aria-selected="true">Student Voter</button>
                <button type="button" class="portal-tab" id="tab-admin" role="tab" aria-selected="false">Staff &amp; Admin</button>
            </div>

            <?php if ($error_msg !== ''): ?>
                <div class="auth-status status-error"><span>!</span><span><?php echo esc($error_msg); ?></span></div>
            <?php endif; ?>
            <?php if ($success_msg !== ''): ?>
                <div class="auth-status status-success"><span>✓</span><span><?php echo esc($success_msg); ?></span></div>
            <?php endif; ?>

            <form action="<?= url('/auth/login_submit') ?>" method="POST" id="login-form">
                <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">

                <?php
                $old_uni = old('university_id');
                $preselect_uni = $old_uni !== '' ? (int)$old_uni : (int)($selected_uni_id ?? 0);
                if (!empty($universities)): ?>
                <div class="form-group" id="university-select-group">
                    <label for="university_search" class="form-label">University</label>
                    <input type="search" id="university_search" class="form-input" placeholder="Search by name or acronym (e.g. DU, BUET, GUB, NSU)..." style="margin-bottom: 6px; padding: 8px 12px; font-size: 13px;" autocomplete="off">
                    <select name="university_id" id="university_id" class="form-input">
                        <option value="" id="uni-default-option">Select University</option>
                        <?php foreach ($universities as $u): ?>
                            <option value="<?php echo (int)$u['id']; ?>" data-slug="<?php echo esc($u['slug'] ?? ''); ?>" <?php echo ($preselect_uni === (int)$u['id']) ? 'selected' : ''; ?>>
                                <?php echo esc($u['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>

                <div class="form-group">
                    <label for="identifier" class="form-label" id="label-identifier">Student ID or Email</label>
                    <input type="text" name="identifier" id="identifier" class="form-input" value="<?php echo esc(old('identifier')); ?>" placeholder="e.g. CSE-2201 or student@univ.edu" required autofocus autocomplete="username">
                </div>

                <div class="form-group">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                        <label for="password" class="form-label" style="margin-bottom: 0;">Password</label>
                        <a href="<?= url('/auth/forgot_password') ?>" class="auth-link" style="font-size: 12px;">Forgot password?</a>
                    </div>
                    <div class="password-input-container">
                        <input type="password" name="password" id="password" class="form-input" placeholder="••••••••" required autocomplete="current-password">
                        <button type="button" class="btn-toggle-password" onclick="togglePasswordVisibility(this)" title="Show password">Show</button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-block" id="login-btn" style="margin-top: 6px;">Sign In</button>
            </form>

            <details style="margin-top: 16px; font-size: 12.5px; color: var(--text-muted);">
                <summary style="cursor: pointer; font-weight: 600; color: var(--text-secondary);">Need to resend email verification?</summary>
                <form action="<?= url('/auth/resend_verification') ?>" method="POST" style="display: flex; gap: 8px; margin-top: 10px;">
                    <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                    <input type="email" name="email" class="form-input" placeholder="student@univ.edu" style="padding: 7px 10px; font-size: 12.5px;" required>
                    <button type="submit" class="btn btn-secondary" style="padding: 7px 12px; font-size: 12px; white-space: nowrap;">Resend</button>
                </form>
            </details>

            <div class="auth-footer-links">
                <a href="<?= url('/') ?>" class="auth-link">← Home</a>
                <span id="register-footer-text" style="color: var(--text-muted);">New student? <a href="<?= url('/auth/register') ?>" class="auth-link">Create account</a></span>
            </div>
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
    const registerFooterText = document.getElementById('register-footer-text');

    function setPortalMode(mode) {
        const isAdmin = mode === 'admin';
        tabStudent.classList.toggle('active', !isAdmin);
        tabAdmin.classList.toggle('active', isAdmin);
        tabStudent.setAttribute('aria-selected', String(!isAdmin));
        tabAdmin.setAttribute('aria-selected', String(isAdmin));
        loginSubtitle.textContent = isAdmin
            ? 'Sign in to access university administration & oversight'
            : 'Sign in to access your student voter portal';
        labelIdentifier.textContent = isAdmin ? 'Administrator Email Address' : 'Student ID or Email';
        inputIdentifier.placeholder = isAdmin ? 'e.g. admin@univ.edu' : 'e.g. CSE-2201 or student@univ.edu';
        inputIdentifier.type = isAdmin ? 'email' : 'text';
        registerFooterText.style.display = isAdmin ? 'none' : 'inline';
        const defaultOpt = document.getElementById('uni-default-option');
        if (defaultOpt) {
            defaultOpt.textContent = isAdmin ? 'All / Platform Super Admin' : 'Select University';
        }
    }

    const portal = new URLSearchParams(window.location.search).get('portal');
    setPortalMode(portal === 'admin' ? 'admin' : 'student');
    tabStudent.addEventListener('click', () => setPortalMode('student'));
    tabAdmin.addEventListener('click', () => setPortalMode('admin'));

    // Live acronym-aware filter for university select (handles 184+ universities smoothly)
    const uniSearch = document.getElementById('university_search');
    const uniSelect = document.getElementById('university_id');
    if (typeof window.uempBindUniversitySearch === 'function') {
        window.uempBindUniversitySearch(uniSearch, uniSelect);
    }
});
</script>
