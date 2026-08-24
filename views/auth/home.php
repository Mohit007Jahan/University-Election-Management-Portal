<?php
/**
 * University Election Management Platform (UEMP)
 * Home Landing Page
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}
?>

<div class="landing-container" style="display: flex; flex-direction: column; gap: 60px; padding: 20px 0;">
    
    <!-- Hero Section -->
    <section class="hero-section" style="text-align: center; max-width: 800px; margin: 40px auto 0 auto;">
        <h1 style="font-family: var(--font-heading); font-size: clamp(32px, 5vw, 54px); font-weight: 800; line-height: 1.15; margin-bottom: 20px; background: linear-gradient(135deg, rgb(var(--color-secondary-rgb)), rgb(var(--color-accent-rgb))); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">
            The Future of Secure University Elections
        </h1>
        <p style="font-size: clamp(15px, 2vw, 18px); color: var(--text-secondary); line-height: 1.6; margin-bottom: 35px;">
            A decentralized, cryptographically secure, and completely anonymous digital voting platform built to ensure integrity, transparency, and high turnout in university elections.
        </p>
        <div style="display: flex; justify-content: center; gap: 16px; flex-wrap: wrap;">
            <a href="<?= url('/auth/login?portal=student') ?>" class="btn btn-primary" style="padding: 12px 28px; font-size: 15px; text-decoration: none;">Student Portal</a>
            <a href="<?= url('/auth/login?portal=admin') ?>" class="btn btn-secondary" style="padding: 12px 28px; font-size: 15px; text-decoration: none;">Staff & Admin</a>
        </div>
    </section>

    <!-- Portal Cards Section -->
    <section class="portals-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 32px; max-width: 1000px; margin: 0 auto; width: 100%;">
        <!-- Student Card -->
        <div class="portal-card" style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 16px; padding: 36px; display: flex; flex-direction: column; gap: 20px; position: relative; overflow: hidden; transition: transform var(--transition-normal);">
            <div style="width: 48px; height: 48px; background: rgba(var(--color-secondary-rgb), 0.1); color: rgb(var(--color-secondary-rgb)); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px;">🎓</div>
            <h2 style="font-family: var(--font-heading); font-size: 22px; font-weight: 700; color: var(--text-primary); margin: 0;">Student Portal</h2>
            <p style="color: var(--text-secondary); font-size: 14px; line-height: 1.5; margin: 0; flex-grow: 1;">
                Register to vote, update your profile, check out candidates, review manifestos, and cast your secure anonymous ballot in active elections.
            </p>
            <div style="display: flex; gap: 12px; margin-top: auto;">
                <a href="<?= url('/auth/login?portal=student') ?>" class="btn btn-primary" style="flex: 1; text-decoration: none; padding: 10px;">Voter Sign In</a>
                <a href="<?= url('/auth/register') ?>" class="btn btn-secondary" style="flex: 1; text-decoration: none; padding: 10px;">Register</a>
            </div>
        </div>

        <!-- Admin Card -->
        <div class="portal-card" style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 16px; padding: 36px; display: flex; flex-direction: column; gap: 20px; position: relative; overflow: hidden; transition: transform var(--transition-normal);">
            <div style="width: 48px; height: 48px; background: rgba(var(--color-accent-rgb), 0.1); color: rgb(var(--color-accent-rgb)); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px;">🔑</div>
            <h2 style="font-family: var(--font-heading); font-size: 22px; font-weight: 700; color: var(--text-primary); margin: 0;">Staff & Admin</h2>
            <p style="color: var(--text-secondary); font-size: 14px; line-height: 1.5; margin: 0; flex-grow: 1;">
                Access election setup panels, manage student rosters, review applications, view real-time audit logs, and retrieve system backups.
            </p>
            <a href="<?= url('/auth/login?portal=admin') ?>" class="btn btn-secondary" style="text-decoration: none; margin-top: auto; padding: 10px; border-color: rgba(var(--color-accent-rgb), 0.3); color: rgb(var(--color-accent-rgb));">Administrative Sign In</a>
        </div>
    </section>

    <!-- Cryptographic Vote Verifier Section -->
    <section class="verifier-card-wrapper" style="max-width: 650px; margin: 0 auto; width: 100%;">
        <div style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 16px; padding: 36px; text-align: center; box-shadow: var(--shadow-lg);">
            <div style="font-size: 36px; margin-bottom: 16px;">🛡️</div>
            <h2 style="font-family: var(--font-heading); font-size: 22px; font-weight: 700; color: var(--text-primary); margin-bottom: 8px;">Cryptographic Ballot Verifier</h2>
            <p style="color: var(--text-secondary); font-size: 13px; line-height: 1.5; margin-bottom: 24px;">
                Input your anonymous cryptographic receipt token below to verify that your ballot choice was recorded successfully in the election database.
            </p>
            
            <form id="verifier-form" style="display: flex; flex-direction: column; gap: 16px;">
                <div style="display: flex; gap: 12px; flex-wrap: wrap;">
                    <input type="text" id="receipt_token" class="form-input" style="flex: 1; min-width: 200px; padding: 12px;" placeholder="Enter 64-character token (e.g. a8b4c9...)" required>
                    <button type="submit" class="btn btn-primary" style="padding: 12px 24px;">Verify Receipt</button>
                </div>
            </form>

            <div id="verifier-result" style="display: none; margin-top: 24px;"></div>
        </div>
    </section>

    <!-- Platform Live Statistics -->
    <section class="stats-section" style="max-width: 900px; margin: 0 auto; width: 100%;">
        <h2 style="font-family: var(--font-heading); font-size: 20px; font-weight: 700; text-align: center; margin-bottom: 28px;">UEMP Network Statistics</h2>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 20px; text-align: center;">
            <div style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); padding: 20px; border-radius: 12px;">
                <div style="font-family: var(--font-heading); font-size: 32px; font-weight: 800; color: var(--text-primary);"><?php echo (int)($stats['universities'] ?? 0); ?></div>
                <div style="font-size: 12px; color: var(--text-muted); text-transform: uppercase; margin-top: 4px; font-weight: 600;">Universities</div>
            </div>
            <div style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); padding: 20px; border-radius: 12px;">
                <div style="font-family: var(--font-heading); font-size: 32px; font-weight: 800; color: var(--text-primary);"><?php echo (int)($stats['voters'] ?? 0); ?></div>
                <div style="font-size: 12px; color: var(--text-muted); text-transform: uppercase; margin-top: 4px; font-weight: 600;">Verified Voters</div>
            </div>
            <div style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); padding: 20px; border-radius: 12px;">
                <div style="font-family: var(--font-heading); font-size: 32px; font-weight: 800; color: var(--text-primary);"><?php echo (int)($stats['elections'] ?? 0); ?></div>
                <div style="font-size: 12px; color: var(--text-muted); text-transform: uppercase; margin-top: 4px; font-weight: 600;">Elections Run</div>
            </div>
            <div style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); padding: 20px; border-radius: 12px;">
                <div style="font-family: var(--font-heading); font-size: 32px; font-weight: 800; color: var(--text-primary);"><?php echo (int)($stats['votes'] ?? 0); ?></div>
                <div style="font-size: 12px; color: var(--text-muted); text-transform: uppercase; margin-top: 4px; font-weight: 600;">Ballots Cast</div>
            </div>
        </div>
    </section>

    <!-- Platform Features Highlight -->
    <section class="features-section" style="max-width: 900px; margin: 0 auto; width: 100%; border-top: 1px solid var(--border-color); padding-top: 50px;">
        <h2 style="font-family: var(--font-heading); font-size: 20px; font-weight: 700; text-align: center; margin-bottom: 35px;">Engine Security Model</h2>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 28px;">
            <div style="display: flex; gap: 16px;">
                <div style="font-size: 24px;">🔒</div>
                <div>
                    <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 6px;">Absolute Anonymity</h3>
                    <p style="font-size: 13px; color: var(--text-secondary); line-height: 1.4; margin: 0;">
                        Ballots are stored in decoupled database tables completely separate from user IDs, using cryptographically generated receipt hashes to map positions.
                    </p>
                </div>
            </div>
            <div style="display: flex; gap: 16px;">
                <div style="font-size: 24px;">🚫</div>
                <div>
                    <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 6px;">Fraud Prevention</h3>
                    <p style="font-size: 13px; color: var(--text-secondary); line-height: 1.4; margin: 0;">
                        Active logins are validated against active database sessions. IP rate-limiting, session revocation, and duplicate voting prevention checks protect elections from manipulation.
                    </p>
                </div>
            </div>
            <div style="display: flex; gap: 16px;">
                <div style="font-size: 24px;">👁️</div>
                <div>
                    <h3 style="font-size: 15px; font-weight: 700; margin-bottom: 6px;">Audit Monitoring</h3>
                    <p style="font-size: 13px; color: var(--text-secondary); line-height: 1.4; margin: 0;">
                        A detailed, immutable database log captures all system administration changes, account reviews, and login sessions for immediate auditing.
                    </p>
                </div>
            </div>
        </div>
    </section>

</div>

<script>
window.runWhenReady(() => {
    const verifierForm = document.getElementById('verifier-form');
    const verifierResult = document.getElementById('verifier-result');
    if (verifierForm && verifierResult) {
        verifierForm.addEventListener('submit', (e) => {
            e.preventDefault();
            const token = document.getElementById('receipt_token').value.trim();
            if (!token) return;
            
            verifierResult.style.display = 'block';
            verifierResult.innerHTML = '<div style="color: var(--text-secondary); font-size: 13px;">Checking receipt token...</div>';
            
            const csrfMeta = document.querySelector('meta[name="csrf-token"]');
            const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
            
            fetch("<?= url('/auth/verify_receipt') ?>", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'token=' + encodeURIComponent(token) + '&csrf_token=' + encodeURIComponent(csrfToken)
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    let html = `<div style="background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.25); color: #A7F3D0; padding: 18px; border-radius: 10px; text-align: left;">
                        <div style="font-weight: 700; margin-bottom: 6px; font-size: 15px; display: flex; align-items: center; gap: 8px;">
                            <span>✓</span> Cryptographic Ballot Found
                        </div>
                        <div style="font-size: 13px; color: var(--text-secondary); margin-bottom: 12px;">This token matches a valid anonymous ballot logged in the system.</div>
                        <div style="font-size: 13px; display: grid; gap: 6px; border-top: 1px dashed rgba(16, 185, 129, 0.2); padding-top: 12px;">
                            <div><strong>Election:</strong> ${esc_js(data.data.election_title)}</div>
                            <div><strong>Positions Logged:</strong></div>
                            <ul style="margin: 0; padding-left: 18px; color: var(--text-secondary); font-size: 12px; display: flex; flex-direction: column; gap: 4px;">
                                ${data.data.positions.map(p => `<li>${esc_js(p)}</li>`).join('')}
                            </ul>
                            <div style="font-size: 11px; color: var(--text-muted); margin-top: 8px;">RECORD DATE: ${esc_js(data.data.created_date)}</div>
                        </div>
                    </div>`;
                    verifierResult.innerHTML = html;
                } else {
                    verifierResult.innerHTML = `<div style="background: rgba(239, 68, 68, 0.08); border: 1px solid rgba(239, 68, 68, 0.25); color: #FF8080; padding: 16px; border-radius: 10px; text-align: left; font-size: 13px;">
                        <strong>Verification Failed:</strong> ${esc_js(data.message)}
                    </div>`;
                }
            })
            .catch(err => {
                verifierResult.innerHTML = `<div style="background: rgba(239, 68, 68, 0.08); border: 1px solid rgba(239, 68, 68, 0.25); color: #FF8080; padding: 16px; border-radius: 10px; text-align: left; font-size: 13px;">
                    <strong>Error:</strong> Failed to reach verification server.
                </div>`;
            });
        });
    }
    
    function esc_js(str) {
        if (!str) return '';
        return str.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
});
</script>
