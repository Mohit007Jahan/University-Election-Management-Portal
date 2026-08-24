<?php
/**
 * University Election Management Platform (UEMP)
 * Cryptographic Ballot Verifier Page View
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$sample_token = '8f9b2a7c4d1e0f3b5a7c9d1e3f5a7b9c1d3e5f7a9b1c3d5e7f9a1b3c5d7e9f1a';
?>

<div class="container" style="padding: 40px 20px; max-width: 850px; margin: 0 auto;">
    <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 16px; padding: 36px; box-shadow: 0 15px 35px rgba(0, 0, 0, 0.3);">
        
        <!-- Page Header -->
        <div style="display: flex; align-items: center; gap: 16px; margin-bottom: 28px; border-bottom: 1px solid var(--border-color); padding-bottom: 20px;">
            <div style="width: 52px; height: 52px; background: rgba(59, 130, 246, 0.15); border: 1px solid rgba(59, 130, 246, 0.3); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 26px;">
                🔍
            </div>
            <div>
                <h1 style="font-size: 24px; font-weight: 800; color: var(--text-primary); margin: 0;">Cryptographic Ballot Verifier</h1>
                <p style="font-size: 13px; color: var(--text-muted); margin: 4px 0 0 0;">Verify your 64-character receipt token to confirm election inclusion without revealing your vote choices</p>
            </div>
        </div>

        <!-- Sample Test Token Box -->
        <div style="background: rgba(16, 185, 129, 0.08); border: 1px dashed rgba(16, 185, 129, 0.35); border-radius: 10px; padding: 16px 20px; margin-bottom: 24px;">
            <div style="font-size: 13px; font-weight: 700; color: #34d399; margin-bottom: 6px; display: flex; align-items: center; gap: 6px;">
                <span>🔑</span> Sample Active Test Receipt Token:
            </div>
            <div style="font-size: 12px; color: var(--text-secondary); margin-bottom: 10px;">
                Click the button below to auto-fill the test receipt token inserted in your database:
            </div>
            <button type="button" id="btn-fill-sample" style="background: rgba(0,0,0,0.4); border: 1px solid rgba(16, 185, 129, 0.4); color: #34d399; padding: 8px 14px; border-radius: 6px; font-family: monospace; font-size: 13px; font-weight: 700; cursor: pointer; transition: all 0.2s ease; word-break: break-all; text-align: left; width: 100%;">
                8f9b2a7c4d1e0f3b5a7c9d1e3f5a7b9c1d3e5f7a9b1c3d5e7f9a1b3c5d7e9f1a
            </button>
        </div>

        <!-- Verification Form -->
        <form id="verifier-form" onsubmit="handleReceiptVerification(event)" style="margin-bottom: 24px;">
            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">

            <div class="form-group" style="margin-bottom: 20px;">
                <label for="receipt_token_input" class="form-label" style="font-size: 13px; font-weight: 700; color: var(--text-primary);">Enter 64-Character Receipt Token</label>
                <input type="text" id="receipt_token_input" class="form-input" placeholder="Paste 64-character token here (e.g. 8f9b2a7c4d...)" required style="letter-spacing: 1px; font-family: monospace; font-size: 14px; font-weight: 600; padding: 14px 16px;">
            </div>

            <button type="submit" id="btn-verify-submit" class="btn btn-primary btn-block" style="padding: 14px; font-size: 15px; font-weight: 700; display: flex; align-items: center; justify-content: center; gap: 8px;">
                <span>🔍</span> Verify Ballot Receipt
            </button>
        </form>

        <!-- Live Result Box -->
        <div id="verifier-result-box" style="display: none;"></div>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const fillBtn = document.getElementById('btn-fill-sample');
    const tokenInput = document.getElementById('receipt_token_input');

    if (fillBtn && tokenInput) {
        fillBtn.addEventListener('click', function() {
            tokenInput.value = '<?= $sample_token ?>';
            tokenInput.focus();
            if (typeof UEMPToast !== 'undefined') {
                UEMPToast.show('Sample Token Loaded', 'Test token copied into verification field.', 'info', 2500);
            }
        });
    }
});

function handleReceiptVerification(e) {
    e.preventDefault();
    
    const tokenInput = document.getElementById('receipt_token_input');
    const resultBox = document.getElementById('verifier-result-box');
    const submitBtn = document.getElementById('btn-verify-submit');
    const token = tokenInput.value.trim();

    if (!token) {
        if (typeof UEMPToast !== 'undefined') {
            UEMPToast.show('Validation Error', 'Please enter a receipt token.', 'warning');
        }
        return;
    }

    submitBtn.disabled = true;
    submitBtn.innerHTML = '<span>⏳</span> Verifying Receipt Token...';

    const formData = new FormData();
    formData.append('csrf_token', '<?php echo esc($csrf_token); ?>');
    formData.append('token', token);

    fetch('<?= url('/auth/verify_receipt') ?>', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        submitBtn.disabled = false;
        submitBtn.innerHTML = '<span>🔍</span> Verify Ballot Receipt';
        resultBox.style.display = 'block';

        if (data.success) {
            const res = data.data;
            const positionsHtml = res.positions.map(p => `<li style="margin-bottom: 4px;">• <strong>${p}</strong></li>`).join('');

            resultBox.innerHTML = `
                <div style="background: rgba(16, 185, 129, 0.12); border: 1px solid rgba(16, 185, 129, 0.4); border-radius: 12px; padding: 24px; animation: modalPopIn 0.35s ease;">
                    <div style="display: flex; align-items: center; gap: 10px; color: #34d399; font-size: 16px; font-weight: 800; margin-bottom: 12px;">
                        <span>✓</span> OFFICIAL BALLOT RECEIPT VERIFIED
                    </div>
                    <div style="font-size: 14px; color: #f8fafc; margin-bottom: 8px;">
                        <strong>Election:</strong> ${res.election_title}
                    </div>
                    <div style="font-size: 13px; color: #cbd5e1; margin-bottom: 12px;">
                        <strong>Positions Included in Ballot:</strong>
                        <ul style="list-style: none; padding-left: 0; margin-top: 6px; color: #93c5fd;">
                            ${positionsHtml}
                        </ul>
                    </div>
                    <div style="font-size: 12px; color: var(--text-muted); border-top: 1px solid rgba(255,255,255,0.1); padding-top: 10px; margin-top: 10px;">
                        🛡️ <strong>Zero-Knowledge Anonymity Confirmed:</strong> Your ballot selection is securely recorded in the official tally while maintaining complete voter privacy.
                    </div>
                </div>
            `;

            if (typeof UEMPToast !== 'undefined') {
                UEMPToast.show('Verified!', 'Ballot receipt found and verified.', 'success');
            }
        } else {
            resultBox.innerHTML = `
                <div style="background: rgba(244, 63, 94, 0.12); border: 1px solid rgba(244, 63, 94, 0.4); border-radius: 12px; padding: 20px; animation: modalPopIn 0.35s ease; color: #fb7185;">
                    <div style="display: flex; align-items: center; gap: 8px; font-weight: 800; font-size: 15px; margin-bottom: 6px;">
                        <span>✕</span> Verification Failed
                    </div>
                    <div style="font-size: 13px;">${data.message || 'Receipt token not found in registry.'}</div>
                </div>
            `;

            if (typeof UEMPToast !== 'undefined') {
                UEMPToast.show('Verification Failed', data.message || 'Token not found.', 'error');
            }
        }
    })
    .catch(err => {
        submitBtn.disabled = false;
        submitBtn.innerHTML = '<span>🔍</span> Verify Ballot Receipt';
        resultBox.style.display = 'block';
        resultBox.innerHTML = `
            <div style="background: rgba(244, 63, 94, 0.12); border: 1px solid rgba(244, 63, 94, 0.4); border-radius: 12px; padding: 20px; color: #fb7185;">
                <div style="font-weight: 800; font-size: 15px; margin-bottom: 4px;">✕ Network Error</div>
                <div style="font-size: 13px;">An error occurred while verifying the receipt. Please try again.</div>
            </div>
        `;
    });
}
</script>
