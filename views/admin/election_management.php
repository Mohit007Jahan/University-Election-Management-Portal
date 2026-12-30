<?php
/**
 * University Election Management Platform (UEMP)
 * Admin Election Management — Real Data View
 *
 * Variables provided by AdminController:
 *   $elections    (array of election records)
 *   $positions    (array indexed by election_id)
 *   $applications (array indexed by election_id)
 *
 * $csrf_token is set in header.php via generate_csrf_token()
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$page_title = 'Election Management';
$extra_css  = ['admin'];

// Check success/error alerts
$error = $_GET['error'] ?? '';
$success = $_GET['success'] ?? '';
?>

<style>
/* ── Election Management page-specific styles ── */
.em-container {
    display: grid; grid-template-columns: 320px minmax(0, 1fr); gap: 28px; align-items: start;
}
.em-container > *, .create-card, .election-card { min-width: 0; max-width: 100%; }
.create-card {
    background: var(--bg-surface); border: 1px solid var(--border-color);
    border-radius: 14px; padding: 24px; box-shadow: var(--shadow-md);
}
.elections-list {
    display: flex; flex-direction: column; gap: 24px;
}
.election-card {
    background: var(--bg-surface); border: 1px solid var(--border-color);
    border-radius: 14px; padding: 28px; box-shadow: var(--shadow-sm);
    transition: transform var(--transition-fast), border-color var(--transition-fast);
}
.election-card:hover { border-color: rgba(255,255,255,0.15); }
.card-header-row {
    display: flex; justify-content: space-between; align-items: flex-start;
    border-bottom: 1px solid var(--border-color); padding-bottom: 16px; margin-bottom: 20px;
}
.badge-status {
    padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: 700;
    text-transform: uppercase; border: 1px solid transparent;
}
.status-draft { background: rgba(156,163,175,0.1); color: #9CA3AF; border-color: rgba(156,163,175,0.2); }
.status-registration_open { background: rgba(37,99,235,0.1); color: #3B82F6; border-color: rgba(37,99,235,0.2); }
.status-candidate_application { background: rgba(245,158,11,0.1); color: #F59E0B; border-color: rgba(245,158,11,0.2); }
.status-campaign_period { background: rgba(139,92,246,0.1); color: #8B5CF6; border-color: rgba(139,92,246,0.2); }
.status-voting_period { background: rgba(16,185,129,0.12); color: #10B981; border-color: rgba(16,185,129,0.2); }
.status-result_publication { background: rgba(236,72,153,0.1); color: #EC4899; border-color: rgba(236,72,153,0.2); }
.status-archive { background: rgba(107,114,128,0.1); color: #6B7280; border-color: rgba(107,114,128,0.2); }

.accordion-title {
    font-family: var(--font-heading); font-size: 15px; font-weight: 700;
    color: var(--text-primary); margin-bottom: 12px; display: flex; align-items: center; gap: 8px;
}
.nested-table {
    width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 13px;
}
.nested-table th {
    text-align: left; padding: 10px 14px; color: var(--text-muted); font-weight: 600;
    border-bottom: 1px solid var(--border-color); font-size: 11px; text-transform: uppercase;
}
.nested-table td {
    padding: 10px 14px; border-bottom: 1px solid rgba(255,255,255,0.02); color: var(--text-secondary);
}
</style>
<script>
function toggleScopeInputs(scopeValue, suffix) {
    var deptGroup = document.getElementById("dept-select-group" + suffix);
    var batchGroup = document.getElementById("batch-select-group" + suffix);
    
    if (scopeValue === "department") {
        if (deptGroup) deptGroup.style.display = "block";
        if (batchGroup) batchGroup.style.display = "none";
    } else if (scopeValue === "batch") {
        if (deptGroup) deptGroup.style.display = "none";
        if (batchGroup) batchGroup.style.display = "block";
    } else {
        if (deptGroup) deptGroup.style.display = "none";
        if (batchGroup) batchGroup.style.display = "none";
    }
}
</script>

<div style="margin-bottom: 32px; display: flex; justify-content: space-between; align-items: center;">
    <div>
        <h1 style="font-family: var(--font-heading); font-size: 28px; font-weight: 800; margin-bottom: 6px;">Election Administration</h1>
        <p style="color: var(--text-secondary); font-size: 14px;">Configure digital ballots, modify position limits, review candidate entries, and transition lifecycles.</p>
    </div>
</div>

<!-- Global Alerts -->
<?php if (!empty($error)): ?>
    <div class="auth-status status-error" style="margin-bottom: 24px; padding: 14px 20px; border-radius: 8px; display: flex; align-items: center; gap: 10px; background: rgba(239, 68, 68, 0.1); color: rgb(239, 68, 68); border: 1px solid rgba(239, 68, 68, 0.2);">
        <span style="display:inline-flex;align-items:center;gap:8px;"><?= uemp_icon('x-circle', 16) ?> <?php echo esc(str_replace('_', ' ', $error)); ?></span>
    </div>
<?php endif; ?>

<?php if (!empty($success)): ?>
    <div class="auth-status status-success" style="margin-bottom: 24px; padding: 14px 20px; border-radius: 8px; display: flex; align-items: center; gap: 10px; background: rgba(16, 185, 129, 0.1); color: rgb(16, 185, 129); border: 1px solid rgba(16, 185, 129, 0.2);">
        <span style="display:inline-flex;align-items:center;gap:8px;"><?= uemp_icon('check-circle', 16) ?> <?php echo esc(str_replace('_', ' ', $success)); ?></span>
    </div>
<?php endif; ?>

<div class="em-container">
    <!-- Left Sidebar: Create Election Form -->
    <aside class="create-card">
        <h3 style="font-family: var(--font-heading); font-size: 18px; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 12px; color: var(--text-primary);">New Election</h3>
        <form action="<?= url('/admin/create_election') ?>" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">

            <div class="form-group">
                <label for="title" class="form-label">Election Title</label>
                <input type="text" name="title" id="title" class="form-input" placeholder="e.g. Student Council 2026" required>
            </div>

            <div class="form-group">
                <label for="description" class="form-label">Description</label>
                <textarea name="description" id="description" class="form-input" rows="3" placeholder="General rules & info..." style="resize: vertical;"></textarea>
            </div>

            <div class="form-group">
                <label for="start_time" class="form-label">Start Time</label>
                <input type="datetime-local" name="start_time" id="start_time" class="form-input" required>
            </div>

            <div class="form-group">
                <label for="end_time" class="form-label">End Time</label>
                <input type="datetime-local" name="end_time" id="end_time" class="form-input" required>
            </div>

            <div class="form-group">
                <label for="scope" class="form-label">Voting Scope</label>
                <select name="scope" id="scope-select" class="form-input" onchange="toggleScopeInputs(this.value, '')" required>
                    <option value="university">University Wide (All Students)</option>
                    <option value="department">Specific Departments</option>
                    <option value="batch">Specific Batches</option>
                </select>
            </div>

            <!-- Specific Departments -->
            <div class="form-group" id="dept-select-group" style="display: none;">
                <label class="form-label">Allowed Departments</label>
                <div style="max-height: 120px; overflow-y: auto; border: 1px solid var(--border-color); border-radius: 6px; padding: 8px; display: flex; flex-direction: column; gap: 6px; background: var(--bg-surface-opaque);">
                    <?php foreach ($departments as $d): ?>
                        <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; color: var(--text-secondary); cursor: pointer;">
                            <input type="checkbox" name="allowed_departments[]" value="<?php echo $d['id']; ?>">
                            <?php echo esc($d['name']); ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Specific Batches -->
            <div class="form-group" id="batch-select-group" style="display: none;">
                <label class="form-label">Allowed Batches</label>
                <div style="max-height: 120px; overflow-y: auto; border: 1px solid var(--border-color); border-radius: 6px; padding: 8px; display: flex; flex-direction: column; gap: 6px; background: var(--bg-surface-opaque);">
                    <?php foreach ($batches as $b): ?>
                        <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; color: var(--text-secondary); cursor: pointer;">
                            <input type="checkbox" name="allowed_batches[]" value="<?php echo $b['id']; ?>">
                            <?php echo esc($b['name']) . ' (' . esc($b['dept_name']) . ')'; ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="form-group" style="display: flex; align-items: center; gap: 8px; margin-top: 12px; margin-bottom: 16px;">
                <input type="checkbox" name="prevent_dummy_votes" id="prevent_dummy_votes" value="1" checked style="cursor: pointer;">
                <label for="prevent_dummy_votes" class="form-label" style="margin-bottom: 0; cursor: pointer; font-size: 13px;"><?= uemp_icon('shield', 13) ?> Prevent Dummy Votes</label>
            </div>

            <button type="submit" class="btn btn-primary btn-block" style="margin-top: 10px;">Create Draft</button>
        </form>
    </aside>

    <!-- Right Side: Election Listing with accordion panels -->
    <div class="elections-list">
        <?php if (empty($elections)): ?>
            <div style="background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 12px; padding: 48px; text-align: center;">
                <p style="color: var(--text-muted); margin: 0;">No elections created yet. Use the form on the left to start.</p>
            </div>
        <?php else: ?>
            <?php foreach ($elections as $elec): ?>
                <?php 
                $eid = $elec['id'];
                $elec_positions = $positions[$eid] ?? [];
                $elec_applications = $applications[$eid] ?? [];
                ?>
                <div class="election-card">
                    <!-- Header -->
                    <div class="card-header-row">
                        <div>
                            <h2 style="font-family: var(--font-heading); font-size: 20px; font-weight: 800; color: var(--text-primary); margin-bottom: 6px;"><?php echo esc($elec['title']); ?></h2>
                            <p style="color: var(--text-secondary); font-size: 13px; margin: 0; max-width: 550px;"><?php echo esc($elec['description']); ?></p>
                            <div style="display: flex; gap: 20px; margin-top: 10px; font-size: 12px; color: var(--text-muted);">
                                <span style="display:inline-flex;align-items:center;gap:5px;"><?= uemp_icon('calendar', 13) ?> Start: <?php echo date('M d, Y H:i', strtotime($elec['start_time'])); ?></span>
                                <span>⌛ End: <?php echo date('M d, Y H:i', strtotime($elec['end_time'])); ?></span>
                            </div>
                        </div>

                        <div style="display: flex; flex-direction: column; align-items: flex-end; gap: 8px;">
                            <span class="badge-status status-<?php echo esc($elec['status']); ?>">
                                <?php echo esc(str_replace('_', ' ', $elec['status'])); ?>
                            </span>

                            <!-- Delete form -->
                            <form action="<?= url('/admin/delete_election') ?>" method="POST" data-confirm="Are you sure you want to permanently delete this election? All votes, candidates, and positions will be lost." data-confirm-title="Delete Election" data-confirm-type="danger">
                                <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                <input type="hidden" name="election_id" value="<?php echo $eid; ?>">
                                <button type="submit" style="background: none; border: none; color: rgb(var(--color-danger-rgb)); font-size: 12px; cursor: pointer; text-decoration: underline;">Delete Election</button>
                            </form>
                        </div>
                    </div>

                    <!-- Layout config and transitions -->
                    <div style="background: var(--bg-subtle); border: 1px solid var(--border-color); border-radius: 10px; padding: 14px 16px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                        <!-- Transition lifecycle status -->
                        <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                            <form action="<?= url('/admin/transition_election') ?>" method="POST" style="display: flex; align-items: center; gap: 8px; margin: 0;">
                                <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                <input type="hidden" name="election_id" value="<?php echo $eid; ?>">
                                <label style="font-size: 12px; font-weight: 600; color: var(--text-secondary);">Lifecycle:</label>
                                <select name="new_status" class="form-input" style="width: auto; padding: 6px 10px; font-size: 12px;">
                                    <?php
                                    $statuses = [
                                        'draft' => 'Draft',
                                        'registration_open' => 'Voter Registration',
                                        'candidate_application' => 'Candidate Registration',
                                        'candidate_verification' => 'Candidate Audit',
                                        'campaign_period' => 'Campaign Phase',
                                        'voting_period' => 'Voting Open',
                                        'result_verification' => 'Tally Verification',
                                        'result_publication' => 'Results Published',
                                        'archive' => 'Archived Record'
                                    ];
                                    foreach ($statuses as $val => $lbl) {
                                        $selected = ($elec['status'] === $val) ? 'selected' : '';
                                        echo "<option value='{$val}' {$selected}>{$lbl}</option>";
                                    }
                                    ?>
                                </select>
                                <button type="submit" class="btn btn-secondary" style="padding: 6px 12px; font-size: 12px;">Update</button>
                            </form>
                            
                            <button type="button" onclick="document.getElementById('edit-rules-form-<?= $eid ?>').style.display = document.getElementById('edit-rules-form-<?= $eid ?>').style.display === 'none' ? 'block' : 'none'" class="btn btn-secondary" style="padding: 6px 12px; font-size: 12px;">Rules &amp; Details</button>

                            <?php if (in_array($elec['status'], ['result_verification', 'result_publication', 'archive'], true)): ?>
                                <form action="<?= url('/admin/publish_merkle_root') ?>" method="POST" style="margin: 0;" data-confirm="Publish/update the canonical SHA-256 Merkle root for this election?" data-confirm-title="Publish Merkle Root" data-confirm-type="warning">
                                    <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                    <input type="hidden" name="election_id" value="<?php echo $eid; ?>">
                                    <button type="submit" class="btn btn-primary" style="padding: 6px 12px; font-size: 12px;">Publish Merkle Root</button>
                                </form>
                            <?php endif; ?>
                        </div>

                        <div style="font-size: 12px; color: var(--text-muted); display: flex; align-items: center; gap: 10px;">
                            <span>Scope: <code style="text-transform: uppercase; background: var(--bg-surface); border: 1px solid var(--border-color); padding: 2px 6px; border-radius: 5px; font-size: 11px;"><?php echo esc($elec['scope']); ?></code></span>
                            <span class="tabular-nums">ID: <code><?php echo $eid; ?></code></span>
                        </div>
                    </div>

                    <!-- Edit Rules & Details Form -->
                    <div id="edit-rules-form-<?= $eid ?>" style="display: none; background: var(--bg-subtle); border: 1px solid var(--border-color); border-radius: 10px; padding: 20px; margin-bottom: 24px;">
                        <h4 style="font-family: var(--font-heading); font-size: 15px; font-weight: 700; color: var(--text-primary); margin-bottom: 16px;">Configure Election Rules & Timing</h4>
                        
                        <form action="<?= url('/admin/update_election_rules') ?>" method="POST">
                            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                            <input type="hidden" name="election_id" value="<?php echo $eid; ?>">
                            
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                                <div class="form-group">
                                    <label class="form-label">Election Title</label>
                                    <input type="text" name="title" value="<?php echo esc($elec['title']); ?>" class="form-input" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Voting Scope</label>
                                    <select name="scope" class="form-input" onchange="toggleScopeInputs(this.value, '-<?= $eid ?>')" required>
                                        <option value="university" <?php echo $elec['scope'] === 'university' ? 'selected' : ''; ?>>University Wide (All Students)</option>
                                        <option value="department" <?php echo $elec['scope'] === 'department' ? 'selected' : ''; ?>>Specific Departments</option>
                                        <option value="batch" <?php echo $elec['scope'] === 'batch' ? 'selected' : ''; ?>>Specific Batches</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">Description</label>
                                <textarea name="description" class="form-input" rows="2"><?php echo esc($elec['description']); ?></textarea>
                            </div>
                            
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                                <div class="form-group">
                                    <label class="form-label">Start Time</label>
                                    <input type="datetime-local" name="start_time" value="<?php echo date('Y-m-d\TH:i', strtotime($elec['start_time'])); ?>" class="form-input" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">End Time</label>
                                    <input type="datetime-local" name="end_time" value="<?php echo date('Y-m-d\TH:i', strtotime($elec['end_time'])); ?>" class="form-input" required>
                                </div>
                            </div>

                            <!-- Specific Departments for Edit -->
                            <div class="form-group" id="dept-select-group-<?= $eid ?>" style="display: <?php echo $elec['scope'] === 'department' ? 'block' : 'none'; ?>;">
                                <label class="form-label">Select Allowed Departments</label>
                                <div style="max-height: 120px; overflow-y: auto; border: 1px solid var(--border-color); border-radius: 6px; padding: 8px; display: flex; flex-direction: column; gap: 6px; background: var(--bg-surface-opaque);">
                                    <?php 
                                    $allowed_depts = !empty($elec['allowed_departments']) ? explode(',', $elec['allowed_departments']) : [];
                                    foreach ($departments as $d): 
                                    ?>
                                        <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; color: var(--text-secondary); cursor: pointer;">
                                            <input type="checkbox" name="allowed_departments[]" value="<?php echo $d['id']; ?>" <?php echo in_array($d['id'], $allowed_depts) ? 'checked' : ''; ?>>
                                            <?php echo esc($d['name']); ?>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <!-- Specific Batches for Edit -->
                            <div class="form-group" id="batch-select-group-<?= $eid ?>" style="display: <?php echo $elec['scope'] === 'batch' ? 'block' : 'none'; ?>;">
                                <label class="form-label">Select Allowed Batches</label>
                                <div style="max-height: 120px; overflow-y: auto; border: 1px solid var(--border-color); border-radius: 6px; padding: 8px; display: flex; flex-direction: column; gap: 6px; background: var(--bg-surface-opaque);">
                                    <?php 
                                    $allowed_batches = !empty($elec['allowed_batches']) ? explode(',', $elec['allowed_batches']) : [];
                                    foreach ($batches as $b): 
                                    ?>
                                        <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; color: var(--text-secondary); cursor: pointer;">
                                            <input type="checkbox" name="allowed_batches[]" value="<?php echo $b['id']; ?>" <?php echo in_array($b['id'], $allowed_batches) ? 'checked' : ''; ?>>
                                            <?php echo esc($b['name']) . ' (' . esc($b['dept_name']) . ')'; ?>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 16px;">
                                <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; color: var(--text-secondary); cursor: pointer;">
                                    <input type="checkbox" name="prevent_dummy_votes" value="1" <?php echo $elec['prevent_dummy_votes'] ? 'checked' : ''; ?>>
                                    <?= uemp_icon('shield', 13) ?> Prevent Dummy Votes
                                </label>
                                <div style="display: flex; gap: 8px;">
                                    <button type="button" onclick="document.getElementById('edit-rules-form-<?= $eid ?>').style.display = 'none'" class="btn" style="background: rgba(255,255,255,0.05); color: var(--text-secondary); padding: 8px 16px; font-size: 13px;">Cancel</button>
                                    <button type="submit" class="btn btn-primary" style="padding: 8px 16px; font-size: 13px;">Save Changes</button>
                                </div>
                            </div>
                        </form>
                    </div>

                    <!-- Accordion sections -->
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px;">
                        <!-- Left accordion column: Positions -->
                        <div style="background: var(--bg-subtle); border: 1px solid var(--border-color); border-radius: 10px; padding: 18px;">
                            <h4 class="accordion-title">Positions (<?php echo count($elec_positions); ?>)</h4>
                            
                            <?php if (empty($elec_positions)): ?>
                                <p style="font-size: 12px; color: var(--text-muted); margin-bottom: 16px;">No ballot positions configured.</p>
                            <?php else: ?>
                                <div style="overflow-x: auto;">
                                <table class="nested-table">
                                    <thead>
                                        <tr>
                                            <th>Name</th>
                                            <th>Limit</th>
                                            <th style="text-align: right;">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($elec_positions as $pos): ?>
                                            <tr>
                                                <td><strong><?php echo esc($pos['name']); ?></strong></td>
                                                <td class="tabular-nums"><?php echo (int)$pos['minimum_vote_limit'] . '–' . (int)$pos['maximum_vote_limit']; ?></td>
                                                <td style="text-align: right; white-space: nowrap;">
                                                    <details style="display: inline-block; margin-right: 8px; text-align: left;">
                                                        <summary style="cursor: pointer; color: rgb(var(--color-primary-rgb)); font-size: 11px; font-weight: 600; list-style: none;">Edit</summary>
                                                        <form action="<?= url('/admin/update_position') ?>" method="POST" style="margin-top: 6px; display: flex; flex-direction: column; gap: 6px; width: 170px; background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 8px; padding: 8px;">
                                                            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                                            <input type="hidden" name="position_id" value="<?php echo (int)$pos['id']; ?>">
                                                            <input type="text" name="position_name" value="<?php echo esc($pos['name']); ?>" class="form-input" style="padding: 5px 8px; font-size: 12px;" maxlength="100" required>
                                                            <div style="display: flex; gap: 6px;">
                                                                <input type="number" name="min_votes" value="<?php echo (int)$pos['minimum_vote_limit']; ?>" min="0" class="form-input" style="padding: 5px 6px; font-size: 12px;" required title="Minimum votes">
                                                                <input type="number" name="max_votes" value="<?php echo (int)$pos['maximum_vote_limit']; ?>" min="1" class="form-input" style="padding: 5px 6px; font-size: 12px;" required title="Maximum votes">
                                                            </div>
                                                            <button type="submit" class="btn btn-primary" style="padding: 5px 8px; font-size: 11px;">Save</button>
                                                        </form>
                                                    </details>
                                                    <form action="<?= url('/admin/delete_position') ?>" method="POST" style="display: inline;" data-confirm="Delete this position?" data-confirm-title="Delete Position" data-confirm-type="danger">
                                                        <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                                        <input type="hidden" name="position_id" value="<?php echo (int)$pos['id']; ?>">
                                                        <button type="submit" style="background: none; border: none; color: rgb(var(--color-danger-rgb)); cursor: pointer; font-size: 11px; font-weight: 600;">Remove</button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                                </div>
                            <?php endif; ?>

                            <!-- Add position form inline -->
                            <form action="<?= url('/admin/add_position') ?>" method="POST" style="margin-top: 16px; border-top: 1px solid var(--border-color); padding-top: 14px;">
                                <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                <input type="hidden" name="election_id" value="<?php echo $eid; ?>">
                                
                                <div style="display: flex; gap: 8px; margin-bottom: 8px;">
                                    <input type="text" name="position_name" placeholder="Position e.g. General Secretary" class="form-input" style="padding: 7px 10px; font-size: 12px;" required>
                                </div>
                                <div style="display: flex; gap: 8px;">
                                    <input type="number" name="min_votes" placeholder="Min" class="form-input" style="padding: 7px 8px; font-size: 12px; width: 68px;" value="1" min="0" required title="Min votes (0 = optional)">
                                    <input type="number" name="max_votes" placeholder="Max" class="form-input" style="padding: 7px 8px; font-size: 12px; width: 68px;" value="1" min="1" required title="Max votes">
                                    <button type="submit" class="btn btn-primary" style="padding: 7px 14px; font-size: 12px; flex: 1;">Add Position</button>
                                </div>
                            </form>
                        </div>

                        <!-- Right accordion column: Candidate Applications -->
                        <div style="background: var(--bg-subtle); border: 1px solid var(--border-color); border-radius: 10px; padding: 18px;">
                            <h4 class="accordion-title">Candidates &amp; Applications (<?php echo count($elec_applications); ?>)</h4>
                            
                            <?php if (empty($elec_applications)): ?>
                                <p style="font-size: 12px; color: var(--text-muted);">No student candidate registrations or entries.</p>
                            <?php else: ?>
                                <div style="display: flex; flex-direction: column; gap: 12px; max-height: 280px; overflow-y: auto; padding-right: 4px;">
                                    <?php foreach ($elec_applications as $app): ?>
                                        <div style="background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 8px; padding: 12px;">
                                            <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 6px;">
                                                <div>
                                                    <span style="font-weight: 700; font-size: 13px; color: var(--text-primary);"><?php echo esc($app['full_name']); ?></span>
                                                    <span style="font-size: 10.5px; color: var(--text-muted); display: block;"><?php echo esc($app['student_id']); ?></span>
                                                </div>
                                                <span style="font-size: 11px; font-weight: 600; color: rgb(var(--color-primary-rgb));"><?php echo esc($app['position_name']); ?></span>
                                            </div>
                                            <p style="font-size: 11.5px; color: var(--text-secondary); margin: 4px 0 8px 0; background: var(--bg-subtle); padding: 7px 9px; border-radius: 6px; line-height: 1.45;">
                                                "<?php echo esc($app['manifesto']); ?>"
                                            </p>
                                            
                                            <!-- Action forms -->
                                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                                <span style="font-size: 10px; font-weight: 700; text-transform: uppercase; 
                                                    color: <?php echo $app['status'] === 'approved' ? 'rgb(16,185,129)' : ($app['status'] === 'pending' ? 'rgb(245,158,11)' : 'rgb(239,68,68)'); ?>;">
                                                    <?php echo esc($app['status']); ?>
                                                </span>

                                                <?php if ($app['status'] === 'pending'): ?>
                                                    <div style="display: flex; gap: 6px;">
                                                        <!-- Reject form -->
                                                        <form action="<?= url('/admin/reject_candidate') ?>" method="POST" style="display: inline;" data-prompt="Provide a clear rejection reason for this candidate application:" data-prompt-title="Reject Candidate Application" data-prompt-field="reason" data-prompt-btn="Reject Application">
                                                            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                                            <input type="hidden" name="application_id" value="<?php echo $app['id']; ?>">
                                                            <input type="hidden" name="reason" value="">
                                                            <button type="submit" class="btn" style="background: rgba(239,68,68,0.1); color: rgb(239,68,68); padding: 4px 10px; font-size: 10px;">Reject</button>
                                                        </form>
                                                        <!-- Approve form -->
                                                        <form action="<?= url('/admin/approve_candidate') ?>" method="POST" style="display: inline;">
                                                            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                                            <input type="hidden" name="application_id" value="<?php echo $app['id']; ?>">
                                                            <button type="submit" class="btn" style="background: rgba(16,185,129,0.1); color: rgb(16,185,129); padding: 4px 10px; font-size: 10px;">Approve</button>
                                                        </form>
                                                    </div>
                                                <?php elseif ($app['status'] === 'approved' && !empty($app['candidate_id'])): ?>
                                                    <form action="<?= url('/admin/disqualify_candidate') ?>" method="POST" style="display: inline;" data-prompt="Provide an official disqualification reason (voter notice will be sent):" data-prompt-title="Disqualify Candidate" data-prompt-field="reason" data-prompt-btn="Disqualify">
                                                        <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                                        <input type="hidden" name="candidate_id" value="<?php echo (int)$app['candidate_id']; ?>">
                                                        <input type="hidden" name="reason" value="">
                                                        <button type="submit" class="btn" style="background: rgba(239,68,68,0.1); color: rgb(239,68,68); padding: 4px 10px; font-size: 10px;">Disqualify</button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            
                            <!-- Seed direct candidate form inline -->
                            <form action="<?= url('/admin/create_candidate') ?>" method="POST" enctype="multipart/form-data" style="margin-top: 16px; border-top: 1px dashed var(--border-color); padding-top: 16px;">
                                <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                <input type="hidden" name="election_id" value="<?php echo $eid; ?>">
                                
                                <div style="display: flex; flex-direction: column; gap: 8px;">
                                    <span style="font-size: 12px; font-weight: 700; color: var(--text-secondary); display: block;">Seed Candidate Directly:</span>
                                    
                                    <input type="text" name="student_id" placeholder="Student ID (e.g. 220108001)" class="form-input" style="padding: 6px 12px; font-size: 12px;" required>
                                    
                                    <select name="position_id" class="form-input" style="padding: 6px 12px; font-size: 12px;" required>
                                        <option value="">-- Select Ballot Position --</option>
                                        <?php foreach ($elec_positions as $pos): ?>
                                            <option value="<?php echo $pos['id']; ?>"><?php echo esc($pos['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    
                                    <input type="text" name="manifesto" placeholder="Manifesto/Agenda Description" class="form-input" style="padding: 6px 12px; font-size: 12px;" required>
                                    
                                    <div style="display: flex; gap: 8px; align-items: center;">
                                        <label style="font-size: 11px; color: var(--text-muted); cursor: pointer; display: flex; align-items: center; gap: 4px; border: 1px solid var(--border-color); padding: 4px 8px; border-radius: 4px; background: rgba(255,255,255,0.02);">
                                            <?= uemp_icon('user', 13) ?> Photo
                                            <input type="file" name="photo" accept="image/*" style="display: none;">
                                        </label>
                                        <button type="submit" class="btn btn-primary" style="padding: 6px 14px; font-size: 12px; flex: 1;">Add Nominee</button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Debates & Events section -->
                    <div style="background: rgba(0,0,0,0.1); border: 1px solid var(--border-color); border-radius: 10px; padding: 20px; margin-top: 24px;">
                        <h4 class="accordion-title" style="display:flex;align-items:center;gap:7px;"><?= uemp_icon('megaphone', 15) ?> Scheduled Debates & Events</h4>
                        
                        <?php 
                        $elec_debates = $debates[$eid] ?? [];
                        ?>
                        
                        <?php if (empty($elec_debates)): ?>
                            <p style="font-size: 12px; color: var(--text-muted); margin-bottom: 16px;">No debates scheduled for this election.</p>
                        <?php else: ?>
                            <table class="nested-table" style="margin-bottom: 16px;">
                                <thead>
                                    <tr>
                                        <th>Event Title</th>
                                        <th>Date & Time</th>
                                        <th>Location</th>
                                        <th>Description</th>
                                        <th style="text-align: right;">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($elec_debates as $evt): ?>
                                        <tr>
                                            <td><strong><?php echo esc($evt['title']); ?></strong></td>
                                            <td><?php echo date('M d, Y H:i', strtotime($evt['event_date'])); ?></td>
                                            <td><?php echo esc($evt['location']); ?></td>
                                            <td><span style="font-size: 11px;"><?php echo esc($evt['description']); ?></span></td>
                                            <td style="text-align: right; white-space: nowrap;">
                                                <details style="display: inline-block; margin-right: 8px; text-align: left;">
                                                    <summary style="cursor: pointer; color: rgb(var(--color-primary-rgb)); font-size: 11px; font-weight: 600; list-style: none;">Edit</summary>
                                                    <form action="<?= url('/admin/update_debate') ?>" method="POST" style="margin-top: 6px; display: flex; flex-direction: column; gap: 6px; width: 230px; background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 8px; padding: 10px;">
                                                        <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                                        <input type="hidden" name="debate_id" value="<?php echo (int)$evt['id']; ?>">
                                                        <input type="text" name="title" value="<?php echo esc($evt['title']); ?>" class="form-input" style="padding: 5px 8px; font-size: 12px;" maxlength="150" required placeholder="Title">
                                                        <input type="datetime-local" name="event_date" value="<?php echo esc(date('Y-m-d\TH:i', strtotime($evt['event_date']))); ?>" class="form-input" style="padding: 5px 8px; font-size: 12px;" required>
                                                        <input type="text" name="location" value="<?php echo esc($evt['location']); ?>" class="form-input" style="padding: 5px 8px; font-size: 12px;" maxlength="150" required placeholder="Location">
                                                        <input type="url" name="livestream_url" value="<?php echo esc($evt['livestream_url'] ?? ''); ?>" class="form-input" style="padding: 5px 8px; font-size: 12px;" placeholder="https:// livestream URL (optional)">
                                                        <textarea name="description" class="form-input" rows="2" style="padding: 5px 8px; font-size: 12px;" placeholder="Description"><?php echo esc($evt['description'] ?? ''); ?></textarea>
                                                        <button type="submit" class="btn btn-primary" style="padding: 5px 8px; font-size: 11px;">Save</button>
                                                    </form>
                                                </details>
                                                <form action="<?= url('/admin/delete_debate') ?>" method="POST" style="display: inline;" data-confirm="Delete this debate event?" data-confirm-title="Delete Debate" data-confirm-type="danger">
                                                    <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                                    <input type="hidden" name="debate_id" value="<?php echo $evt['id']; ?>">
                                                    <button type="submit" style="background: none; border: none; color: rgb(var(--color-danger-rgb)); cursor: pointer; font-size: 11px;">Remove</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>

                        <!-- Schedule debate event form inline -->
                        <form action="<?= url('/admin/create_debate') ?>" method="POST" style="border-top: 1px dashed var(--border-color); padding-top: 16px; display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px;">
                            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                            <input type="hidden" name="election_id" value="<?php echo $eid; ?>">
                            
                            <div class="form-group" style="margin-bottom: 0;">
                                <input type="text" name="title" placeholder="Event Title e.g. Presidential Debate" class="form-input" style="padding: 8px 12px; font-size: 12px;" required>
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <input type="datetime-local" name="event_date" class="form-input" style="padding: 8px 12px; font-size: 12px;" required>
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <input type="text" name="location" placeholder="Location e.g. Auditorium/Zoom" class="form-input" style="padding: 8px 12px; font-size: 12px;" required>
                            </div>
                            <div class="form-group" style="grid-column: span 3; margin-bottom: 0; display: flex; gap: 12px; align-items: center;">
                                <input type="text" name="description" placeholder="Brief Description/Agenda (Optional)" class="form-input" style="padding: 8px 12px; font-size: 12px; flex: 1;">
                                <button type="submit" class="btn btn-primary" style="padding: 8px 24px; font-size: 12px; font-weight: 600; white-space: nowrap;">Schedule Debate</button>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
