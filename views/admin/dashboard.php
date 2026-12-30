<?php
/**
 * University Election Management Platform (UEMP)
 * Admin Dashboard View
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

// Display success/error messages
$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';
?>

<div class="admin-wrapper">
    <h1 class="admin-page-title">Admin Dashboard</h1>
    <p class="admin-page-subtitle">Welcome back, <?php echo esc($_SESSION['full_name']); ?>. Here's <?php echo esc($_SESSION['university_name'] ?? 'your university'); ?>'s overview.</p>

    <?php if ($success): ?>
        <div class="alert alert-success" style="display:flex;align-items:center;gap:8px;"><?= uemp_icon('check-circle', 16) ?> <?php echo esc(ucwords(str_replace('_', ' ', $success))); ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-error" style="display:flex;align-items:center;gap:8px;"><?= uemp_icon('x-circle', 16) ?> <?php echo esc(ucwords(str_replace('_', ' ', $error))); ?></div>
    <?php endif; ?>

    <!-- Stats Cards -->
    <div class="stats-grid">
        <div class="stat-card primary">
            <span class="stat-icon" style="color:#3B82F6;"><?= uemp_icon('users', 18) ?></span>
            <div class="stat-value"><?php echo (int)($total_users ?? 0); ?></div>
            <div class="stat-label">Total Users</div>
        </div>
        <div class="stat-card warning">
            <span class="stat-icon" style="color:#F59E0B;"><?= uemp_icon('clock', 18) ?></span>
            <div class="stat-value"><?php echo (int)($pending_users ?? 0); ?></div>
            <div class="stat-label">Pending Verifications</div>
        </div>
        <div class="stat-card success">
            <span class="stat-icon" style="color:#10B981;"><?= uemp_icon('user-check', 18) ?></span>
            <div class="stat-value"><?php echo (int)($verified_users ?? 0); ?></div>
            <div class="stat-label">Verified Students</div>
        </div>
        <div class="stat-card info">
            <span class="stat-icon" style="color:#0EA5E9;"><?= uemp_icon('vote', 18) ?></span>
            <div class="stat-value"><?php echo (int)($total_elections ?? 0); ?></div>
            <div class="stat-label">Total Elections</div>
        </div>
        <div class="stat-card accent">
            <span class="stat-icon" style="color:#8B5CF6;"><?= uemp_icon('activity', 18) ?></span>
            <div class="stat-value"><?php echo (int)($active_elections ?? 0); ?></div>
            <div class="stat-label">Active Elections</div>
        </div>
        <div class="stat-card danger">
            <span class="stat-icon" style="color:#EF4444;"><?= uemp_icon('chart', 18) ?></span>
            <div class="stat-value"><?php echo (int)($total_votes ?? 0); ?></div>
            <div class="stat-label">Total Votes Cast</div>
        </div>
    </div>

    <!-- Pending Verifications -->
    <div class="admin-section">
        <div class="admin-section-header">
            <h2 class="admin-section-title" style="display:inline-flex;align-items:center;gap:8px;"><?= uemp_icon('clock', 18) ?> Pending User Verifications</h2>
            <a href="<?= url('/admin/user_management') ?>" class="btn-sm btn-primary-sm" style="display:inline-flex;align-items:center;gap:5px;">View All Users <?= uemp_icon('arrow-right', 13) ?></a>
        </div>

        <?php if (!empty($pending_user_list)): ?>
            <div style="overflow-x: auto;">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Student ID</th>
                            <th>Full Name</th>
                            <th>Email</th>
                            <th>Registered</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pending_user_list as $pu): ?>
                            <tr>
                                <td><strong><?php echo esc($pu['student_id']); ?></strong></td>
                                <td><?php echo esc($pu['full_name']); ?></td>
                                <td><?php echo esc($pu['email']); ?></td>
                                <td><?php echo date('M d, Y', strtotime($pu['created_at'])); ?></td>
                                <td>
                                    <div class="action-group">
                                        <form action="<?= url('/admin/verify_user') ?>" method="POST" class="action-form">
                                            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                            <input type="hidden" name="user_id" value="<?php echo (int)$pu['id']; ?>">
                                            <button type="submit" class="btn-sm btn-verify" style="display:inline-flex;align-items:center;gap:4px;"><?= uemp_icon('check', 13) ?> Verify</button>
                                        </form>
                                        <form action="<?= url('/admin/reject_user') ?>" method="POST" class="action-form">
                                            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                            <input type="hidden" name="user_id" value="<?php echo (int)$pu['id']; ?>">
                                            <button type="submit" class="btn-sm btn-reject" style="display:inline-flex;align-items:center;gap:4px;"><?= uemp_icon('x', 13) ?> Reject</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-state-icon" style="color:#10B981;"><?= uemp_icon('check-circle', 34) ?></div>
                <div class="empty-state-text">No pending verifications</div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Recent Elections -->
    <div class="admin-section">
        <div class="admin-section-header">
            <h2 class="admin-section-title" style="display:inline-flex;align-items:center;gap:8px;"><?= uemp_icon('vote', 18) ?> Recent Elections</h2>
            <a href="<?= url('/admin/election_management') ?>" class="btn-sm btn-primary-sm" style="display:inline-flex;align-items:center;gap:5px;">Manage Elections <?= uemp_icon('arrow-right', 13) ?></a>
        </div>

        <?php if (!empty($recent_elections)): ?>
            <div style="overflow-x: auto;">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Status</th>
                            <th>Start Date</th>
                            <th>End Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_elections as $re): ?>
                            <tr>
                                <td><strong><?php echo esc($re['title']); ?></strong></td>
                                <td><span class="badge badge-<?php echo esc($re['status']); ?>"><?php echo esc(ucwords(str_replace('_', ' ', $re['status']))); ?></span></td>
                                <td><?php echo date('M d, Y H:i', strtotime($re['start_time'])); ?></td>
                                <td><?php echo date('M d, Y H:i', strtotime($re['end_time'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-state-icon" style="color:var(--text-muted);"><?= uemp_icon('inbox', 34) ?></div>
                <div class="empty-state-text">No elections created yet</div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Quick Actions -->
    <div class="admin-section">
        <h2 class="admin-section-title" style="display:inline-flex;align-items:center;gap:8px;"><?= uemp_icon('activity', 18) ?> Quick Actions</h2>
        <div class="quick-actions">
            <a href="<?= url('/admin/election_management') ?>" class="quick-action-btn" style="display:inline-flex;align-items:center;gap:8px;"><?= uemp_icon('ballot', 16) ?> Create Election</a>
            <a href="<?= url('/admin/user_management') ?>" class="quick-action-btn" style="display:inline-flex;align-items:center;gap:8px;"><?= uemp_icon('users', 16) ?> Manage Users</a>
            <a href="<?= url('/admin/academics') ?>" class="quick-action-btn" style="display:inline-flex;align-items:center;gap:8px;"><?= uemp_icon('building', 16) ?> Academic Structure</a>
            <a href="<?= url('/admin/export_voters_csv') ?>" class="quick-action-btn" style="display:inline-flex;align-items:center;gap:8px;"><?= uemp_icon('file-text', 16) ?> Export Voters CSV</a>
            <a href="<?= url('/admin/export_turnout_csv') ?>" class="quick-action-btn" style="display:inline-flex;align-items:center;gap:8px;"><?= uemp_icon('chart', 16) ?> Export Turnout CSV</a>
            <a href="<?= url('/admin/audit_logs') ?>" class="quick-action-btn" style="display:inline-flex;align-items:center;gap:8px;"><?= uemp_icon('shield', 16) ?> Audit Logs</a>
        </div>
    </div>
</div>
