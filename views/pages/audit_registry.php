<?php
/**
 * University Election Management Platform (UEMP)
 * Cryptographic Audit Registry View
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}
?>

<div class="container" style="padding: 40px 20px; max-width: 900px; margin: 0 auto;">
    <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 12px; padding: 32px; box-shadow: 0 10px 30px rgba(0, 0, 0, 0.25);">
        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 24px; border-bottom: 1px solid var(--border-color); padding-bottom: 16px;">
            <span style="font-size: 32px;">🔍</span>
            <div>
                <h1 style="font-size: 24px; font-weight: 700; color: var(--text-primary); margin: 0;">Cryptographic Audit Registry</h1>
                <p style="font-size: 13px; color: var(--text-muted); margin: 4px 0 0 0;">Public Verification & End-to-End Verifiability Protocol</p>
            </div>
        </div>

        <div style="font-size: 14px; line-height: 1.7; color: var(--text-secondary);">
            <h3 style="color: #f59e0b; font-size: 16px; margin-top: 20px;">1. End-to-End Ballot Verifiability</h3>
            <p>UEMP incorporates a end-to-end verifiable ballot protocol. Upon casting a ballot, the voter receives a 64-character unique cryptographic receipt token (e.g. <code>a7f8e...3b19</code>). This token allows the voter to independently confirm that their vote was correctly recorded in the official tally without compromising voter anonymity.</p>

            <h3 style="color: #f59e0b; font-size: 16px; margin-top: 24px;">2. Public Ballot Verifier Tool</h3>
            <p>Voters and auditors can query the receipt token anytime using our public verifier engine located on the home page or via the link below:</p>
            <div style="margin: 16px 0; background: rgba(245, 158, 11, 0.1); border: 1px solid rgba(245, 158, 11, 0.3); border-radius: 8px; padding: 16px; display: flex; align-items: center; justify-content: space-between;">
                <div>
                    <strong style="color: #fbbf24;">Verify Your Ballot Receipt:</strong>
                    <div style="font-size: 12px; color: var(--text-muted);">Enter your 64-character receipt token to verify election inclusion</div>
                </div>
                <a href="<?= url('/auth/verify_receipt') ?>" class="btn btn-primary" style="font-size: 13px;">Open Ballot Verifier</a>
            </div>

            <h3 style="color: #f59e0b; font-size: 16px; margin-top: 24px;">3. Immutable Audit Trails</h3>
            <p>Every administrative action, election state transition, application approval, and session event generates an immutable log entry in <code>audit_logs</code> recording the client IP address, action code, timestamp, and user identifier.</p>
        </div>

        <div style="margin-top: 32px; padding-top: 16px; border-top: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center;">
            <span style="font-size: 12px; color: var(--text-muted);">© 2026 UEMP. All rights reserved by MD. MOHIT JAHAN SHUVO.</span>
            <a href="<?= url('/') ?>" class="btn btn-secondary" style="font-size: 12px;">Back to Home</a>
        </div>
    </div>
</div>
