<?php
/**
 * University Election Management Platform (UEMP)
 * Student Voting Booth View
 *
 * Receives from UserController:
 *   $active_elections (array of active election records)
 *   $positions        (array indexed by election_id)
 *   $candidates       (array indexed by election_id)
 *
 * $csrf_token is set in header.php via generate_csrf_token()
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$page_title = 'Voting Booth';
$extra_css = ['auth'];

// Process error or success query alerts
$error_msg = $_GET['error'] ?? '';
$success_msg = $_GET['success'] ?? '';
?>

<div style="max-width: 900px; margin: 0 auto; padding: 20px 0;">
    <div style="margin-bottom: 32px; text-align: center;">
        <h1 style="font-family: var(--font-heading); font-size: 32px; font-weight: 800; margin-bottom: 8px; background: linear-gradient(135deg, var(--text-primary), var(--text-secondary)); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">Digital Voting Booth</h1>
        <p style="color: var(--text-secondary); font-size: 15px;">Cast your anonymous, cryptographically verified ballot securely.</p>
    </div>

    <!-- Alerts -->
    <?php if (!empty($error_msg)): ?>
        <div class="auth-status status-error" style="margin-bottom: 24px; padding: 14px 20px; border-radius: 8px; display: flex; align-items: center; gap: 10px; background: rgba(239, 68, 68, 0.1); color: rgb(239, 68, 68); border: 1px solid rgba(239, 68, 68, 0.2);">
            <span style="display:inline-flex;align-items:center;gap:8px;"><?= uemp_icon('x-circle', 16) ?> <?php echo esc(str_replace('_', ' ', $error_msg)); ?></span>
        </div>
    <?php endif; ?>

    <?php if (!empty($success_msg)): ?>
        <div class="auth-status status-success" style="margin-bottom: 24px; padding: 14px 20px; border-radius: 8px; display: flex; align-items: center; gap: 10px; background: rgba(16, 185, 129, 0.1); color: rgb(16, 185, 129); border: 1px solid rgba(16, 185, 129, 0.2);">
            <span style="display:inline-flex;align-items:center;gap:8px;"><?= uemp_icon('check-circle', 16) ?> <?php echo esc(str_replace('_', ' ', $success_msg)); ?></span>
        </div>
    <?php endif; ?>

    <?php if (empty($active_elections)): ?>
        <div style="background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 16px; padding: 48px; text-align: center; box-shadow: var(--shadow-lg);">
            <div style="color:var(--text-muted); margin-bottom:20px;"><?= uemp_icon('lock', 46) ?></div>
            <h3 style="font-family: var(--font-heading); font-size: 20px; font-weight: 700; color: var(--text-primary); margin-bottom: 8px;">Voting is Currently Closed</h3>
            <p style="color: var(--text-muted); font-size: 14px; max-width: 450px; margin: 0 auto; line-height: 1.6;">
                There are no active elections at this time. Please check the election schedule on the main dashboard or refer to announcements for upcoming polls.
            </p>
        </div>
    <?php else: ?>
        <?php foreach ($active_elections as $election): ?>
            <?php 
            $eid = $election['id'];
            $elec_positions = $positions[$eid] ?? [];
            $elec_candidates = $candidates[$eid] ?? [];
            ?>
            <div style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 16px; padding: 32px; margin-bottom: 32px; box-shadow: var(--shadow-md);">
                
                <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 24px; border-bottom: 1px solid var(--border-color); padding-bottom: 20px;">
                    <div>
                        <span style="font-size: 11px; font-weight: 700; color: rgb(var(--color-success-rgb)); text-transform: uppercase; border: 1px solid rgb(var(--color-success-rgb)); padding: 4px 10px; border-radius: 20px; display: inline-block; margin-bottom: 8px;">Active</span>
                        <h2 style="font-family: var(--font-heading); font-size: 24px; font-weight: 800; color: var(--text-primary); margin: 0;"><?php echo esc($election['title']); ?></h2>
                        <p style="color: var(--text-secondary); font-size: 14px; margin-top: 6px;"><?php echo esc($election['description']); ?></p>
                    </div>
                    <div style="text-align: right; font-size: 13px;">
                        <span style="color: var(--text-muted); display: block;">Student ID Reference:</span>
                        <strong style="color: var(--text-primary);"><?php echo esc($_SESSION['student_id']); ?></strong>
                    </div>
                </div>

                <!-- Security warning notices -->
                <div style="background: rgba(245, 158, 11, 0.08); border: 1px solid rgba(245, 158, 11, 0.15); border-radius: 10px; padding: 18px; margin-bottom: 32px; display: flex; gap: 14px; align-items: flex-start;">
                    <span style="color:#F59E0B;display:inline-flex;align-items:center;"><?= uemp_icon('alert', 18) ?></span>
                    <div style="font-size: 13px; color: var(--text-secondary); line-height: 1.5;">
                        <strong style="color: var(--text-primary); display: block; margin-bottom: 2px;">Zero-Knowledge Cryptographic Privacy</strong>
                        Your vote choice is decoupled from your Student ID in the database using dual-table isolation. Once cast, your choice cannot be linked back to you, and you will receive a secure receipt token to verify your ballot.
                    </div>
                </div>

                <form action="<?= url('/vote/cast') ?>" method="POST" class="js-ballot-form" data-election-title="<?php echo esc($election['title']); ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                    <input type="hidden" name="election_id" value="<?php echo (int)$eid; ?>">

                    <div style="display: flex; flex-direction: column; gap: 32px;">
                        <?php
                        // Query user's voted positions ONCE per election (eliminates 2*N hasUserVoted queries)
                        $voted_position_ids = [];
                        try {
                            $st_vp = Database::getInstance()->prepare("SELECT position_id FROM vote_logs WHERE user_id = :uid AND election_id = :eid");
                            $st_vp->execute(['uid' => (int)$_SESSION['user_id'], 'eid' => (int)$eid]);
                            $voted_position_ids = array_flip(array_map('intval', $st_vp->fetchAll(PDO::FETCH_COLUMN) ?: []));
                        } catch (Exception $e) {
                            error_log("voting_booth voted_positions query error: " . $e->getMessage());
                        }
                        $unvoted_with_candidates = 0;
                        foreach ($elec_positions as $pos):
                            $pos_candidates = array_values(array_filter($elec_candidates, function($c) use ($pos) {
                                return (int)$c['position_id'] === (int)$pos['id'];
                            }));
                            $has_voted = isset($voted_position_ids[(int)$pos['id']]);
                            $min_votes = max(0, (int)($pos['minimum_vote_limit'] ?? 1));
                            $max_votes = max(1, (int)($pos['maximum_vote_limit'] ?? 1));
                            $is_multi = ($max_votes > 1);
                            if (!$has_voted && !empty($pos_candidates)) {
                                $unvoted_with_candidates++;
                            }
                            $effective_min = min($min_votes, count($pos_candidates));
                        ?>
                            <div class="js-position-block" data-position-name="<?php echo esc($pos['name']); ?>" data-min="<?php echo $effective_min; ?>" data-max="<?php echo $max_votes; ?>" style="border: 1px solid var(--border-color); border-radius: 12px; padding: 24px; background: var(--bg-subtle);">
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; border-bottom: 1px dashed var(--border-color); padding-bottom: 10px;">
                                    <h3 style="font-family: var(--font-heading); font-size: 18px; font-weight: 700; color: var(--text-primary); margin: 0;"><?php echo esc($pos['name']); ?></h3>
                                    <?php if ($has_voted): ?>
                                        <span style="font-size: 11px; font-weight: 700; text-transform: uppercase; color: rgb(var(--color-success-rgb)); display: flex; align-items: center; gap: 4px;">
                                            ✓ Already Voted
                                        </span>
                                    <?php elseif ($is_multi): ?>
                                        <span style="font-size: 12px; color: var(--text-muted);">
                                            Select <?php echo $effective_min === 0 ? "0–{$max_votes}" : ($effective_min === $max_votes ? $max_votes : "{$effective_min}–{$max_votes}"); ?> candidates
                                        </span>
                                    <?php else: ?>
                                        <span style="font-size: 12px; color: var(--text-muted);">
                                            <?php echo $effective_min === 0 ? 'Select up to 1 (optional)' : 'Select 1 candidate'; ?>
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <?php if ($has_voted): ?>
                                    <div style="text-align: center; padding: 20px 0; color: var(--text-muted); font-size: 13px;">
                                        Your ballot for this position has been cast and recorded anonymously.
                                    </div>
                                <?php elseif (empty($pos_candidates)): ?>
                                    <p style="color: var(--text-muted); font-size: 13px;">No approved candidates running for this position. This seat will be skipped on submit.</p>
                                <?php else: ?>
                                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                                        <?php foreach ($pos_candidates as $cand):
                                            $safe_photo = (!empty($cand['photo']) && preg_match('/^[a-zA-Z0-9_\-]+\.(jpg|jpeg|png|webp)$/', $cand['photo'])) ? $cand['photo'] : '';
                                            $input_name = $is_multi ? 'votes[' . (int)$pos['id'] . '][]' : 'votes[' . (int)$pos['id'] . ']';
                                            $input_type = $is_multi ? 'checkbox' : 'radio';
                                        ?>
                                            <label class="candidate-vote-card" style="position: relative; display: block; background: rgba(255, 255, 255, 0.02); border: 1px solid var(--border-color); border-radius: 12px; padding: 20px; cursor: pointer; transition: transform var(--transition-fast), border-color var(--transition-fast), background var(--transition-fast);">
                                                <input type="<?php echo $input_type; ?>" name="<?php echo $input_name; ?>" value="<?php echo (int)$cand['id']; ?>" data-cand-name="<?php echo esc($cand['full_name']); ?>" <?php echo (!$is_multi && $effective_min > 0) ? 'required' : ''; ?> style="position: absolute; top: 20px; right: 20px; width: 18px; height: 18px; accent-color: rgb(var(--color-secondary-rgb));">
                                                
                                                <div style="padding-right: 32px; display: flex; gap: 16px; align-items: flex-start;">
                                                    <?php if ($safe_photo !== ''): ?>
                                                        <img src="<?= esc(asset_url('/Public/uploads/' . $safe_photo)) ?>" alt="<?= esc($cand['full_name'] ?? 'Candidate') ?>" loading="lazy" width="50" height="50" style="width: 50px; height: 50px; border-radius: 50%; object-fit: cover; border: 2px solid var(--border-color);">
                                                    <?php else: ?>
                                                        <div style="width: 50px; height: 50px; border-radius: 50%; background: var(--bg-surface-opaque); display: flex; align-items: center; justify-content: center; font-weight: 700; color: var(--text-secondary); border: 2px solid var(--border-color);">
                                                            <?php echo esc(mb_strtoupper(mb_substr($cand['full_name'] ?? '?', 0, 1))); ?>
                                                        </div>
                                                    <?php endif; ?>
                                                    <div>
                                                        <h4 style="font-weight: 700; font-size: 15px; margin: 0 0 4px 0; color: var(--text-primary);"><?php echo esc($cand['full_name']); ?></h4>
                                                        <span style="font-size: 11px; color: var(--text-muted); font-weight: 500; text-transform: uppercase;">Dept: <?php echo esc($cand['dept_name']); ?> | Batch: <?php echo esc($cand['batch_name']); ?></span>
                                                        <p style="font-size: 12px; color: var(--text-secondary); margin: 8px 0 0 0; font-style: italic; line-height: 1.4;">"<?php echo esc($cand['manifesto']); ?>"</p>
                                                    </div>
                                                </div>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                    <p class="js-pos-error" style="display: none; color: rgb(239, 68, 68); font-size: 12px; margin: 12px 0 0 0;"></p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($unvoted_with_candidates > 0): ?>
                        <div style="background: rgba(239, 68, 68, 0.08); border: 1px solid rgba(239, 68, 68, 0.25); border-radius: 10px; padding: 14px 18px; margin-top: 24px; font-size: 13px; color: var(--text-secondary);">
                            <strong style="color: rgb(239, 68, 68);">Irreversible Action:</strong> Once you submit your ballot, your choices cannot be viewed, edited, or withdrawn.
                        </div>
                        <div style="display: flex; justify-content: center; margin-top: 24px;">
                            <button type="button" class="btn btn-primary js-review-ballot" style="padding: 12px 36px; font-size: 15px;">Review & Confirm Ballot</button>
                        </div>
                    <?php endif; ?>
                </form>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Ballot Review & Confirmation Modal -->
<div id="ballot-review-modal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.72); z-index: 1000; align-items: center; justify-content: center; padding: 20px;">
    <div style="background: var(--bg-surface-opaque, #111827); border: 1px solid var(--border-color); border-radius: 16px; max-width: 560px; width: 100%; padding: 28px; box-shadow: var(--shadow-lg);">
        <h3 style="font-family: var(--font-heading); font-size: 20px; font-weight: 800; margin: 0 0 8px 0; color: var(--text-primary);">Review Your Ballot</h3>
        <p id="review-election-title" style="font-size: 13px; color: var(--text-muted); margin: 0 0 18px 0;"></p>
        <div id="review-selections-list" style="display: flex; flex-direction: column; gap: 10px; max-height: 300px; overflow-y: auto; margin-bottom: 18px;"></div>
        <div style="background: rgba(239, 68, 68, 0.1); border: 1px solid rgba(239, 68, 68, 0.25); border-radius: 8px; padding: 12px; font-size: 12px; color: rgb(252, 165, 165); margin-bottom: 20px;">
            Your ballot is permanent and cannot be changed or undone once cast.
        </div>
        <div style="display: flex; justify-content: flex-end; gap: 12px;">
            <button type="button" id="review-cancel-btn" class="btn" style="background: rgba(255,255,255,0.08); color: var(--text-primary); border: 1px solid var(--border-color);">Go Back</button>
            <button type="button" id="review-confirm-btn" class="btn btn-primary" style="background: #10B981; border-color: #10B981;">Cast Final Ballot</button>
        </div>
    </div>
</div>

<script>
let pendingBallotForm = null;

function syncCardStyles(container) {
    container.querySelectorAll('.candidate-vote-card').forEach(card => {
        const input = card.querySelector('input[type="radio"], input[type="checkbox"]');
        if (!input) return;
        if (input.checked) {
            card.style.borderColor = 'rgb(var(--color-secondary-rgb))';
            card.style.background = 'rgba(var(--color-secondary-rgb), 0.08)';
        } else {
            card.style.borderColor = 'var(--border-color)';
            card.style.background = 'rgba(255,255,255,0.02)';
        }
    });
}

document.querySelectorAll('.js-position-block').forEach(block => {
    const maxVotes = parseInt(block.dataset.max || '1', 10);
    const errEl = block.querySelector('.js-pos-error');
    block.querySelectorAll('input[type="radio"], input[type="checkbox"]').forEach(input => {
        input.addEventListener('change', function() {
            if (this.type === 'checkbox') {
                const checked = block.querySelectorAll('input[type="checkbox"]:checked');
                if (checked.length > maxVotes) {
                    this.checked = false;
                    if (errEl) {
                        errEl.textContent = `You may select at most ${maxVotes} candidate(s) for this position.`;
                        errEl.style.display = 'block';
                    }
                } else if (errEl) {
                    errEl.style.display = 'none';
                }
            }
            syncCardStyles(block);
        });
    });
});

document.querySelectorAll('.js-review-ballot').forEach(btn => {
    btn.addEventListener('click', () => {
        const form = btn.closest('.js-ballot-form');
        if (!form) return;

        let valid = true;
        const list = document.getElementById('review-selections-list');
        list.textContent = '';

        form.querySelectorAll('.js-position-block').forEach(block => {
            const inputs = block.querySelectorAll('input[type="radio"], input[type="checkbox"]');
            if (inputs.length === 0) return;

            const minVotes = parseInt(block.dataset.min || '0', 10);
            const maxVotes = parseInt(block.dataset.max || '1', 10);
            const checked = Array.from(block.querySelectorAll('input:checked'));
            const errEl = block.querySelector('.js-pos-error');

            if (checked.length < minVotes || checked.length > maxVotes) {
                valid = false;
                if (errEl) {
                    errEl.textContent = minVotes === maxVotes
                        ? `Please select exactly ${minVotes} candidate(s).`
                        : `Please select between ${minVotes} and ${maxVotes} candidate(s).`;
                    errEl.style.display = 'block';
                }
                return;
            }
            if (errEl) errEl.style.display = 'none';

            const row = document.createElement('div');
            row.style.cssText = 'padding:10px 14px;border:1px solid var(--border-color);border-radius:8px;background:rgba(255,255,255,0.02);';
            const posTitle = document.createElement('div');
            posTitle.style.cssText = 'font-size:11px;text-transform:uppercase;color:var(--text-muted);font-weight:700;';
            posTitle.textContent = block.dataset.positionName || 'Position';
            const choiceText = document.createElement('div');
            choiceText.style.cssText = 'font-size:14px;color:var(--text-primary);font-weight:600;margin-top:4px;';
            choiceText.textContent = checked.length > 0
                ? checked.map(c => c.dataset.candName || 'Candidate').join(', ')
                : 'Abstained';
            row.appendChild(posTitle);
            row.appendChild(choiceText);
            list.appendChild(row);
        });

        if (!valid) return;

        pendingBallotForm = form;
        document.getElementById('review-election-title').textContent = form.dataset.electionTitle || '';
        document.getElementById('ballot-review-modal').style.display = 'flex';
    });
});

document.getElementById('review-cancel-btn').addEventListener('click', () => {
    document.getElementById('ballot-review-modal').style.display = 'none';
    pendingBallotForm = null;
});

document.getElementById('review-confirm-btn').addEventListener('click', () => {
    if (pendingBallotForm) {
        pendingBallotForm.submit();
    }
});
</script>
