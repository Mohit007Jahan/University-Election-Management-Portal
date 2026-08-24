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
        <h1 style="font-family: var(--font-heading); font-size: 32px; font-weight: 800; margin-bottom: 8px; background: linear-gradient(135deg, #FFFFFF, var(--text-secondary)); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">Digital Voting Booth</h1>
        <p style="color: var(--text-secondary); font-size: 15px;">Cast your anonymous, cryptographically verified ballot securely.</p>
    </div>

    <!-- Alerts -->
    <?php if (!empty($error_msg)): ?>
        <div class="auth-status status-error" style="margin-bottom: 24px; padding: 14px 20px; border-radius: 8px; display: flex; align-items: center; gap: 10px; background: rgba(239, 68, 68, 0.1); color: rgb(239, 68, 68); border: 1px solid rgba(239, 68, 68, 0.2);">
            <span>❌ <?php echo esc(str_replace('_', ' ', $error_msg)); ?></span>
        </div>
    <?php endif; ?>

    <?php if (!empty($success_msg)): ?>
        <div class="auth-status status-success" style="margin-bottom: 24px; padding: 14px 20px; border-radius: 8px; display: flex; align-items: center; gap: 10px; background: rgba(16, 185, 129, 0.1); color: rgb(16, 185, 129); border: 1px solid rgba(16, 185, 129, 0.2);">
            <span>✅ <?php echo esc(str_replace('_', ' ', $success_msg)); ?></span>
        </div>
    <?php endif; ?>

    <?php if (empty($active_elections)): ?>
        <div style="background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 16px; padding: 48px; text-align: center; box-shadow: var(--shadow-lg);">
            <div style="font-size: 48px; margin-bottom: 20px; filter: drop-shadow(0 4px 8px rgba(0,0,0,0.2));">🔒</div>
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
                    <span style="font-size: 20px;">⚠️</span>
                    <div style="font-size: 13px; color: var(--text-secondary); line-height: 1.5;">
                        <strong style="color: var(--text-primary); display: block; margin-bottom: 2px;">Zero-Knowledge Cryptographic Privacy</strong>
                        Your vote choice is decoupled from your Student ID in the database using dual-table isolation. Once cast, your choice cannot be linked back to you, and you will receive a secure receipt token to verify your ballot.
                    </div>
                </div>

                <form action="<?= url('/vote/cast') ?>" method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                    <input type="hidden" name="election_id" value="<?php echo $eid; ?>">

                    <div style="display: flex; flex-direction: column; gap: 32px;">
                        <?php foreach ($elec_positions as $pos): ?>
                            <?php 
                            // Filter candidates for this position
                            $pos_candidates = array_filter($elec_candidates, function($c) use ($pos) {
                                return $c['position_id'] == $pos['id'];
                            });
                            
                            // Check if the user has already voted for this position
                            $has_voted = Vote::hasUserVoted($_SESSION['user_id'], $eid, $pos['id']);
                            ?>
                            <div style="border: 1px solid var(--border-color); border-radius: 12px; padding: 24px; background: rgba(0,0,0,0.15);">
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; border-bottom: 1px dashed var(--border-color); padding-bottom: 10px;">
                                    <h3 style="font-family: var(--font-heading); font-size: 18px; font-weight: 700; color: var(--text-primary); margin: 0;"><?php echo esc($pos['name']); ?></h3>
                                    <?php if ($has_voted): ?>
                                        <span style="font-size: 11px; font-weight: 700; text-transform: uppercase; color: rgb(var(--color-success-rgb)); display: flex; align-items: center; gap: 4px;">
                                            ✓ Already Voted
                                        </span>
                                    <?php else: ?>
                                        <span style="font-size: 12px; color: var(--text-muted);">Select 1 candidate</span>
                                    <?php endif; ?>
                                </div>

                                <?php if ($has_voted): ?>
                                    <div style="text-align: center; padding: 20px 0; color: var(--text-muted); font-size: 13px;">
                                        Your ballot for this position has been cast and recorded anonymously.
                                    </div>
                                <?php elseif (empty($pos_candidates)): ?>
                                    <p style="color: var(--text-muted); font-size: 13px;">No approved candidates running for this position.</p>
                                <?php else: ?>
                                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                                        <?php foreach ($pos_candidates as $cand): ?>
                                            <label class="candidate-vote-card" style="position: relative; display: block; background: rgba(255, 255, 255, 0.02); border: 1px solid var(--border-color); border-radius: 12px; padding: 20px; cursor: pointer; transition: transform var(--transition-fast), border-color var(--transition-fast), background var(--transition-fast);">
                                                <input type="radio" name="votes[<?php echo $pos['id']; ?>]" value="<?php echo $cand['id']; ?>" required style="position: absolute; top: 20px; right: 20px; width: 18px; height: 18px; accent-color: rgb(var(--color-secondary-rgb));">
                                                
                                                <div style="padding-right: 32px; display: flex; gap: 16px; align-items: flex-start;">
                                                    <?php if (!empty($cand['photo'])): ?>
                                                        <img src="/Public/uploads/<?php echo esc($cand['photo']); ?>" alt="Photo" style="width: 50px; height: 50px; border-radius: 50%; object-fit: cover; border: 2px solid var(--border-color);">
                                                    <?php else: ?>
                                                        <div style="width: 50px; height: 50px; border-radius: 50%; background: var(--bg-surface-opaque); display: flex; align-items: center; justify-content: center; font-weight: 700; color: var(--text-secondary); border: 2px solid var(--border-color);">
                                                            <?php echo strtoupper(substr($cand['full_name'], 0, 1)); ?>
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
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <?php
                    // Count unvoted positions
                    $unvoted_count = 0;
                    foreach ($elec_positions as $pos) {
                        if (!Vote::hasUserVoted($_SESSION['user_id'], $eid, $pos['id'])) {
                            $unvoted_count++;
                        }
                    }
                    ?>

                    <?php if ($unvoted_count > 0): ?>
                        <div style="display: flex; justify-content: center; margin-top: 32px;">
                            <button type="submit" class="btn btn-primary" style="padding: 12px 36px; font-size: 15px;">Cast Ballot Anonymously</button>
                        </div>
                    <?php endif; ?>
                </form>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<script>
// Highlight candidate cards when selected
document.querySelectorAll('.candidate-vote-card').forEach(card => {
    const radio = card.querySelector('input[type="radio"]');
    if (radio) {
        radio.addEventListener('change', function() {
            // Unhighlight other cards in the same group
            const groupName = this.getAttribute('name');
            document.querySelectorAll(`input[name="${groupName}"]`).forEach(r => {
                r.closest('.candidate-vote-card').style.borderColor = 'var(--border-color)';
                r.closest('.candidate-vote-card').style.background = 'rgba(255,255,255,0.02)';
            });
            
            // Highlight selected card
            if (this.checked) {
                card.style.borderColor = 'rgb(var(--color-secondary-rgb))';
                card.style.background = 'rgba(var(--color-secondary-rgb), 0.05)';
            }
        });
    }
});
</script>
