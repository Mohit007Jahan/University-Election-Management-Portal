<?php
/**
 * University Election Management Platform (UEMP)
 * Email Verification Result & Resend View
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$page_title = 'Email Verification';
$extra_css = ['auth'];
?>

<div class="auth-wrapper">
    <div class="auth-card" style="text-align: center;">
        <div style="width: 56px; height: 56px; border-radius: 14px; margin: 0 auto 18px; display: flex; align-items: center; justify-content: center; font-size: 26px; background: <?php echo !empty($verified) ? 'rgba(16,185,129,0.12)' : 'rgba(239,68,68,0.12)'; ?>; color: <?php echo !empty($verified) ? '#10B981' : '#EF4444'; ?>;">
            <?php echo !empty($verified) ? '✓' : '!'; ?>
        </div>
        <h1 class="auth-title"><?php echo !empty($verified) ? 'Email Verified' : 'Verification Link Invalid'; ?></h1>
        <p class="auth-subtitle" style="margin-bottom: 24px;"><?php echo esc($status_message ?? 'Invalid or expired verification link.'); ?></p>

        <?php if (!empty($verified)): ?>
            <a href="<?= url(is_authenticated() ? '/user/profile' : '/auth/login') ?>" class="btn btn-primary btn-block">
                <?php echo is_authenticated() ? 'Back to Profile' : 'Sign In to Portal'; ?>
            </a>
        <?php else: ?>
            <form action="<?= url('/auth/resend_verification') ?>" method="POST" style="text-align: left;">
                <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                <div class="form-group">
                    <label for="resend_email" class="form-label">Request a new verification link</label>
                    <input type="email" name="email" id="resend_email" class="form-input" placeholder="student@univ.edu" required>
                </div>
                <button type="submit" class="btn btn-primary btn-block">Resend Verification Email</button>
            </form>
        <?php endif; ?>

        <div class="auth-footer-links" style="justify-content: center;">
            <a href="<?= url('/') ?>" class="auth-link">Return Home</a>
        </div>
    </div>
</div>
