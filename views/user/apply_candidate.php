<?php
/**
 * University Election Management Platform (UEMP)
 * Candidate Candidacy Application Page
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$page_title = 'Apply for Candidacy';
$extra_css = ['auth'];
?>

<div class="auth-wrapper" style="max-width: 600px; margin: 0 auto; padding: 20px 0;">
    <div class="auth-card" style="width: 100%;">
        <div class="auth-header">
            <h1 class="auth-title">Apply for Candidacy</h1>
            <p class="auth-subtitle">Submit your nomination application for an upcoming university election</p>
        </div>

        <?php if (empty($application_elections)): ?>
            <div style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 12px; padding: 36px; text-align: center; color: var(--text-secondary);">
                <span style="color:var(--text-muted); display:inline-flex; margin-bottom:12px;"><?= uemp_icon('inbox', 36) ?></span>
                <p style="font-size: 14px; margin: 0;">There are no elections currently accepting candidate applications.</p>
            </div>
        <?php else: ?>
            <form action="<?= url('/candidate/apply') ?>" method="POST" id="apply-candidate-form">
                <!-- CSRF Token Input -->
                <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">

                <div class="form-group">
                    <label for="election_id" class="form-label">Target Election</label>
                    <select name="election_id" id="election_id" class="form-input" required style="background-color: var(--bg-surface-opaque);">
                        <option value="">Select Election</option>
                        <?php foreach ($application_elections as $elec): ?>
                            <option value="<?php echo $elec['id']; ?>"><?php echo esc($elec['title']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="position_id" class="form-label">Position Nomination</label>
                    <select name="position_id" id="position_id" class="form-input" required style="background-color: var(--bg-surface-opaque);" disabled>
                        <option value="">Select Position (Select Election First)</option>
                    </select>
                </div>

                <div class="form-group">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                        <label for="manifesto" class="form-label" style="margin-bottom: 0;">Candidacy Manifesto</label>
                        <span id="manifesto-counter" style="font-size: 11.5px; color: var(--text-muted);">0 / 5000 (min 20)</span>
                    </div>
                    <textarea name="manifesto" id="manifesto" class="form-input" rows="6" minlength="20" maxlength="5000" placeholder="Describe your experience, objectives, and goals for this position nomination..." required style="resize: vertical; font-family: var(--font-body); font-size: 14px; line-height: 1.5;"></textarea>
                </div>

                <button type="submit" class="btn btn-primary btn-block" style="margin-top: 10px;">Submit Application</button>
            </form>
        <?php endif; ?>

        <div class="auth-footer-links" style="justify-content: center;">
            <a href="<?= url('/user/profile') ?>" class="auth-link">Return to Profile</a>
        </div>
    </div>
</div>

<script>
window.runWhenReady(() => {
    const mf = document.getElementById('manifesto');
    const ctr = document.getElementById('manifesto-counter');
    if (mf && ctr) {
        mf.addEventListener('input', () => {
            const len = mf.value.length;
            ctr.textContent = `${len} / 5000 (min 20)`;
            ctr.style.color = len >= 20 ? '#10B981' : 'var(--text-muted)';
        });
    }
    const electionSelect = document.getElementById('election_id');
    const positionSelect = document.getElementById('position_id');

    if (electionSelect && positionSelect) {
        electionSelect.addEventListener('change', function() {
            const elecId = this.value;
            
            // Reset position dropdown
            positionSelect.innerHTML = '<option value="">Select Position</option>';
            positionSelect.disabled = true;

            if (!elecId) return;

            positionSelect.innerHTML = '<option value="">Loading positions...</option>';

            fetch("<?= url('/candidate/get_positions') ?>?election_id=" + elecId)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        positionSelect.innerHTML = '<option value="">Select Position</option>';
                        if (data.data.length === 0) {
                            positionSelect.innerHTML = '<option value="">No positions available for this election</option>';
                        } else {
                            data.data.forEach(pos => {
                                const option = document.createElement('option');
                                option.value = pos.id;
                                option.textContent = pos.name;
                                positionSelect.appendChild(option);
                            });
                            positionSelect.disabled = false;
                        }
                    } else {
                        positionSelect.innerHTML = '<option value="">Failed to load positions</option>';
                    }
                })
                .catch(err => {
                    console.error('Error loading positions:', err);
                    positionSelect.innerHTML = '<option value="">Error loading positions</option>';
                });
        });
    }
});
</script>
