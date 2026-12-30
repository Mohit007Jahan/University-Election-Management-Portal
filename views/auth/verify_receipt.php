<?php
/**
 * University Election Management Platform (UEMP)
 * Cryptographic Ballot Verifier Page View
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}
?>

<div class="container" style="padding: 40px 20px; max-width: 780px; margin: 0 auto;">
    <div class="surface-card" style="padding: 36px;">
        
        <!-- Page Header -->
        <div style="display: flex; align-items: center; gap: 16px; margin-bottom: 24px; border-bottom: 1px solid var(--border-color); padding-bottom: 20px;">
            <div style="width: 48px; height: 48px; background: rgba(37, 99, 235, 0.12); border: 1px solid rgba(37, 99, 235, 0.25); border-radius: 12px; display: flex; align-items: center; justify-content: center; color: #3B82F6; flex-shrink: 0;">
                <?= uemp_icon('search', 22) ?>
            </div>
            <div>
                <h1 style="font-family: var(--font-heading); font-size: 24px; font-weight: 800; color: var(--text-primary); margin: 0;">Cryptographic Ballot Verifier</h1>
                <p style="font-size: 13.5px; color: var(--text-muted); margin: 4px 0 0;">Verify your 64-character hexadecimal receipt token without revealing your vote choices.</p>
            </div>
        </div>

        <!-- Verification Form -->
        <form id="verifier-form" onsubmit="handleReceiptVerification(event)" style="margin-bottom: 20px;">
            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">

            <div class="form-group" style="margin-bottom: 16px;">
                <label for="receipt_token_input" class="form-label">64-Character Receipt Token (Hex)</label>
                <input type="text" id="receipt_token_input" class="form-input" placeholder="Paste 64-char hex token..." pattern="[A-Fa-f0-9]{64}" title="Enter exactly 64 hexadecimal characters (0–9, a–f)." maxlength="64" required style="letter-spacing: 0.5px; font-family: monospace; font-size: 13.5px; padding: 12px 14px;">
                <small style="color: var(--text-muted); font-size: 12px; display: block; margin-top: 6px;">Rate-limited to 15 checks per 15 minutes per IP to protect registry integrity.</small>
            </div>

            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <button type="submit" id="btn-verify-submit" class="btn btn-primary" style="flex: 1;">Verify Ballot Receipt</button>
                <button type="button" id="btn-print-receipt" onclick="window.print()" class="btn btn-secondary" style="display: none;">Print Result</button>
            </div>
        </form>

        <!-- Live Result Box -->
        <div id="verifier-result-box" style="display: none;"></div>

        <div style="margin-top: 22px; padding-top: 16px; border-top: 1px solid var(--border-subtle); display: flex; justify-content: space-between; font-size: 13px;">
            <a href="<?= url('/') ?>" class="auth-link">← Return Home</a>
            <a href="<?= url(is_authenticated() ? '/user/results' : '/api/elections') ?>" class="auth-link"><?php echo is_authenticated() ? 'View Published Results →' : 'Public Elections API →'; ?></a>
        </div>
    </div>
</div>

<script>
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
    submitBtn.textContent = 'Verifying Receipt Token...';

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
        submitBtn.textContent = 'Verify Ballot Receipt';
        resultBox.style.display = 'block';
        resultBox.replaceChildren();

        if (data.success && data.data) {
            const printBtn = document.getElementById('btn-print-receipt');
            if (printBtn) printBtn.style.display = 'inline-flex';
            const res = data.data;
            const card = document.createElement('div');
            card.style.cssText = 'background: rgba(16, 185, 129, 0.10); border: 1px solid rgba(16, 185, 129, 0.35); border-radius: 12px; padding: 24px; animation: modalPopIn 0.35s ease;';

            const heading = document.createElement('div');
            heading.style.cssText = 'display: flex; align-items: center; gap: 10px; color: #10B981; font-size: 16px; font-weight: 800; margin-bottom: 12px;';
            heading.textContent = 'OFFICIAL BALLOT RECEIPT VERIFIED';

            const elecRow = document.createElement('div');
            elecRow.style.cssText = 'font-size: 14px; color: var(--text-primary); margin-bottom: 8px;';
            const elecStrong = document.createElement('strong');
            elecStrong.textContent = 'Election: ';
            elecRow.appendChild(elecStrong);
            elecRow.appendChild(document.createTextNode(String(res.election_title || '')));

            const posWrap = document.createElement('div');
            posWrap.style.cssText = 'font-size: 13px; color: var(--text-secondary); margin-bottom: 12px;';
            const posLabel = document.createElement('strong');
            posLabel.textContent = 'Positions Included in Ballot:';
            const ul = document.createElement('ul');
            ul.style.cssText = 'list-style: none; padding-left: 0; margin-top: 6px; color: rgb(var(--color-primary-rgb));';
            (Array.isArray(res.positions) ? res.positions : []).forEach(p => {
                const li = document.createElement('li');
                li.style.marginBottom = '4px';
                const strong = document.createElement('strong');
                strong.textContent = String(p);
                li.appendChild(document.createTextNode('• '));
                li.appendChild(strong);
                ul.appendChild(li);
            });
            posWrap.appendChild(posLabel);
            posWrap.appendChild(ul);

            const note = document.createElement('div');
            note.style.cssText = 'font-size: 12px; color: var(--text-muted); border-top: 1px solid rgba(255,255,255,0.1); padding-top: 10px; margin-top: 10px;';
            note.textContent = 'Inclusion confirmed in the official ballot registry.';

            card.appendChild(heading);
            card.appendChild(elecRow);
            card.appendChild(posWrap);
            card.appendChild(note);
            resultBox.appendChild(card);

            if (typeof UEMPToast !== 'undefined') {
                UEMPToast.show('Verified!', 'Ballot receipt found and verified.', 'success');
            }
        } else {
            const errCard = document.createElement('div');
            errCard.style.cssText = 'background: rgba(244, 63, 94, 0.12); border: 1px solid rgba(244, 63, 94, 0.4); border-radius: 12px; padding: 20px; animation: modalPopIn 0.35s ease; color: #fb7185;';
            const errTitle = document.createElement('div');
            errTitle.style.cssText = 'display: flex; align-items: center; gap: 8px; font-weight: 800; font-size: 15px; margin-bottom: 6px;';
            errTitle.textContent = 'Verification Failed';
            const errMsg = document.createElement('div');
            errMsg.style.fontSize = '13px';
            errMsg.textContent = String(data.message || 'Receipt token not found in registry.');
            errCard.appendChild(errTitle);
            errCard.appendChild(errMsg);
            resultBox.appendChild(errCard);

            if (typeof UEMPToast !== 'undefined') {
                UEMPToast.show('Verification Failed', String(data.message || 'Token not found.'), 'error');
            }
        }
    })
    .catch(() => {
        submitBtn.disabled = false;
        submitBtn.textContent = 'Verify Ballot Receipt';
        resultBox.style.display = 'block';
        resultBox.replaceChildren();
        const errCard = document.createElement('div');
        errCard.style.cssText = 'background: rgba(244, 63, 94, 0.12); border: 1px solid rgba(244, 63, 94, 0.4); border-radius: 12px; padding: 20px; color: #fb7185;';
        const errTitle = document.createElement('div');
        errTitle.style.cssText = 'font-weight: 800; font-size: 15px; margin-bottom: 4px;';
        errTitle.textContent = 'Network Error';
        const errMsg = document.createElement('div');
        errMsg.style.fontSize = '13px';
        errMsg.textContent = 'An error occurred while verifying the receipt. Please try again.';
        errCard.appendChild(errTitle);
        errCard.appendChild(errMsg);
        resultBox.appendChild(errCard);
    });
}
</script>
