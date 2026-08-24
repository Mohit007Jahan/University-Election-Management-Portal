<?php
/**
 * University Election Management Platform (UEMP)
 * Terms of Service View
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}
?>

<div class="container" style="padding: 40px 20px; max-width: 900px; margin: 0 auto;">
    <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 12px; padding: 32px; box-shadow: 0 10px 30px rgba(0, 0, 0, 0.25);">
        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 24px; border-bottom: 1px solid var(--border-color); padding-bottom: 16px;">
            <span style="font-size: 32px;">📜</span>
            <div>
                <h1 style="font-size: 24px; font-weight: 700; color: var(--text-primary); margin: 0;">Terms of Service</h1>
                <p style="font-size: 13px; color: var(--text-muted); margin: 4px 0 0 0;">Official Institutional Platform Governance Rules</p>
            </div>
        </div>

        <div style="font-size: 14px; line-height: 1.7; color: var(--text-secondary);">
            <h3 style="color: #10b981; font-size: 16px; margin-top: 20px;">1. User Authorization & Eligibility</h3>
            <p>Access to voting functionality within UEMP is strictly restricted to currently enrolled university students with verified account credentials. Each registered student is entitled to exactly one ballot per position in authorized active elections.</p>

            <h3 style="color: #10b981; font-size: 16px; margin-top: 24px;">2. Anti-Fraud & Double Voting Governance</h3>
            <p>Any attempt to bypass voting constraints, forge verification tokens, manipulate candidate application data, or launch automated voting scripts is strictly prohibited and subject to immediate institutional disciplinary action and account termination.</p>

            <h3 style="color: #10b981; font-size: 16px; margin-top: 24px;">3. Candidate Campaign Conduct</h3>
            <p>Candidates submitting campaign manifestos and messaging through official debate channels must adhere to institutional civility standards. Inflammatory, abusive, or fraudulent content will result in immediate manifesto rejection by the Election Commission.</p>

            <h3 style="color: #10b981; font-size: 16px; margin-top: 24px;">4. Election Commission Authority</h3>
            <p>The designated Election Commission maintains oversight authority to configure election timelines, review candidate eligibility, certify final tally results, and publish official announcements.</p>
        </div>

        <div style="margin-top: 32px; padding-top: 16px; border-top: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center;">
            <span style="font-size: 12px; color: var(--text-muted);">© 2026 UEMP. All rights reserved by MD. MOHIT JAHAN SHUVO.</span>
            <a href="<?= url('/') ?>" class="btn btn-secondary" style="font-size: 12px;">Back to Home</a>
        </div>
    </div>
</div>
