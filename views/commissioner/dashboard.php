<?php
/**
 * University Election Management Platform (UEMP)
 * Election Commissioner Dashboard View
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$error = $_GET['error'] ?? '';
$success = $_GET['success'] ?? '';
?>

<style>
.dashboard-grid {
    display: grid; grid-template-columns: 1fr; gap: 32px;
}
@media (min-width: 1024px) {
    .dashboard-grid { grid-template-columns: 2fr 1fr; }
}
.comm-card {
    background: var(--bg-surface); border: 1px solid var(--border-color);
    border-radius: 14px; padding: 24px; box-shadow: var(--shadow-md);
    backdrop-filter: blur(var(--glass-blur)); margin-bottom: 24px;
}
.comm-card:last-child { margin-bottom: 0; }
.section-title {
    font-family: var(--font-heading); font-size: 20px; font-weight: 700;
    margin-bottom: 20px; border-bottom: 1px solid var(--border-color);
    padding-bottom: 10px; display: flex; align-items: center; gap: 8px;
    color: var(--text-primary);
}
.verify-panel {
    background: rgba(245, 158, 11, 0.04); border: 1px solid rgba(245, 158, 11, 0.25);
    border-radius: 14px; padding: 28px; margin-bottom: 32px; box-shadow: var(--shadow-lg);
}
.verify-list {
    margin: 20px 0; padding-left: 20px;
}
.verify-list li {
    margin-bottom: 10px; font-size: 14px; color: var(--text-primary);
}
.badge-status {
    padding: 4px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; text-transform: uppercase; white-space: nowrap; display: inline-flex; align-items: center;
}
.badge-draft { background: rgba(107, 114, 128, 0.15); color: #9CA3AF; }
.badge-active { background: rgba(37, 99, 235, 0.15); color: #60A5FA; }
.badge-verification { background: rgba(245, 158, 11, 0.15); color: #FBBF24; }
.badge-published { background: rgba(16, 185, 129, 0.15); color: #34D399; }
.badge-archived { background: rgba(156, 163, 175, 0.1); color: #6B7280; }

.log-item {
    padding: 12px 0; border-bottom: 1px solid var(--border-color); font-size: 13px;
}
.log-item:last-child { border-bottom: none; }
.log-meta {
    display: flex; justify-content: space-between; color: var(--text-muted); font-size: 11px; margin-top: 4px;
}
</style>

<div style="margin-bottom: 32px;">
    <h1 style="font-family: var(--font-heading); font-size: 28px; font-weight: 800; margin-bottom: 6px; display:flex; align-items:center; gap:10px;"><?= uemp_icon('scale', 24) ?> Commissioner Oversight Panel</h1>
    <p style="color: var(--text-secondary); font-size: 14px;">Review tallies, verify audit trails, and release certified results for your university.</p>
</div>

<!-- Alerts -->
<?php if (!empty($error)): ?>
    <div class="auth-status status-error" style="margin-bottom: 24px; padding: 12px 18px; border-radius: 8px; display:flex; align-items:center; gap:8px;">
        <?= uemp_icon('x-circle', 16) ?><span><?php echo esc(str_replace('_', ' ', $error)); ?></span>
    </div>
<?php endif; ?>
<?php if (!empty($success)): ?>
    <div class="auth-status status-success" style="margin-bottom: 24px; padding: 12px 18px; border-radius: 8px; display:flex; align-items:center; gap:8px;">
        <?= uemp_icon('check-circle', 16) ?><span><?php echo esc(str_replace('_', ' ', $success)); ?></span>
    </div>
<?php endif; ?>

<!-- 1. Result Verification & Publication Form Panel (Triggered by verify_election_id parameter) -->
<?php if ($verify_election): ?>
    <div class="verify-panel">
        <h2 style="font-family: var(--font-heading); font-size: 22px; font-weight: 800; color: #F59E0B; margin-bottom: 8px; display: flex; align-items: center; gap: 8px;">
            <?= uemp_icon('alert', 20) ?> Verification &amp; Publication Review
        </h2>
        <p style="font-size: 14px; color: var(--text-secondary); margin-bottom: 24px;">
            You are verifying the results for: <strong><?php echo esc($verify_election['title']); ?></strong>. Please audit the statistics and checklists before publishing.
        </p>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 32px; margin-bottom: 24px;">
            <!-- Tally of Votes -->
            <div>
                <h4 style="font-size: 15px; font-weight: 600; margin-bottom: 12px; border-bottom: 1px solid var(--border-color); padding-bottom: 6px; display:flex; align-items:center; gap:6px;"><?= uemp_icon('vote', 15) ?> Candidate Tallies</h4>
                <?php if (empty($verify_results)): ?>
                    <p style="font-size: 13px; color: var(--text-muted);">No votes cast in this election cycle.</p>
                <?php else: ?>
                    <table style="width: 100%; border-collapse: collapse; font-size: 13px;">
                        <thead>
                            <tr style="border-bottom: 1px solid var(--border-color); color: var(--text-muted);">
                                <th style="padding: 6px 0; text-align: left;">Candidate Name</th>
                                <th style="padding: 6px 0; text-align: left;">Position</th>
                                <th style="padding: 6px 0; text-align: right;">Votes</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($verify_results as $res): ?>
                                <tr style="border-bottom: 1px dashed var(--border-color);">
                                    <td style="padding: 8px 0; font-weight: 600;"><?php echo esc($res['full_name']); ?></td>
                                    <td style="padding: 8px 0;"><?php echo esc($res['position_name']); ?></td>
                                    <td style="padding: 8px 0; text-align: right; font-weight: 700; color: #10B981;"><?php echo (int)$res['votes_count']; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <!-- Turnout Stats & Verification Checklist -->
            <div>
                <h4 style="font-size: 15px; font-weight: 600; margin-bottom: 12px; border-bottom: 1px solid var(--border-color); padding-bottom: 6px; display:flex; align-items:center; gap:6px;"><?= uemp_icon('chart', 15) ?> Participation Metrics</h4>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 20px;">
                    <div style="background: rgba(255,255,255,0.02); padding: 12px; border-radius: 8px; border: 1px solid var(--border-color);">
                        <p style="font-size: 11px; color: var(--text-muted); text-transform: uppercase;">Total Voters</p>
                        <p style="font-size: 18px; font-weight: 700;"><?php echo $verify_turnout['total_voters'] ?? 0; ?></p>
                    </div>
                    <div style="background: rgba(255,255,255,0.02); padding: 12px; border-radius: 8px; border: 1px solid var(--border-color);">
                        <p style="font-size: 11px; color: var(--text-muted); text-transform: uppercase;">Turnout Rate</p>
                        <p style="font-size: 18px; font-weight: 700; color: #2563EB;"><?php echo $verify_turnout['turnout_rate'] ?? 0; ?>%</p>
                    </div>
                </div>

                <h4 style="font-size: 15px; font-weight: 600; margin-bottom: 8px; border-bottom: 1px solid var(--border-color); padding-bottom: 6px; display:flex; align-items:center; gap:6px;"><?= uemp_icon('shield-check', 15) ?> Security Audit Checklist (Live SQL)</h4>
                <?php $audit_checks = $integrity_audit['checks'] ?? []; $audit_passed = !empty($integrity_audit['passed']); ?>
                <ul class="verify-list" style="list-style: none; padding-left: 0;">
                    <?php if (empty($audit_checks)): ?>
                        <li style="color: #F59E0B; display:flex; align-items:center; gap:6px;"><?= uemp_icon('alert', 14) ?> Integrity audit unavailable.</li>
                    <?php else: ?>
                        <?php foreach ($audit_checks as $chk): ?>
                            <li style="color: <?php echo $chk['passed'] ? '#10B981' : '#EF4444'; ?>;">
                                <span style="display:inline-flex; align-items:center; gap:6px;"><?= uemp_icon($chk['passed'] ? 'check-circle' : 'x-circle', 14) ?><strong><?php echo esc($chk['label']); ?></strong></span>
                                <span style="display: block; font-size: 12px; color: var(--text-muted); margin-left: 20px;">
                                    <?php echo esc($chk['detail']); ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </ul>
            </div>
        </div>

        <div style="display: flex; justify-content: flex-end; gap: 16px; border-top: 1px solid var(--border-color); padding-top: 20px;">
            <a href="<?= url('/commissioner/dashboard') ?>" class="btn" style="background: rgba(255,255,255,0.08); color: var(--text-primary); border: 1px solid var(--border-color);">Cancel</a>
            <form action="<?= url('/commissioner/approve_results') ?>" method="POST" style="display: inline;">
                <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                <input type="hidden" name="election_id" value="<?php echo (int)$verify_election['id']; ?>">
                <button type="submit" class="btn" <?php echo $audit_passed ? '' : 'disabled title="Blocked: resolve integrity check failures before certifying"'; ?> style="background: <?php echo $audit_passed ? '#10B981' : '#6B7280'; ?>; color: white; cursor: <?php echo $audit_passed ? 'pointer' : 'not-allowed'; ?>;" <?php echo $audit_passed ? 'data-confirm="Publish these results? This will release the vote tallies to the public." data-confirm-title="Certify & Publish Results" data-confirm-type="warning"' : ''; ?>>
                    <?php echo $audit_passed ? 'Certify & Publish Results' : 'Certification Blocked (Audit Failed)'; ?>
                </button>
            </form>
        </div>
    </div>
<?php endif; ?>

<div class="dashboard-grid">
    <!-- Left Column: Election Management -->
    <div>
        <div class="comm-card">
            <h2 class="section-title" style="display:flex; align-items:center; gap:8px;"><?= uemp_icon('ballot', 18) ?> University Elections</h2>
            
            <?php if (empty($elections)): ?>
                <div style="padding: 48px; text-align: center; color: var(--text-muted);">
                    No elections found for this university tenant.
                </div>
            <?php else: ?>
                <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 14px;">
                    <thead>
                        <tr style="border-bottom: 1px solid var(--border-color); text-align: left; color: var(--text-muted);">
                            <th style="padding: 12px 8px;">Election Title</th>
                            <th style="padding: 12px 8px;">Timeline</th>
                            <th style="padding: 12px 8px;">Status</th>
                            <th style="padding: 12px 8px; text-align: right;">Oversight Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($elections as $elec): ?>
                            <tr style="border-bottom: 1px solid var(--border-color);">
                                <td style="padding: 16px 8px; font-weight: 600; color: var(--text-primary);">
                                    <?php echo esc($elec['title']); ?>
                                </td>
                                <td style="padding: 16px 8px; font-size: 12px; color: var(--text-secondary);">
                                    <div>Starts: <?php echo date('M d, Y H:i', strtotime($elec['start_time'])); ?></div>
                                    <div>Ends: <?php echo date('M d, Y H:i', strtotime($elec['end_time'])); ?></div>
                                </td>
                                <td style="padding: 16px 8px;">
                                    <?php
                                    $status_class = 'badge-draft';
                                    $status_label = $elec['status'];
                                    
                                    if ($elec['status'] === 'voting_period') {
                                        $status_class = 'badge-active';
                                        $status_label = 'Voting Open';
                                    } elseif ($elec['status'] === 'result_verification') {
                                        $status_class = 'badge-verification';
                                        $status_label = 'Tally Verification';
                                    } elseif ($elec['status'] === 'result_publication') {
                                        $status_class = 'badge-published';
                                        $status_label = 'Results Published';
                                    } elseif ($elec['status'] === 'archive') {
                                        $status_class = 'badge-archived';
                                        $status_label = 'Archived';
                                    }
                                    ?>
                                    <span class="badge-status <?php echo $status_class; ?>">
                                        <?php echo esc($status_label); ?>
                                    </span>
                                </td>
                                <td style="padding: 16px 8px; text-align: right; white-space: nowrap;">
                                    <?php if ($elec['status'] === 'result_verification'): ?>
                                        <a href="<?= url('/commissioner/dashboard?verify_election_id=' . $elec['id']) ?>" 
                                           class="btn-xs" style="background: rgba(245, 158, 11, 0.12); color: #F59E0B; padding: 6px 12px; border-radius: 6px; text-decoration: none; font-size: 12px; font-weight: 600;">
                                            Verify Tally
                                        </a>
                                    <?php elseif ($elec['status'] === 'result_publication'): ?>
                                        <span style="color: #10B981; font-size: 12px; font-weight: 600; margin-right: 8px; display:inline-flex; align-items:center; gap:4px;"><?= uemp_icon('check-circle', 13) ?> Certified</span>
                                    <?php else: ?>
                                        <span style="color: var(--text-muted); font-size: 12px;">No actions required</span>
                                    <?php endif; ?>
                                    <?php if (in_array($elec['status'], ['result_verification', 'result_publication', 'archive'], true)): ?>
                                        <a href="<?= url('/commissioner/export_certified_results?election_id=' . (int)$elec['id']) ?>"
                                           class="btn-xs" style="background: rgba(59, 130, 246, 0.12); color: #60A5FA; padding: 6px 10px; border-radius: 6px; text-decoration: none; font-size: 12px; font-weight: 600; margin-left: 6px; display:inline-flex; align-items:center; gap:4px;">
                                            <?= uemp_icon('file-text', 13) ?> CSV
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Right Column: Anomaly Monitor & Security Auditing -->
    <div>
        <div class="comm-card">
            <h2 class="section-title" style="display:flex; align-items:center; gap:8px;"><?= uemp_icon('alert', 18) ?> Anomaly Monitor (24h)</h2>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 12px;">
                <div style="background: rgba(255,255,255,0.02); padding: 12px; border-radius: 8px; border: 1px solid var(--border-color);">
                    <div style="font-size: 11px; color: var(--text-muted); text-transform: uppercase;">New Pending Users</div>
                    <div style="font-size: 20px; font-weight: 700; color: <?php echo (($anomalies['pending_24h'] ?? 0) >= 20) ? '#F59E0B' : 'var(--text-primary)'; ?>;"><?php echo (int)($anomalies['pending_24h'] ?? 0); ?></div>
                </div>
                <div style="background: rgba(255,255,255,0.02); padding: 12px; border-radius: 8px; border: 1px solid var(--border-color);">
                    <div style="font-size: 11px; color: var(--text-muted); text-transform: uppercase;">Security Alerts</div>
                    <div style="font-size: 20px; font-weight: 700; color: <?php echo (($anomalies['security_events'] ?? 0) > 0) ? '#EF4444' : '#10B981'; ?>;"><?php echo (int)($anomalies['security_events'] ?? 0); ?></div>
                </div>
            </div>
            <?php if (!empty($anomalies['ip_clusters'])): ?>
                <div style="font-size: 12px; color: #F59E0B; margin-top: 6px;">
                    <strong>High-frequency IPs:</strong>
                    <ul style="margin: 6px 0 0; padding-left: 18px;">
                        <?php foreach ($anomalies['ip_clusters'] as $ipc): ?>
                            <li><code><?php echo esc($ipc['ip_address']); ?></code> — <?php echo (int)$ipc['cnt']; ?> events</li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php else: ?>
                <div style="font-size: 12px; color: var(--text-muted);">No IP clustering anomalies detected in the last 24 hours.</div>
            <?php endif; ?>
        </div>

        <div class="comm-card">
            <h2 class="section-title" style="display:flex; align-items:center; gap:8px;"><?= uemp_icon('message', 18) ?> Reported Messages</h2>
            <?php if (empty($reported_messages)): ?>
                <p style="font-size: 13px; color: var(--text-muted); margin: 0;">No open message reports for this university.</p>
            <?php else: ?>
                <div style="display: flex; flex-direction: column; gap: 10px;">
                    <?php foreach ($reported_messages as $rep): ?>
                        <div style="padding: 12px; border: 1px solid var(--border-color); border-radius: 10px; background: var(--bg-subtle); font-size: 12.5px;">
                            <div style="font-weight: 600; color: var(--text-primary); margin-bottom: 4px;">Reported by <?php echo esc($rep['reporter_name']); ?></div>
                            <div style="color: var(--text-secondary); margin-bottom: 6px;"><?php echo esc($rep['message_text']); ?></div>
                            <div style="font-size: 11px; color: var(--text-muted); margin-bottom: 8px;">Reason: <?php echo esc($rep['reason']); ?></div>
                            <div style="display: flex; gap: 6px;">
                                <form action="<?= url('/commissioner/resolve_message_report') ?>" method="POST" style="margin: 0;">
                                    <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                    <input type="hidden" name="report_id" value="<?php echo (int)$rep['id']; ?>">
                                    <input type="hidden" name="status" value="reviewed">
                                    <button type="submit" class="btn-xs btn-verify">Mark Reviewed</button>
                                </form>
                                <form action="<?= url('/commissioner/resolve_message_report') ?>" method="POST" style="margin: 0;">
                                    <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                    <input type="hidden" name="report_id" value="<?php echo (int)$rep['id']; ?>">
                                    <input type="hidden" name="status" value="dismissed">
                                    <button type="submit" class="btn-xs">Dismiss</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="comm-card">
            <h2 class="section-title" style="display:flex; align-items:center; gap:8px;"><?= uemp_icon('shield', 18) ?> Security Oversight</h2>
            <p style="font-size: 12px; color: var(--text-secondary); margin-bottom: 16px;">
                Real-time tracking of platform administrative events, login activity, and vote casting logs.
            </p>

            <?php if (empty($recent_logs)): ?>
                <p style="text-align: center; color: var(--text-muted); padding: 24px;">No security logs logged.</p>
            <?php else: ?>
                <div>
                    <?php foreach ($recent_logs as $log): ?>
                        <div class="log-item">
                            <strong style="color: var(--text-primary);"><?php echo esc(str_replace('_', ' ', $log['action'])); ?></strong>
                            <p style="color: var(--text-secondary); margin-top: 2px; font-size: 12px;"><?php echo esc($log['details']); ?></p>
                            <div class="log-meta">
                                <span style="display:inline-flex; align-items:center; gap:4px;"><?= uemp_icon('user', 12) ?> <?php echo esc($log['full_name'] ?: 'System'); ?></span>
                                <span><?php echo date('Y-m-d H:i:s', strtotime($log['created_at'])); ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
