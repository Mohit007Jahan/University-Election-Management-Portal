<?php
/**
 * University Election Management Platform (UEMP)
 * Election Results and Archives View
 *
 * Receives from UserController:
 *   $result_elections (array of election records)
 *   $vote_results     (array indexed by election_id containing candidate counts)
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$page_title = 'Election Results';
$extra_css = ['auth'];
?>

<div style="max-width: 900px; margin: 0 auto; padding: 20px 0;">
    <div style="margin-bottom: 32px; text-align: center;">
        <h1 style="font-family: var(--font-heading); font-size: 32px; font-weight: 800; margin-bottom: 8px; background: linear-gradient(135deg, var(--text-primary), var(--text-secondary)); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">Election Results & Archives</h1>
        <p style="color: var(--text-secondary); font-size: 15px; max-width: 600px; margin: 0 auto;">Official authenticated vote tallies and candidate outcomes for <?php echo esc($_SESSION['university_name'] ?? 'Your University'); ?>.</p>
    </div>

    <?php if (empty($result_elections)): ?>
        <div style="background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 16px; padding: 48px; text-align: center; box-shadow: var(--shadow-lg);">
            <div style="color:var(--text-muted); margin-bottom:20px;"><?= uemp_icon('ballot', 46) ?></div>
            <h3 style="font-family: var(--font-heading); font-size: 20px; font-weight: 700; color: var(--text-primary); margin-bottom: 8px;">No Published Results</h3>
            <p style="color: var(--text-muted); font-size: 14px; max-width: 450px; margin: 0 auto; line-height: 1.6;">
                There are no published election results currently available. Results are declared here by the Election Commission once voting concludes and audits are completed.
            </p>
        </div>
    <?php else: ?>
        <div style="display: flex; flex-direction: column; gap: 32px;">
            <?php foreach ($result_elections as $election): ?>
                <?php 
                $eid = $election['id'];
                $candidates = $vote_results[$eid] ?? [];
                
                // Group candidates by position
                $grouped_results = [];
                foreach ($candidates as $cand) {
                    $pos_name = $cand['position_name'];
                    $grouped_results[$pos_name][] = $cand;
                }
                ?>
                <div style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 16px; padding: 32px; box-shadow: var(--shadow-md); transition: transform var(--transition-fast);">
                    <!-- Election header -->
                    <div style="display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 1px solid var(--border-color); padding-bottom: 20px; margin-bottom: 24px;">
                        <div>
                            <span style="font-size: 11px; font-weight: 700; text-transform: uppercase; color: rgb(var(--color-accent-rgb)); letter-spacing: 1px; display: block; margin-bottom: 6px;">
                                <?php echo $election['status'] === 'archive' ? 'Archived Election' : 'Official Results'; ?>
                            </span>
                            <h2 style="font-family: var(--font-heading); font-size: 22px; font-weight: 800; color: var(--text-primary); margin: 0;"><?php echo esc($election['title']); ?></h2>
                            <p style="font-size: 13px; color: var(--text-muted); margin: 6px 0 0 0;">Concluded: <?php echo date('M d, Y - h:i A', strtotime($election['end_time'])); ?></p>
                        </div>
                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            <span style="display: inline-block; padding: 4px 12px; font-size: 11px; font-weight: 700; border-radius: 20px; text-transform: uppercase; background: rgba(16, 185, 129, 0.12); color: #10B981; border: 1px solid rgba(16, 185, 129, 0.25);">Authenticated</span>
                            <a href="<?= url('/api/bulletin_board?election_id=' . (int)$eid) ?>" target="_blank" class="btn btn-secondary" style="padding: 4px 10px; font-size: 11px;">Merkle Root</a>
                            <button type="button" onclick="window.print()" class="btn btn-secondary" style="padding: 4px 10px; font-size: 11px;">Print</button>
                        </div>
                    </div>

                    <?php if (empty($grouped_results)): ?>
                        <p style="color: var(--text-muted); font-size: 14px; text-align: center; padding: 20px;">No candidacy or position details recorded for this election.</p>
                    <?php else: ?>
                        <!-- Positions grid -->
                        <div style="display: flex; flex-direction: column; gap: 32px;">
                            <?php foreach ($grouped_results as $position_name => $candidates_list): ?>
                                <?php
                                // Calculate total votes and seat winners / ties respecting maximum_vote_limit
                                $total_votes = 0;
                                $max_seats = max(1, (int)($candidates_list[0]['maximum_vote_limit'] ?? 1));
                                $sorted_scores = [];
                                foreach ($candidates_list as $cand) {
                                    $votes = (int)$cand['votes_count'];
                                    $total_votes += $votes;
                                    $sorted_scores[] = $votes;
                                }
                                rsort($sorted_scores);
                                // Determine cutoff score at seat N (0-indexed: $max_seats - 1)
                                $cutoff_score = $sorted_scores[min($max_seats, count($sorted_scores)) - 1] ?? 0;
                                $strictly_above = 0;
                                $at_cutoff = 0;
                                foreach ($sorted_scores as $sc) {
                                    if ($sc > $cutoff_score) $strictly_above++;
                                    elseif ($sc === $cutoff_score) $at_cutoff++;
                                }
                                $remaining_seats = max(0, $max_seats - $strictly_above);
                                $is_tie_at_cutoff = ($cutoff_score > 0 && $at_cutoff > $remaining_seats);
                                ?>
                                <div style="background: rgba(255,255,255,0.01); border: 1px solid rgba(255,255,255,0.03); border-radius: 12px; padding: 24px;">
                                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; border-bottom: 1px solid rgba(255,255,255,0.05); padding-bottom: 10px;">
                                        <div>
                                            <h3 style="font-family: var(--font-heading); font-size: 17px; font-weight: 700; color: var(--text-primary); margin: 0;"><?php echo esc($position_name); ?></h3>
                                            <?php if ($max_seats > 1): ?>
                                                <span style="font-size: 11px; color: var(--text-muted);">Multi-seat position (<?php echo $max_seats; ?> winners)</span>
                                            <?php endif; ?>
                                        </div>
                                        <span style="font-size: 12px; color: var(--text-secondary); font-weight: 600;">Total Votes: <?php echo $total_votes; ?></span>
                                    </div>

                                    <div style="display: flex; flex-direction: column; gap: 20px;">
                                        <?php foreach ($candidates_list as $cand): ?>
                                            <?php 
                                            $votes = (int)$cand['votes_count'];
                                            $percent = $total_votes > 0 ? round(($votes / $total_votes) * 100, 1) : 0;
                                            $is_elected = ($votes > 0) && ($votes > $cutoff_score || ($votes === $cutoff_score && !$is_tie_at_cutoff));
                                            $is_tied = ($votes > 0 && $votes === $cutoff_score && $is_tie_at_cutoff);
                                            ?>
                                            <div>
                                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                                                    <div style="display: flex; align-items: center; gap: 8px;">
                                                        <span style="font-weight: 600; font-size: 14px; color: var(--text-primary);"><?php echo esc($cand['full_name']); ?></span>
                                                        <?php if ($is_elected): ?>
                                                            <span style="font-size: 10px; font-weight: 700; text-transform: uppercase; background: rgba(245, 158, 11, 0.15); color: rgb(245, 158, 11); padding: 2px 6px; border-radius: 4px; display: inline-flex; align-items: center; gap: 3px; border: 1px solid rgba(245, 158, 11, 0.2);">
                                                                <?= uemp_icon('award', 14) ?> Elected
                                                            </span>
                                                        <?php elseif ($is_tied): ?>
                                                            <span style="font-size: 10px; font-weight: 700; text-transform: uppercase; background: rgba(239, 68, 68, 0.15); color: rgb(239, 68, 68); padding: 2px 6px; border-radius: 4px; display: inline-flex; align-items: center; gap: 3px; border: 1px solid rgba(239, 68, 68, 0.25);">
                                                                <?= uemp_icon('scale', 14) ?> Tied — Runoff Required
                                                            </span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <span style="font-size: 13px; font-weight: 700; color: var(--text-secondary);">
                                                        <?php echo $votes; ?> votes (<?php echo $percent; ?>%)
                                                    </span>
                                                </div>

                                                <!-- Progress bar -->
                                                <div style="background: rgba(255,255,255,0.05); height: 10px; border-radius: 10px; overflow: hidden; display: flex; align-items: center;">
                                                    <div style="height: 100%; border-radius: 10px; width: <?php echo $percent; ?>%; 
                                                        background: <?php echo $is_elected ? 'linear-gradient(90deg, rgb(var(--color-secondary-rgb)), rgb(var(--color-primary-rgb)))' : ($is_tied ? 'linear-gradient(90deg, #F59E0B, #EF4444)' : 'var(--text-muted)'); ?>;
                                                        box-shadow: <?php echo $is_elected ? '0 0 8px rgba(var(--color-secondary-rgb), 0.3)' : 'none'; ?>;
                                                        transition: width 1s cubic-bezier(0.4, 0, 0.2, 1);">
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
