<?php
/**
 * University Election Management Platform (UEMP)
 * Landing Page — Civic Editorial Ledger
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$votesVal = (int)($stats['votes'] ?? 0);
$votersVal = (int)($stats['voters'] ?? 0);
$kpi = [
    ['code' => '01', 'label' => 'Universities', 'val' => (int)($stats['universities'] ?? 0)],
    ['code' => '02', 'label' => 'Faculties',    'val' => (int)($stats['faculties'] ?? 0)],
    ['code' => '03', 'label' => 'Departments',  'val' => (int)($stats['departments'] ?? 0)],
    ['code' => '04', 'label' => $votersVal === 1 ? 'Verified Voter' : 'Verified Voters', 'val' => $votersVal],
    ['code' => '05', 'label' => $votesVal === 1 ? 'Ballot Recorded' : 'Ballots Recorded', 'val' => $votesVal],
];
?>

<div class="ed-page">

    <!-- Masthead rule -->
    <div class="ed-masthead-line">
        <span>Electoral Registry &amp; Ballot Infrastructure</span>
        <span>Multi-Tenant &middot; Asia/Dhaka (UTC+6)</span>
    </div>

    <!-- Asymmetric Editorial Hero -->
    <section class="ed-hero">
        <div class="ed-hero-copy">
            <h1 class="ed-title">
                Transparent campus elections, built on verifiable records.
            </h1>
            <p class="ed-lead">
                An institutional voting platform for university student unions, faculties, and election commissioners. Voter identities are verified against academic rosters and separated from cast ballots before storage.
            </p>
            <div class="ed-actions">
                <a href="<?= url('/auth/login?portal=student') ?>" class="ed-btn ed-btn-solid">
                    Enter Student Portal <?= uemp_icon('arrow-right', 15) ?>
                </a>
                <a href="<?= url('/auth/register') ?>" class="ed-btn ed-btn-outline">
                    Register as Voter
                </a>
                <a href="<?= url('/auth/login?portal=admin') ?>" class="ed-text-link">
                    Staff &amp; Commissioners &rarr;
                </a>
            </div>
            <dl class="ed-assurances">
                <div><dt>Anonymity</dt><dd>No voter ID stored on ballot rows</dd></div>
                <div><dt>Proof</dt><dd>HMAC-SHA256 receipt tokens</dd></div>
                <div><dt>Isolation</dt><dd>Scoped per university tenant</dd></div>
            </dl>
        </div>

        <!-- Specimen Ballot Sheet (flat paper ledger, zero browser-chrome clichés) -->
        <aside class="ed-specimen" aria-label="Interactive specimen ballot">
            <div class="ed-specimen-head">
                <div>
                    <div class="ed-mono-label">Specimen Ballot &middot; Form A</div>
                    <div class="ed-specimen-title">Student Union President</div>
                </div>
                <span class="ed-seal-stamp">Sample</span>
            </div>

            <div class="ed-ballot-rows" id="lp-demo-choices" role="radiogroup" aria-label="Sample ballot choices">
                <button type="button" class="ed-ballot-row lp-choice is-selected" data-hash="a9f4c2e18b73d05941c2ef8a917d3b650c2e8a4f9b71d6e3a82f5c0d49b1e732" role="radio" aria-checked="true">
                    <span class="ed-ballot-index">01</span>
                    <span class="ed-ballot-info">
                        <strong>Amina Rahman</strong>
                        <span>Computer Science &amp; Engineering</span>
                    </span>
                    <span class="ed-ballot-mark lp-radio"><?= uemp_icon('check', 12) ?></span>
                </button>
                <button type="button" class="ed-ballot-row lp-choice" data-hash="3e7b90a14f6c2d857b3a91e4c60f2d8a5b1e7c934d0a6f2e8b5c1a4973d0e6f1" role="radio" aria-checked="false">
                    <span class="ed-ballot-index">02</span>
                    <span class="ed-ballot-info">
                        <strong>Tariqul Karim</strong>
                        <span>Electrical &amp; Electronic Engineering</span>
                    </span>
                    <span class="ed-ballot-mark lp-radio"></span>
                </button>
                <button type="button" class="ed-ballot-row lp-choice" data-hash="7c20d8f51a4e93b602f8c7d419a5e3b0f6c2d814a7e9b503c6f1d28a4e7b905c" role="radio" aria-checked="false">
                    <span class="ed-ballot-index">03</span>
                    <span class="ed-ballot-info">
                        <strong>Nadia Sultana</strong>
                        <span>School of Business Studies</span>
                    </span>
                    <span class="ed-ballot-mark lp-radio"></span>
                </button>
            </div>

            <div class="ed-receipt-slip">
                <div class="ed-receipt-slip-head">
                    <span>Detached Receipt Digest</span>
                    <span>SHA-256</span>
                </div>
                <code class="ed-receipt-digest" id="lp-demo-hash">a9f4c2e18b73d05941c2ef8a917d3b650c2e8a4f9b71d6e3a82f5c0d49b1e732</code>
                <div class="ed-receipt-slip-foot">
                    Select any candidate above to inspect how a detached receipt token verifies inclusion without exposing ballot choice.
                </div>
            </div>
        </aside>
    </section>

    <!-- Ruled Registry Totals -->
    <section class="ed-ledger-strip" aria-label="Platform registry totals">
        <?php foreach ($kpi as $item): ?>
            <div class="ed-ledger-cell">
                <span class="ed-ledger-code"><?= esc($item['code']) ?></span>
                <div class="ed-ledger-val"><?= number_format($item['val']) ?></div>
                <div class="ed-ledger-lbl"><?= esc($item['label']) ?></div>
            </div>
        <?php endforeach; ?>
    </section>

    <!-- Three-Stage Protocol -->
    <section class="ed-section">
        <div class="ed-section-lead">
            <span class="ed-section-num">Section I</span>
            <h2>From student roster to certified tally</h2>
            <p>Each stage enforces separation of duties between identity verification, ballot recording, and final certification.</p>
        </div>

        <div class="ed-columns-3">
            <article class="ed-col">
                <div class="ed-col-num">01 / Eligibility</div>
                <h3>Roster &amp; Identity Review</h3>
                <p>Students register under their university, faculty, department, and academic batch or session. Administrators verify accounts before polling opens.</p>
            </article>
            <article class="ed-col">
                <div class="ed-col-num">02 / Recording</div>
                <h3>Atomic Anonymous Ballot</h3>
                <p>Casting a vote writes participation to the voter ledger and stores selections inside a UUIDv4 table with no foreign key linking back to the voter.</p>
            </article>
            <article class="ed-col">
                <div class="ed-col-num">03 / Oversight</div>
                <h3>Commissioner Certification</h3>
                <p>Independent election commissioners inspect SQL integrity checks, publish canonical Merkle roots, and export SHA-256 verified result sheets.</p>
            </article>
        </div>
    </section>

    <!-- Two Portals Ledger -->
    <section class="ed-section">
        <div class="ed-section-lead">
            <span class="ed-section-num">Section II</span>
            <h2>Dedicated workspaces by role</h2>
        </div>

        <div class="ed-columns-2">
            <div class="ed-portal-sheet">
                <div class="ed-portal-head">
                    <span class="ed-col-num">Voter Access</span>
                    <h3>Student Portal</h3>
                </div>
                <p>Scoped strictly to your enrolled university and eligible department or batch elections.</p>
                <ul class="ed-ruled-list">
                    <li>Browse candidates, manifestos, and side-by-side comparisons</li>
                    <li>RSVP to scheduled debates and submit moderated questions</li>
                    <li>Cast multi-seat or single-seat ballots with instant receipt token</li>
                    <li>Download personal account records and manage 2FA security</li>
                </ul>
                <div class="ed-portal-foot">
                    <a href="<?= url('/auth/login?portal=student') ?>" class="ed-btn ed-btn-solid">Sign In</a>
                    <a href="<?= url('/auth/register') ?>" class="ed-text-link">Create account &rarr;</a>
                </div>
            </div>

            <div class="ed-portal-sheet">
                <div class="ed-portal-head">
                    <span class="ed-col-num">Governance</span>
                    <h3>Administration &amp; Oversight</h3>
                </div>
                <p>Operational console for university admins, election commissioners, and platform stewards.</p>
                <ul class="ed-ruled-list">
                    <li>Manage faculties, departments, batches, and CSV student imports</li>
                    <li>Run lifecycle transitions from draft through certified archive</li>
                    <li>Inspect 24-hour anomaly logs, active sessions, and audit trails</li>
                    <li>Query the read-only Public REST API and election bulletin board</li>
                </ul>
                <div class="ed-portal-foot">
                    <a href="<?= url('/auth/login?portal=admin') ?>" class="ed-btn ed-btn-outline">Staff Sign In</a>
                    <a href="<?= url('/api/v1') ?>" class="ed-text-link">Public API v1 &rarr;</a>
                </div>
            </div>
        </div>
    </section>

    <!-- Integrated Receipt Verifier Band -->
    <section class="ed-verifier">
        <div class="ed-verifier-grid">
            <div>
                <span class="ed-section-num">Public Audit</span>
                <h2>Verify a ballot receipt</h2>
                <p>Paste the 64-character hexadecimal token issued when you cast your ballot to confirm inclusion without revealing your selections.</p>
                <div class="ed-verifier-links">
                    <a href="<?= url('/auth/verify_receipt') ?>">Open full verifier &rarr;</a>
                    <a href="<?= url('/pages/audit_registry') ?>">View audit registry &rarr;</a>
                </div>
            </div>
            <div>
                <form id="verifier-form" class="ed-verifier-form">
                    <label for="receipt_token" class="ed-sr-only">Ballot receipt token</label>
                    <input type="text" id="receipt_token" class="ed-verifier-input" placeholder="64-character hex receipt token..." required>
                    <button type="submit" class="ed-verifier-btn">Verify Token</button>
                </form>
                <div id="verifier-result" style="display: none; margin-top: 12px;"></div>
            </div>
        </div>
    </section>

</div>

<script>
window.runWhenReady(() => {
    const choices = document.querySelectorAll('#lp-demo-choices .lp-choice');
    const demoHash = document.getElementById('lp-demo-hash');
    const checkSvg = '<svg class="uemp-icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>';

    choices.forEach(btn => {
        btn.addEventListener('click', () => {
            choices.forEach(c => {
                c.classList.remove('is-selected');
                c.setAttribute('aria-checked', 'false');
                const r = c.querySelector('.lp-radio');
                if (r) r.innerHTML = '';
            });
            btn.classList.add('is-selected');
            btn.setAttribute('aria-checked', 'true');
            const radio = btn.querySelector('.lp-radio');
            if (radio) radio.innerHTML = checkSvg;
            if (demoHash) demoHash.textContent = btn.getAttribute('data-hash') || '';
        });
    });

    const verifierForm = document.getElementById('verifier-form');
    const verifierResult = document.getElementById('verifier-result');
    if (!verifierForm || !verifierResult) return;

    verifierForm.addEventListener('submit', (e) => {
        e.preventDefault();
        const token = document.getElementById('receipt_token').value.trim();
        if (!token) return;
        verifierResult.style.display = 'block';
        verifierResult.style.color = 'var(--text-primary)';
        verifierResult.style.fontSize = '13px';
        verifierResult.textContent = 'Checking receipt token...';

        const csrfMeta = document.querySelector('meta[name="csrf-token"]');
        const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

        fetch("<?= url('/auth/verify_receipt') ?>", {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'token=' + encodeURIComponent(token) + '&csrf_token=' + encodeURIComponent(csrfToken)
        })
        .then(r => r.json())
        .then(data => {
            verifierResult.replaceChildren();
            const box = document.createElement('div');
            box.style.padding = '12px 14px';
            box.style.borderRadius = '12px';
            box.style.fontSize = '13px';
            box.style.boxShadow = 'var(--neo-inset-sm)';
            box.style.background = 'var(--neo-bg)';
            box.style.color = data.success ? 'rgb(var(--color-success-rgb))' : 'rgb(var(--color-danger-rgb))';
            const title = document.createElement('strong');
            title.style.display = 'block';
            title.textContent = data.success ? 'Receipt Verified' : 'Verification Failed';
            const detail = document.createElement('span');
            detail.textContent = data.success
                ? `${data.data.election_title} — Recorded: ${data.data.created_date || 'N/A'}`
                : (data.message || 'Receipt not found.');
            box.appendChild(title);
            box.appendChild(detail);
            verifierResult.appendChild(box);
        })
        .catch(() => {
            verifierResult.textContent = 'Unable to reach verification server.';
        });
    });
});
</script>
