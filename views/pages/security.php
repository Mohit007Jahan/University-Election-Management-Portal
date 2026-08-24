<?php
/**
 * University Election Management Platform (UEMP)
 * Security Information View
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}
?>

<div class="container" style="padding: 40px 20px; max-width: 900px; margin: 0 auto;">
    <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 12px; padding: 32px; box-shadow: 0 10px 30px rgba(0, 0, 0, 0.25);">
        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 24px; border-bottom: 1px solid var(--border-color); padding-bottom: 16px;">
            <span style="font-size: 32px;">🔒</span>
            <div>
                <h1 style="font-size: 24px; font-weight: 700; color: var(--text-primary); margin: 0;">Security Information & Architecture</h1>
                <p style="font-size: 13px; color: var(--text-muted); margin: 4px 0 0 0;">System Hardening, Threats Mitigation, & Resilience Standards</p>
            </div>
        </div>

        <div style="font-size: 14px; line-height: 1.7; color: var(--text-secondary);">
            <h3 style="color: #ec4899; font-size: 16px; margin-top: 20px;">1. Strict Security Headers</h3>
            <p>UEMP enforces strict HTTP security headers across every request:</p>
            <ul style="padding-left: 20px; margin: 10px 0;">
                <li><code>X-Frame-Options: SAMEORIGIN</code> (Clickjacking protection)</li>
                <li><code>X-Content-Type-Options: nosniff</code> (MIME-type sniffing mitigation)</li>
                <li><code>Content-Security-Policy</code> (Mitigates XSS & unauthorized script injection)</li>
                <li><code>Referrer-Policy: strict-origin-when-cross-origin</code></li>
            </ul>

            <h3 style="color: #ec4899; font-size: 16px; margin-top: 24px;">2. CSRF Token Protection</h3>
            <p>Every POST request across the platform requires a unique per-session cryptographic CSRF token. State-changing actions submitted without a matching token are rejected immediately.</p>

            <h3 style="color: #ec4899; font-size: 16px; margin-top: 24px;">3. Session Security & Hijacking Detection</h3>
            <p>HTTP-Only and SameSite cookie flags prevent client-side script access to session tokens. The backend tracks client IP signatures and user agent fingerprints; any sudden signature shift automatically invalidates the session to prevent hijacking.</p>

            <h3 style="color: #ec4899; font-size: 16px; margin-top: 24px;">4. SQL Injection & XSS Prevention</h3>
            <p>Database queries strictly utilize PDO prepared statements with parameter binding. All dynamic user content rendered in view templates is escaped via <code>esc()</code> HTML entity encoding.</p>
        </div>

        <div style="margin-top: 32px; padding-top: 16px; border-top: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center;">
            <span style="font-size: 12px; color: var(--text-muted);">© 2026 UEMP. All rights reserved by MD. MOHIT JAHAN SHUVO.</span>
            <a href="<?= url('/') ?>" class="btn btn-secondary" style="font-size: 12px;">Back to Home</a>
        </div>
    </div>
</div>
