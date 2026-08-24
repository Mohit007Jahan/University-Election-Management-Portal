<?php
/**
 * University Election Management Platform (UEMP)
 * Admin Election Analytics Dashboard View
 *
 * Receives from AdminController:
 *   $elections (all university elections)
 *   $selected_election_id (currently selected election ID)
 *   $selected_election (currently selected election details)
 *   $turnout_stats (voter turnout statistics)
 *   $dept_stats (participation statistics grouped by department)
 *   $batch_stats (participation statistics grouped by batch)
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$page_title = 'Election Analytics';
$extra_css = ['admin'];
?>

<div style="margin-bottom: 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
    <div>
        <h1 style="font-family: var(--font-heading); font-size: 28px; font-weight: 800; margin: 0; color: var(--text-primary);">Election Analytics & Turnout</h1>
        <p style="color: var(--text-secondary); font-size: 14px; margin-top: 4px;">Track voter participation rates, batch dynamics, and department engagement levels.</p>
    </div>
</div>

<!-- Selection Bar -->
<div style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 12px; padding: 20px; margin-bottom: 32px; display: flex; justify-content: space-between; align-items: center; gap: 16px; box-shadow: var(--shadow-sm);">
    <form action="/admin/analytics" method="GET" style="display: flex; align-items: center; gap: 12px;">
        <label for="election_id" style="font-size: 14px; font-weight: 600; color: var(--text-secondary);">Select Election:</label>
        <select name="election_id" id="election_id" onchange="this.form.submit()" style="background: rgba(0,0,0,0.2); border: 1px solid var(--border-color); color: var(--text-primary); padding: 8px 16px; border-radius: 8px; font-size: 14px; cursor: pointer; outline: none;">
            <?php foreach ($elections as $elec): ?>
                <option value="<?php echo $elec['id']; ?>" <?php echo $elec['id'] == $selected_election_id ? 'selected' : ''; ?>>
                    <?php echo esc($elec['title']); ?> (<?php echo esc(ucwords(str_replace('_', ' ', $elec['status']))); ?>)
                </option>
            <?php endforeach; ?>
        </select>
    </form>
</div>

<?php if (!$selected_election): ?>
    <div style="background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 16px; padding: 48px; text-align: center; box-shadow: var(--shadow-lg);">
        <h3 style="font-family: var(--font-heading); font-size: 20px; font-weight: 700; color: var(--text-primary); margin-bottom: 8px;">No Election Selected</h3>
        <p style="color: var(--text-muted); font-size: 14px;">Please select or create an election to view turnout metrics.</p>
    </div>
<?php else: ?>
    <!-- Turnout Stats Row -->
    <div style="display: grid; grid-template-columns: 1fr 2fr; gap: 32px; margin-bottom: 32px; align-items: start;">
        <!-- Circular Progress Turnout Card -->
        <div style="background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 16px; padding: 28px; text-align: center; box-shadow: var(--shadow-sm);">
            <h3 style="font-family: var(--font-heading); font-size: 16px; font-weight: 700; color: var(--text-primary); margin-bottom: 24px; text-transform: uppercase; letter-spacing: 0.5px;">Voter Turnout Rate</h3>
            
            <?php
            $rate = $turnout_stats['turnout_rate'];
            $radius = 70;
            $circumference = 2 * M_PI * $radius;
            $offset = $circumference - ($rate / 100) * $circumference;
            ?>

            <div style="position: relative; width: 180px; height: 180px; margin: 0 auto 20px auto; display: flex; align-items: center; justify-content: center;">
                <svg width="180" height="180" viewBox="0 0 180 180" style="transform: rotate(-90deg);">
                    <!-- Track circle -->
                    <circle cx="90" cy="90" r="<?php echo $radius; ?>" fill="transparent" stroke="rgba(255,255,255,0.05)" stroke-width="12"></circle>
                    <!-- Progress circle -->
                    <circle cx="90" cy="90" r="<?php echo $radius; ?>" fill="transparent" stroke="url(#turnoutGrad)" stroke-width="12" 
                            stroke-dasharray="<?php echo $circumference; ?>" 
                            stroke-dashoffset="<?php echo $offset; ?>"
                            stroke-linecap="round"
                            style="transition: stroke-dashoffset 1s ease-out;"></circle>
                    
                    <defs>
                        <linearGradient id="turnoutGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                            <stop offset="0%" stop-color="rgb(var(--color-primary-rgb))"></stop>
                            <stop offset="100%" stop-color="rgb(var(--color-secondary-rgb))"></stop>
                        </linearGradient>
                    </defs>
                </svg>
                <div style="position: absolute; text-align: center;">
                    <span style="font-size: 36px; font-weight: 800; color: var(--text-primary); font-family: var(--font-heading); display: block;"><?php echo $rate; ?>%</span>
                    <span style="font-size: 11px; color: var(--text-muted); font-weight: 700; text-transform: uppercase;">Turnout</span>
                </div>
            </div>

            <div style="display: flex; justify-content: space-around; font-size: 14px; border-top: 1px solid var(--border-color); padding-top: 16px; margin-top: 8px;">
                <div>
                    <span style="color: var(--text-muted); display: block; font-size: 11px; text-transform: uppercase;">Total Voted</span>
                    <strong style="color: var(--text-primary); font-size: 16px;"><?php echo $turnout_stats['voted_count']; ?></strong>
                </div>
                <div>
                    <span style="color: var(--text-muted); display: block; font-size: 11px; text-transform: uppercase;">Eligible Voters</span>
                    <strong style="color: var(--text-primary); font-size: 16px;"><?php echo $turnout_stats['total_voters']; ?></strong>
                </div>
            </div>
        </div>

        <!-- Details Dashboard cards -->
        <div style="display: flex; flex-direction: column; gap: 32px;">
            <!-- Faculty statistics -->
            <div style="background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 16px; padding: 28px; box-shadow: var(--shadow-sm);">
                <h3 style="font-family: var(--font-heading); font-size: 16px; font-weight: 700; color: var(--text-primary); margin-bottom: 20px; text-transform: uppercase; letter-spacing: 0.5px;">Faculty-Wise Participation</h3>
                
                <?php if (empty($faculty_stats)): ?>
                    <p style="color: var(--text-muted); font-size: 13px; text-align: center;">No faculty statistics recorded.</p>
                <?php else: ?>
                    <div style="display: flex; flex-direction: column; gap: 16px;">
                        <?php foreach ($faculty_stats as $fac): ?>
                            <?php 
                            $tot = (int)$fac['total_students'];
                            $voted = (int)$fac['voted_students'];
                            $pct = $tot > 0 ? round(($voted / $tot) * 100, 1) : 0;
                            ?>
                            <div>
                                <div style="display: flex; justify-content: space-between; font-size: 13px; margin-bottom: 6px; font-weight: 600;">
                                    <span style="color: var(--text-primary);"><?php echo esc($fac['faculty_name']); ?></span>
                                    <span style="color: var(--text-secondary);"><?php echo $voted; ?> / <?php echo $tot; ?> students (<?php echo $pct; ?>%)</span>
                                </div>
                                <div style="height: 8px; background: rgba(255,255,255,0.05); border-radius: 4px; overflow: hidden; display: flex; align-items: center;">
                                    <div style="height: 100%; border-radius: 4px; width: <?php echo $pct; ?>%; background: linear-gradient(90deg, #10B981, #34D399);"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Department statistics -->
            <div style="background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 16px; padding: 28px; box-shadow: var(--shadow-sm);">
                <h3 style="font-family: var(--font-heading); font-size: 16px; font-weight: 700; color: var(--text-primary); margin-bottom: 20px; text-transform: uppercase; letter-spacing: 0.5px;">Department-Wise Participation</h3>
                
                <?php if (empty($dept_stats)): ?>
                    <p style="color: var(--text-muted); font-size: 13px; text-align: center;">No department statistics recorded.</p>
                <?php else: ?>
                    <div style="display: flex; flex-direction: column; gap: 16px;">
                        <?php foreach ($dept_stats as $dept): ?>
                            <?php 
                            $tot = (int)$dept['total_students'];
                            $voted = (int)$dept['voted_students'];
                            $pct = $tot > 0 ? round(($voted / $tot) * 100, 1) : 0;
                            ?>
                            <div>
                                <div style="display: flex; justify-content: space-between; font-size: 13px; margin-bottom: 6px; font-weight: 600;">
                                    <span style="color: var(--text-primary);"><?php echo esc($dept['department_name']); ?></span>
                                    <span style="color: var(--text-secondary);"><?php echo $voted; ?> / <?php echo $tot; ?> students (<?php echo $pct; ?>%)</span>
                                </div>
                                <div style="height: 8px; background: rgba(255,255,255,0.05); border-radius: 4px; overflow: hidden; display: flex; align-items: center;">
                                    <div style="height: 100%; border-radius: 4px; width: <?php echo $pct; ?>%; background: linear-gradient(90deg, rgb(var(--color-primary-rgb)), rgb(var(--color-secondary-rgb)));"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Batch statistics -->
            <div style="background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 16px; padding: 28px; box-shadow: var(--shadow-sm);">
                <h3 style="font-family: var(--font-heading); font-size: 16px; font-weight: 700; color: var(--text-primary); margin-bottom: 20px; text-transform: uppercase; letter-spacing: 0.5px;">Academic Batch Turnout</h3>
                
                <?php if (empty($batch_stats)): ?>
                    <p style="color: var(--text-muted); font-size: 13px; text-align: center;">No batch statistics recorded.</p>
                <?php else: ?>
                    <div style="display: flex; flex-direction: column; gap: 16px;">
                        <?php foreach ($batch_stats as $batch): ?>
                            <?php 
                            $tot = (int)$batch['total_students'];
                            $voted = (int)$batch['voted_students'];
                            $pct = $tot > 0 ? round(($voted / $tot) * 100, 1) : 0;
                            ?>
                            <div>
                                <div style="display: flex; justify-content: space-between; font-size: 13px; margin-bottom: 6px; font-weight: 600;">
                                    <span style="color: var(--text-primary);"><?php echo esc($batch['batch_name']); ?></span>
                                    <span style="color: var(--text-secondary);"><?php echo $voted; ?> / <?php echo $tot; ?> students (<?php echo $pct; ?>%)</span>
                                </div>
                                <div style="height: 8px; background: rgba(255,255,255,0.05); border-radius: 4px; overflow: hidden; display: flex; align-items: center;">
                                    <div style="height: 100%; border-radius: 4px; width: <?php echo $pct; ?>%; background: linear-gradient(90deg, rgb(var(--color-secondary-rgb)), rgb(var(--color-primary-rgb)));"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>
