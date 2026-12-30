<?php
/**
 * University Election Management Platform (UEMP)
 * Privacy Policy View
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}
?>

<div class="container" style="padding: 36px 20px 56px; max-width: 920px; margin: 0 auto;">
    <div class="surface-card" style="padding: 32px;">
        <div style="display: flex; align-items: center; gap: 14px; margin-bottom: 24px; border-bottom: 1px solid var(--border-color); padding-bottom: 18px;">
            <span style="width:48px;height:48px;border-radius:14px;display:inline-flex;align-items:center;justify-content:center;background:var(--neo-bg);box-shadow:var(--neo-inset-sm);color:rgb(var(--color-primary-rgb));"><?= uemp_icon('shield-check', 24) ?></span>
            <div>
                <h1 style="font-size: 26px; margin: 0;">Privacy Policy</h1>
                <p style="font-size: 13.5px; color: var(--text-muted); margin: 4px 0 0;">Updated <?= date('F Y') ?> &middot; Official UEMP Data Protection Standard</p>
            </div>
        </div>

        <div style="font-size: 14px; line-height: 1.7; color: var(--text-secondary);">
            <h3 style="color: rgb(var(--color-primary-rgb)); font-size: 16px; margin-top: 20px;">1. Decoupled Anonymous Voting</h3>
            <p>UEMP strictly separates voter identity from ballot selections. Participation is tracked in <code>vote_logs</code>, while anonymous choices are stored in <code>votes</code> under UUIDv4 keys with zero foreign-key link to the voter's account. Detached HMAC-SHA256 receipt tokens verify inclusion without exposing choices.</p>

            <h3 style="color: rgb(var(--color-primary-rgb)); font-size: 16px; margin-top: 24px;">2. Minimal Data Collection</h3>
            <ul style="padding-left: 20px; margin: 10px 0;">
                <li>Full name, institutional email, student ID, phone (optional), and verification photo</li>
                <li>University, faculty, department, and batch/session eligibility metadata</li>
                <li>IP address and User-Agent strictly for active session hijack detection and rate limiting</li>
            </ul>

            <h3 style="color: rgb(var(--color-primary-rgb)); font-size: 16px; margin-top: 24px;">3. Credentials &amp; Secrets at Rest</h3>
            <p>Passwords are stored exclusively as <code>bcrypt</code> hashes (cost 12). TOTP secrets and mail provider credentials are encrypted using <code>AES-256-GCM</code>. Password reset OTPs are hashed with HMAC, expire in 15 minutes, and invalidate after use.</p>

            <h3 style="color: rgb(var(--color-primary-rgb)); font-size: 16px; margin-top: 24px;">4. Your Data-Subject Rights</h3>
            <p>Authenticated users may download a secret-free JSON copy of their profile, applications, notifications, and participation dates directly from <strong>My Profile &rarr; Download My Data</strong>, or submit an account deactivation request to their university administrator.</p>
        </div>

        <div style="margin-top: 28px; padding-top: 16px; border-top: 1px solid var(--border-subtle); display: flex; justify-content: flex-end;">
            <a href="<?= url('/') ?>" class="btn btn-secondary" style="font-size: 12.5px;">Back to Home</a>
        </div>
    </div>
</div>
