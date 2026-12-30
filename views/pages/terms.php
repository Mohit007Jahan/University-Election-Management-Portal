<?php
/**
 * University Election Management Platform (UEMP)
 * Terms of Service View
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}
?>

<div class="container" style="padding: 36px 20px 56px; max-width: 920px; margin: 0 auto;">
    <div class="surface-card" style="padding: 32px;">
        <div style="display: flex; align-items: center; gap: 14px; margin-bottom: 24px; border-bottom: 1px solid var(--border-color); padding-bottom: 18px;">
            <span style="width:48px;height:48px;border-radius:14px;display:inline-flex;align-items:center;justify-content:center;background:var(--neo-bg);box-shadow:var(--neo-inset-sm);color:rgb(var(--color-primary-rgb));"><?= uemp_icon('file-text', 24) ?></span>
            <div>
                <h1 style="font-size: 26px; margin: 0;">Terms of Service</h1>
                <p style="font-size: 13.5px; color: var(--text-muted); margin: 4px 0 0;">Institutional Platform Governance &amp; Conduct Rules</p>
            </div>
        </div>

        <div style="font-size: 14px; line-height: 1.7; color: var(--text-secondary);">
            <h3 style="color: rgb(var(--color-primary-rgb)); font-size: 16px; margin-top: 20px;">1. Authorization &amp; Eligibility</h3>
            <p>Voting access is restricted to verified enrolled students within their assigned university tenant and eligible department or batch scopes. Each student may cast exactly one ballot per position per election.</p>

            <h3 style="color: rgb(var(--color-primary-rgb)); font-size: 16px; margin-top: 24px;">2. Integrity &amp; Anti-Fraud Policy</h3>
            <p>Attempts to circumvent authentication, submit duplicate ballots, manipulate candidate records, or probe tenant boundaries are prohibited and may lead to suspension and institutional review.</p>

            <h3 style="color: rgb(var(--color-primary-rgb)); font-size: 16px; margin-top: 24px;">3. Campaign &amp; Messaging Conduct</h3>
            <p>Manifestos, debate questions, and internal messages must respect campus civility guidelines. Reported or abusive content may be moderated by Election Commissioners.</p>

            <h3 style="color: rgb(var(--color-primary-rgb)); font-size: 16px; margin-top: 24px;">4. Certification Authority</h3>
            <p>Appointed Election Commissioners hold final authority to verify SQL integrity checks, certify tallies, anchor Merkle roots, and publish official results.</p>
        </div>

        <div style="margin-top: 28px; padding-top: 16px; border-top: 1px solid var(--border-subtle); display: flex; justify-content: flex-end;">
            <a href="<?= url('/') ?>" class="btn btn-secondary" style="font-size: 12.5px;">Back to Home</a>
        </div>
    </div>
</div>
