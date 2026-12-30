<?php
/**
 * University Election Management Platform (UEMP)
 * Security Information & Architecture View
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}
?>

<div class="container" style="padding: 36px 20px 56px; max-width: 920px; margin: 0 auto;">
    <div class="surface-card" style="padding: 32px;">
        <div style="display: flex; align-items: center; gap: 14px; margin-bottom: 24px; border-bottom: 1px solid var(--border-color); padding-bottom: 18px;">
            <span style="width:48px;height:48px;border-radius:14px;display:inline-flex;align-items:center;justify-content:center;background:var(--neo-bg);box-shadow:var(--neo-inset-sm);color:rgb(var(--color-primary-rgb));"><?= uemp_icon('lock', 24) ?></span>
            <div>
                <h1 style="font-size: 26px; margin: 0;">Security Information &amp; Architecture</h1>
                <p style="font-size: 13.5px; color: var(--text-muted); margin: 4px 0 0;">System Hardening, Threat Mitigation &amp; Resilience Standards</p>
            </div>
        </div>

        <div style="font-size: 14px; line-height: 1.7; color: var(--text-secondary);">
            <h3 style="color: rgb(var(--color-primary-rgb)); font-size: 16px; margin-top: 20px;">1. Strict Security Headers</h3>
            <p>UEMP enforces hardened HTTP security headers across every response:</p>
            <ul style="padding-left: 20px; margin: 10px 0;">
                <li><code>X-Frame-Options: SAMEORIGIN</code> &amp; <code>frame-ancestors 'none'</code></li>
                <li><code>X-Content-Type-Options: nosniff</code> &amp; <code>X-Permitted-Cross-Domain-Policies: none</code></li>
                <li><code>Content-Security-Policy</code> (no <code>unsafe-eval</code>; restricts script, object, base-uri, and form-action sources)</li>
                <li><code>Cross-Origin-Opener-Policy: same-origin</code> &amp; <code>Cross-Origin-Resource-Policy: same-origin</code></li>
                <li><code>Referrer-Policy: strict-origin-when-cross-origin</code></li>
            </ul>

            <h3 style="color: rgb(var(--color-primary-rgb)); font-size: 16px; margin-top: 24px;">2. CSRF, Rate Limits &amp; Multi-Factor Auth</h3>
            <p>Every state-changing POST request requires a per-session cryptographic CSRF token. Authentication, OTP verification, receipt lookups, and public API routes enforce rate limiting. Users can enable RFC 6238 TOTP 2FA with AES-256-GCM encrypted secrets and single-use recovery codes.</p>

            <h3 style="color: rgb(var(--color-primary-rgb)); font-size: 16px; margin-top: 24px;">3. Session Security &amp; Hijacking Detection</h3>
            <p>HTTP-Only and SameSite cookies protect session tokens. Client IP and User-Agent signatures are verified continuously; mismatches revoke the session immediately and append an immutable audit event. Single-session enforcement prevents concurrent logins.</p>

            <h3 style="color: rgb(var(--color-primary-rgb)); font-size: 16px; margin-top: 24px;">4. SQL Injection, XSS &amp; Upload Hardening</h3>
            <p>All database access uses PDO prepared statements. All rendered dynamic content passes through <code>esc()</code>, CSV exports mitigate CWE-1236 formula injection via <code>csv_escape_cell()</code>, and uploaded images are MIME/dimension-validated with strict traversal checks.</p>
        </div>

        <div style="margin-top: 28px; padding-top: 16px; border-top: 1px solid var(--border-subtle); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <a href="<?= url('/pages/audit_registry') ?>" class="auth-link" style="font-size: 13px;">Cryptographic Audit Registry &rarr;</a>
            <a href="<?= url('/') ?>" class="btn btn-secondary" style="font-size: 12.5px;">Back to Home</a>
        </div>
    </div>
</div>
