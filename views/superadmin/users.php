<?php
/**
 * University Election Management Platform (UEMP)
 * Super Admin — Global User Management View
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$error = $_GET['error'] ?? '';
$success = $_GET['success'] ?? '';

// Retrieve filter states
$current_uni = isset($_GET['university_id']) && $_GET['university_id'] !== '' ? (int)$_GET['university_id'] : '';
$current_role = isset($_GET['role_id']) && $_GET['role_id'] !== '' ? (int)$_GET['role_id'] : '';
$current_search = $_GET['search'] ?? '';
$current_page = (int)($_GET['page'] ?? 1);
?>

<style>
.um-header {
    display: flex; justify-content: space-between; align-items: center;
    margin-bottom: 28px; flex-wrap: wrap; gap: 16px;
}
.um-title {
    font-family: var(--font-heading); font-size: 28px; font-weight: 800; margin-bottom: 4px;
}
.um-subtitle {
    color: var(--text-secondary); font-size: 14px;
}

/* Glass Filter Panel */
.um-filter-card {
    background: var(--bg-surface); border: 1px solid var(--border-color);
    border-radius: 14px; padding: 20px; margin-bottom: 24px;
    box-shadow: var(--shadow-sm); backdrop-filter: blur(12px);
}
.filter-form {
    display: grid; grid-template-columns: 2fr 1.5fr 1.5fr auto; gap: 16px; align-items: end;
}

@media (max-width: 992px) {
    .filter-form { grid-template-columns: 1fr 1fr; }
    .filter-form button { grid-column: span 2; }
}
@media (max-width: 576px) {
    .filter-form { grid-template-columns: 1fr; }
    .filter-form button { grid-column: span 1; }
}

/* User Grid Panel */
.users-table-panel {
    background: var(--bg-surface); border: 1px solid var(--border-color);
    border-radius: 14px; overflow-x: auto; box-shadow: var(--shadow-md);
}
.users-table { width: 100%; border-collapse: collapse; font-size: 14px; }
.users-table thead tr { background: rgba(255,255,255,0.02); border-bottom: 1px solid var(--border-color); }
.users-table th { padding: 14px 18px; font-weight: 600; text-align: left; color: var(--text-muted); font-size: 12px; text-transform: uppercase; }
.users-table td { padding: 12px 18px; border-bottom: 1px solid var(--border-color); vertical-align: middle; }
.users-table tbody tr:hover { background: rgba(255,255,255,0.015); }
.users-table tbody tr:last-child td { border-bottom: none; }

.user-meta-info {
    display: flex; align-items: center; gap: 12px;
}
.user-avatar-circle {
    width: 38px; height: 38px; border-radius: 50%; object-fit: cover;
    border: 2px solid var(--border-color); background: rgba(255,255,255,0.05);
}
.user-avatar-placeholder {
    width: 38px; height: 38px; border-radius: 50%;
    background: linear-gradient(135deg, rgb(59, 130, 246), rgb(37, 99, 235));
    color: white; display: flex; align-items: center; justify-content: center;
    font-weight: 700; font-size: 14px; border: 2px solid var(--border-color);
}
.user-display-name { font-weight: 600; color: var(--text-primary); }
.user-display-sub { font-size: 12px; color: var(--text-muted); }

/* Badges */
.badge-role {
    font-weight: 700; font-size: 11px; padding: 3px 8px; border-radius: 12px;
    text-transform: uppercase; letter-spacing: 0.3px; display: inline-block;
}
.badge-role-super_admin { background: rgba(239, 68, 68, 0.12); color: rgb(239, 68, 68); }
.badge-role-university_admin { background: rgba(245, 158, 11, 0.12); color: rgb(245, 158, 11); }
.badge-role-election_commissioner { background: rgba(16, 185, 129, 0.12); color: rgb(16, 185, 129); }
.badge-role-student { background: rgba(59, 130, 246, 0.12); color: rgb(59, 130, 246); }

.badge-status {
    font-weight: 600; font-size: 11px; padding: 2px 8px; border-radius: 20px;
    display: inline-flex; align-items: center; gap: 4px;
}
.badge-status-verified { background: rgba(16, 185, 129, 0.15); color: rgb(52, 211, 153); }
.badge-status-pending { background: rgba(245, 158, 11, 0.15); color: rgb(251, 191, 36); }
.badge-status-suspended { background: rgba(239, 68, 68, 0.15); color: rgb(248, 113, 113); }
.badge-status-rejected { background: rgba(107, 114, 128, 0.15); color: rgb(156, 163, 175); }

/* Action groups */
.action-dropdown {
    position: relative; display: inline-block;
}
.action-trigger-btn {
    background: rgba(255,255,255,0.04); border: 1px solid var(--border-color);
    color: var(--text-primary); border-radius: 6px; padding: 6px 12px;
    font-size: 12px; cursor: pointer; font-weight: 600;
}
.action-trigger-btn:hover { background: rgba(255,255,255,0.08); }

/* Modals */
.modal-overlay {
    position: fixed; inset: 0; padding: 20px;
    background: rgba(0,0,0,0.65); backdrop-filter: blur(8px);
    display: flex; align-items: center; justify-content: center;
    z-index: 2100; opacity: 0; pointer-events: none;
    transition: opacity 0.2s ease;
}
.modal-overlay.active { opacity: 1; pointer-events: auto; }
.modal-card {
    background: var(--bg-surface-opaque); border: 1px solid var(--border-color);
    border-radius: 16px; width: 100%; max-width: 580px;
    max-height: 90vh; overflow-y: auto;
    padding: 28px; box-shadow: var(--shadow-2xl);
    transform: translateY(16px); transition: transform 0.2s ease;
}
.modal-overlay.active .modal-card { transform: translateY(0); }
.modal-header {
    display: flex; justify-content: space-between; align-items: center;
    border-bottom: 1px solid var(--border-color); padding-bottom: 16px;
    margin-bottom: 20px;
}
.modal-title { font-family: var(--font-heading); font-size: 20px; font-weight: 700; color: var(--text-primary); }
.modal-close { background: none; border: none; font-size: 24px; color: var(--text-muted); cursor: pointer; }
.modal-close:hover { color: var(--text-primary); }

.modal-footer {
    display: flex; justify-content: flex-end; gap: 12px;
    border-top: 1px solid var(--border-color); padding-top: 16px;
    margin-top: 24px;
}
</style>

<!-- Page Header -->
<div class="um-header">
    <div>
        <h1 class="um-title" style="display:flex;align-items:center;gap:10px;"><?= uemp_icon('users', 24) ?> Global User Management</h1>
        <p class="um-subtitle">Create, modify, suspend, or delete administrators, commissioners, and students globally.</p>
    </div>
    <button class="btn btn-primary" onclick="openCreateModal()">＋ Create New User</button>
</div>

<!-- Alerts -->
<?php if (!empty($error)): ?>
    <div class="auth-status status-error" style="margin-bottom: 24px; padding: 12px 18px; border-radius: 8px;">
        <span>✕ <?php echo esc(str_replace('_', ' ', $error)); ?></span>
    </div>
<?php endif; ?>
<?php if (!empty($success)): ?>
    <div class="auth-status status-success" style="margin-bottom: 24px; padding: 12px 18px; border-radius: 8px;">
        <span>✓ <?php echo esc(str_replace('_', ' ', $success)); ?></span>
    </div>
<?php endif; ?>

<!-- Filter & Search Bar -->
<div class="um-filter-card">
    <form action="<?= url('/superadmin/users') ?>" method="GET" class="filter-form">
        <div class="form-group" style="margin-bottom: 0;">
            <label for="search" class="form-label" style="font-size: 11px;">Search Identity</label>
            <input type="text" name="search" id="search" class="form-input" placeholder="Name, email, or student ID..." value="<?php echo esc($current_search); ?>">
        </div>
        <div class="form-group" style="margin-bottom: 0;">
            <label for="filter_uni" class="form-label" style="font-size: 11px;">University Tenant</label>
            <select name="university_id" id="filter_uni" class="form-input">
                <option value="">-- All Universities --</option>
                <?php foreach ($universities as $u): ?>
                    <option value="<?php echo $u['id']; ?>" <?php echo $current_uni === (int)$u['id'] ? 'selected' : ''; ?>>
                        <?php echo esc($u['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin-bottom: 0;">
            <label for="filter_role" class="form-label" style="font-size: 11px;">System Role</label>
            <select name="role_id" id="filter_role" class="form-input">
                <option value="">-- All Roles --</option>
                <?php foreach ($roles as $r): ?>
                    <option value="<?php echo $r['id']; ?>" <?php echo $current_role === (int)$r['id'] ? 'selected' : ''; ?>>
                        <?php echo esc(ucwords(str_replace('_', ' ', $r['name']))); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-secondary" style="height: 42px; display: inline-flex; align-items: center; justify-content: center; gap: 8px;">
            <?= uemp_icon('search', 15) ?> Search
        </button>
    </form>
</div>

<!-- Users Table -->
<div class="users-table-panel">
    <?php if (empty($users)): ?>
        <div class="empty-state">
            <div style="color:var(--text-muted); margin-bottom:12px; display:inline-flex;"><?= uemp_icon('search', 36) ?></div>
            <p>No user records found matching the specified filters.</p>
        </div>
    <?php else: ?>
        <table class="users-table">
            <thead>
                <tr>
                    <th>User Identity</th>
                    <th>University Tenant</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Registered</th>
                    <th style="text-align: right;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $user): ?>
                    <tr>
                        <td>
                            <div class="user-meta-info">
                                <?php if (!empty($user['photo'])): ?>
                                    <img src="<?= esc(asset_url('/Public/uploads/' . $user['photo'])) ?>" class="user-avatar-circle" alt="<?= esc($user['full_name']) ?>">
                                <?php else: ?>
                                    <div class="user-avatar-placeholder">
                                        <?php echo esc(mb_strtoupper(mb_substr((string)($user['full_name'] ?? '?'), 0, 1))); ?>
                                    </div>
                                <?php endif; ?>
                                <div>
                                    <div class="user-display-name"><?php echo esc($user['full_name']); ?></div>
                                    <div class="user-display-sub">
                                        ID: <code><?php echo esc($user['student_id']); ?></code> | <?php echo esc($user['email']); ?>
                                    </div>
                                    <?php if ($user['role_name'] === 'student'): ?>
                                        <div style="font-size: 11px; color: var(--text-muted); margin-top: 2px;">
                                            Dept: <?php echo esc($user['department_name'] ?? 'N/A'); ?> | Batch: <?php echo esc($user['batch_name'] ?? 'N/A'); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td style="font-weight: 500;"><?php echo esc($user['university_name']); ?></td>
                        <td>
                            <span class="badge-role badge-role-<?php echo esc($user['role_name']); ?>">
                                <?php echo esc(str_replace('_', ' ', $user['role_name'])); ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge-status badge-status-<?php echo esc($user['status']); ?>">
                                <span style="display:inline-block; width: 6px; height: 6px; border-radius: 50%; background:currentColor;"></span>
                                <?php echo esc(ucfirst($user['status'])); ?>
                            </span>
                        </td>
                        <td style="color: var(--text-muted); font-size: 13px;">
                            <?php echo date('M d, Y', strtotime($user['created_at'])); ?>
                        </td>
                        <td style="text-align: right;">
                            <div style="display: inline-flex; gap: 4px; flex-wrap: wrap; justify-content: flex-end; align-items: center;">
                                <?php if ($user['status'] === 'pending'): ?>
                                    <!-- Verify -->
                                    <form method="POST" action="<?= url('/superadmin/verify_user') ?>" class="inline-form" style="display: inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                        <input type="hidden" name="user_id" value="<?php echo esc((string)$user['id']); ?>">
                                        <button type="submit" class="btn-xs btn-verify" title="Verify user" style="padding: 4px 8px; font-size: 11px; display:inline-flex; align-items:center; gap:3px;"><?= uemp_icon('check', 12) ?> Verify</button>
                                    </form>
                                    <!-- Reject -->
                                    <form method="POST" action="<?= url('/superadmin/reject_user') ?>" class="inline-form" style="display: inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                        <input type="hidden" name="user_id" value="<?php echo esc((string)$user['id']); ?>">
                                        <button type="submit" class="btn-xs btn-reject" title="Reject user" style="padding: 4px 8px; font-size: 11px;"
                                                data-confirm="Reject this registration?" data-confirm-title="Reject User" data-confirm-type="danger">Reject</button>
                                    </form>
                                <?php elseif ($user['status'] === 'verified'): ?>
                                    <!-- Suspend -->
                                    <form method="POST" action="<?= url('/superadmin/suspend_user') ?>" class="inline-form" style="display: inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                        <input type="hidden" name="user_id" value="<?php echo esc((string)$user['id']); ?>">
                                        <button type="submit" class="btn-xs btn-suspend" title="Suspend user" style="padding: 4px 8px; font-size: 11px;"
                                                data-confirm="Suspend this user?" data-confirm-title="Suspend User" data-confirm-type="warning">Suspend</button>
                                    </form>
                                <?php endif; ?>

                                <button type="button" class="btn-xs js-open-edit-user" style="background: rgba(59, 130, 246, 0.15); color: rgb(96, 165, 250); border: 1px solid rgba(59, 130, 246, 0.35); padding: 4px 8px; font-size: 11px; border-radius: 4px; cursor: pointer;" 
                                    data-user="<?= esc(json_encode($user, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)) ?>">
                                    Edit
                                </button>
                                <button type="button" class="btn-xs js-open-password-modal" style="background: rgba(245, 158, 11, 0.15); color: rgb(251, 191, 36); border: 1px solid rgba(245, 158, 11, 0.35); padding: 4px 8px; font-size: 11px; border-radius: 4px; cursor: pointer;" 
                                    data-user-id="<?php echo (int)$user['id']; ?>"
                                    data-user-name="<?php echo esc($user['full_name']); ?>">
                                    Password
                                </button>
                                <form action="<?= url('/superadmin/delete_user') ?>" method="POST" style="display: inline;" data-confirm="Are you sure you want to permanently delete this user account? This cannot be undone." data-confirm-title="Delete User" data-confirm-type="danger">
                                    <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                    <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                    <button type="submit" class="btn-xs btn-delete" style="padding: 4px 8px; font-size: 11px;">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<!-- Pagination -->
<?php if ($total_pages > 1): ?>
    <div style="display: flex; justify-content: center; gap: 8px; margin-top: 24px;">
        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
            <a href="<?= url('/superadmin/users?university_id=' . $current_uni . '&role_id=' . $current_role . '&search=' . urlencode($current_search) . '&page=' . $i) ?>" 
               class="btn-xs <?php echo $current_page === $i ? 'btn-verify' : 'btn-secondary'; ?>" 
               style="padding: 8px 12px; font-weight: 700; text-decoration: none;">
                <?php echo $i; ?>
            </a>
        <?php endfor; ?>
    </div>
<?php endif; ?>

<!-- CREATE USER MODAL -->
<div id="create_modal" class="modal-overlay">
    <div class="modal-card">
        <div class="modal-header">
            <h3 class="modal-title">＋ Create New User Account</h3>
            <button class="modal-close" onclick="closeCreateModal()">&times;</button>
        </div>
        <form action="<?= url('/superadmin/create_user') ?>" method="POST" id="create_form">
            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
            
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                <div class="form-group">
                    <label for="c_uni" class="form-label">University Tenant *</label>
                    <select name="university_id" id="c_uni" class="form-input" required onchange="onUniversityChange(this.value, 'c_dept', 'c_batch', 'c_dept_group', 'c_batch_group')">
                        <option value="">-- Choose University --</option>
                        <?php foreach ($universities as $u): ?>
                            <option value="<?php echo $u['id']; ?>"><?php echo esc($u['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="c_role" class="form-label">System Role *</label>
                    <select name="role_id" id="c_role" class="form-input" required onchange="onRoleChange(this.value, 'c_dept_group', 'c_batch_group', 'c_comm_scope_group')">
                        <?php foreach ($roles as $r): ?>
                            <option value="<?php echo $r['id']; ?>" data-role-name="<?php echo esc($r['name']); ?>" <?php echo ($r['name'] ?? '') === 'student' ? 'selected' : ''; ?>>
                                <?php echo esc(ucwords(str_replace('_', ' ', $r['name']))); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                <div class="form-group">
                    <label for="c_name" class="form-label">Full Name *</label>
                    <input type="text" name="full_name" id="c_name" class="form-input" placeholder="e.g. Mohit Jahan" required>
                </div>
                <div class="form-group">
                    <label for="c_email" class="form-label">Email Address *</label>
                    <input type="email" name="email" id="c_email" class="form-input" placeholder="e.g. name@univ.edu" required>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                <div class="form-group">
                    <label for="c_sid" class="form-label">Student/Staff ID *</label>
                    <input type="text" name="student_id" id="c_sid" class="form-input" placeholder="e.g. 211002035" required>
                </div>
                <div class="form-group">
                    <label for="c_phone" class="form-label">Phone Number</label>
                    <input type="text" name="phone" id="c_phone" class="form-input" placeholder="e.g. +88017000000">
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                <div class="form-group">
                    <label for="c_pass" class="form-label">Password *</label>
                    <div class="password-input-container">
                        <input type="password" name="password" id="c_pass" class="form-input" placeholder="At least 8 chars..." required>
                        <button type="button" class="btn-toggle-password" onclick="togglePasswordVisibility(this)" title="Show password">Show</button>
                    </div>
                </div>
                <div class="form-group">
                    <label for="c_status" class="form-label">Account Status *</label>
                    <select name="status" id="c_status" class="form-input" required>
                        <option value="verified" selected>Verified</option>
                        <option value="pending">Pending</option>
                        <option value="suspended">Suspended</option>
                    </select>
                </div>
            </div>

            <!-- Student specific fields -->
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                <div class="form-group" id="c_dept_group">
                    <label for="c_dept" class="form-label">Department *</label>
                    <select name="department_id" id="c_dept" class="form-input">
                        <option value="">-- Choose Department --</option>
                    </select>
                </div>
                <div class="form-group" id="c_batch_group">
                    <label for="c_batch" class="form-label">Batch *</label>
                    <select name="batch_id" id="c_batch" class="form-input">
                        <option value="">-- Choose Batch --</option>
                    </select>
                </div>
            </div>

            <!-- Commissioner specific fields -->
            <div id="c_comm_scope_group" style="display: none; border-top: 1px dashed var(--border-color); padding-top: 14px; margin-top: 14px;">
                <div class="form-group">
                    <label for="c_comm_scope" class="form-label">Oversight Scope *</label>
                    <select name="commissioner_scope" id="c_comm_scope" class="form-input" onchange="toggleCommDepts('c_comm_scope', 'c_comm_depts_group', 'c_uni', 'c_comm_depts_checkboxes')">
                        <option value="university">University-wide</option>
                        <option value="department">Single Department</option>
                        <option value="combined">Combined Departments</option>
                    </select>
                </div>
                <div class="form-group" id="c_comm_depts_group" style="display: none;">
                    <label class="form-label">Assigned Department(s) *</label>
                    <div id="c_comm_depts_checkboxes" style="max-height: 150px; overflow-y: auto; border: 1px solid var(--border-color); padding: 10px; border-radius: 8px; background: rgba(0,0,0,0.15);">
                        <p style="color: var(--text-muted); font-size: 12px; margin: 0;">Please select a university first...</p>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeCreateModal()">Cancel</button>
                <button type="submit" class="btn btn-primary">Create User</button>
            </div>
        </form>
    </div>
</div>

<!-- EDIT USER MODAL -->
<div id="edit_modal" class="modal-overlay">
    <div class="modal-card">
        <div class="modal-header">
            <h3 class="modal-title" style="display:flex;align-items:center;gap:8px;"><?= uemp_icon('user', 18) ?> Edit User Details</h3>
            <button class="modal-close" onclick="closeEditModal()">&times;</button>
        </div>
        <form action="<?= url('/superadmin/edit_user') ?>" method="POST" id="edit_form">
            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
            <input type="hidden" name="user_id" id="e_uid">

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                <div class="form-group">
                    <label class="form-label">University Tenant</label>
                    <input type="text" id="e_uni_name" class="form-input" style="opacity: 0.7; background: rgba(0,0,0,0.15);" readonly>
                </div>
                <div class="form-group">
                    <label for="e_role" class="form-label">System Role *</label>
                    <select name="role_id" id="e_role" class="form-input" required onchange="onRoleChange(this.value, 'e_dept_group', 'e_batch_group', 'e_comm_scope_group')">
                        <?php foreach ($roles as $r): ?>
                            <option value="<?php echo $r['id']; ?>" data-role-name="<?php echo esc($r['name']); ?>"><?php echo esc(ucwords(str_replace('_', ' ', $r['name']))); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                <div class="form-group">
                    <label for="e_name" class="form-label">Full Name *</label>
                    <input type="text" name="full_name" id="e_name" class="form-input" required>
                </div>
                <div class="form-group">
                    <label for="e_email" class="form-label">Email Address *</label>
                    <input type="email" name="email" id="e_email" class="form-input" required>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                <div class="form-group">
                    <label for="e_sid" class="form-label">Student/Staff ID *</label>
                    <input type="text" name="student_id" id="e_sid" class="form-input" required>
                </div>
                <div class="form-group">
                    <label for="e_phone" class="form-label">Phone Number</label>
                    <input type="text" name="phone" id="e_phone" class="form-input">
                </div>
            </div>

            <div class="form-group">
                <label for="e_status" class="form-label">Account Status *</label>
                <select name="status" id="e_status" class="form-input" required>
                    <option value="verified">Verified</option>
                    <option value="pending">Pending</option>
                    <option value="suspended">Suspended</option>
                    <option value="rejected">Rejected</option>
                </select>
            </div>

            <!-- Student specific fields -->
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                <div class="form-group" id="e_dept_group">
                    <label for="e_dept" class="form-label">Department *</label>
                    <select name="department_id" id="e_dept" class="form-input">
                        <option value="">-- Choose Department --</option>
                    </select>
                </div>
                <div class="form-group" id="e_batch_group">
                    <label for="e_batch" class="form-label">Batch *</label>
                    <select name="batch_id" id="e_batch" class="form-input">
                        <option value="">-- Choose Batch --</option>
                    </select>
                </div>
            </div>

            <input type="hidden" id="e_uid_uni_id">

            <!-- Commissioner specific fields -->
            <div id="e_comm_scope_group" style="display: none; border-top: 1px dashed var(--border-color); padding-top: 14px; margin-top: 14px;">
                <div class="form-group">
                    <label for="e_comm_scope" class="form-label">Oversight Scope *</label>
                    <select name="commissioner_scope" id="e_comm_scope" class="form-input" onchange="toggleCommDepts('e_comm_scope', 'e_comm_depts_group', 'e_uid_uni_id', 'e_comm_depts_checkboxes')">
                        <option value="university">University-wide</option>
                        <option value="department">Single Department</option>
                        <option value="combined">Combined Departments</option>
                    </select>
                </div>
                <div class="form-group" id="e_comm_depts_group" style="display: none;">
                    <label class="form-label">Assigned Department(s) *</label>
                    <div id="e_comm_depts_checkboxes" style="max-height: 150px; overflow-y: auto; border: 1px solid var(--border-color); padding: 10px; border-radius: 8px; background: rgba(0,0,0,0.15);">
                        <p style="color: var(--text-muted); font-size: 12px; margin: 0;">Please select a university first...</p>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeEditModal()">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- PASSWORD MODAL -->
<div id="password_modal" class="modal-overlay">
    <div class="modal-card" style="max-width: 440px;">
        <div class="modal-header">
            <h3 class="modal-title" style="display:flex;align-items:center;gap:8px;"><?= uemp_icon('key', 18) ?> Change Password</h3>
            <button class="modal-close" onclick="closePasswordModal()">&times;</button>
        </div>
        <form action="<?= url('/superadmin/change_password') ?>" method="POST" id="password_form">
            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
            <input type="hidden" name="user_id" id="p_uid">

            <p style="font-size: 13px; color: var(--text-muted); margin-bottom: 16px;">
                Setting new password for user: <strong id="p_name" style="color:var(--text-primary);"></strong>
            </p>

            <div class="form-group">
                <label for="p_pass" class="form-label">New Password *</label>
                <div class="password-input-container">
                    <input type="password" name="password" id="p_pass" class="form-input" placeholder="Min 8 characters, with symbol & number..." required>
                    <button type="button" class="btn-toggle-password" onclick="togglePasswordVisibility(this)" title="Show password">Show</button>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closePasswordModal()">Cancel</button>
                <button type="submit" class="btn btn-primary">Update Password</button>
            </div>
        </form>
    </div>
</div>

<script>
// Toggle commissioner departments checkbox area based on scope selection
function toggleCommDepts(scopeSelectId, deptsGroupId, uniInputId, deptsChksId, selectedDepts = '') {
    const scopeSelect = document.getElementById(scopeSelectId);
    const deptsGroup = document.getElementById(deptsGroupId);
    const uniInput = document.getElementById(uniInputId);
    const deptsChks = document.getElementById(deptsChksId);

    if (!scopeSelect || !deptsGroup || !uniInput || !deptsChks) return;

    const val = scopeSelect.value;
    if (val === 'department' || val === 'combined') {
        deptsGroup.style.display = 'block';
        
        const uniId = uniInput.value;
        if (!uniId) {
            deptsChks.innerHTML = '<p style="color: var(--text-muted); font-size: 12px; margin: 0;">Please select a university first...</p>';
            return;
        }

        deptsChks.innerHTML = '<p style="color: var(--text-muted); font-size: 12px; margin: 0;">Loading departments...</p>';

        fetch("<?= url('/superadmin/get_depts_and_batches?university_id=') ?>" + uniId)
            .then(res => res.json())
            .then(res => {
                if (res.success && res.data.departments && res.data.departments.length > 0) {
                    deptsChks.innerHTML = '';
                    const assignedArray = selectedDepts ? selectedDepts.toString().split(',').map(id => id.trim()) : [];
                    res.data.departments.forEach(dept => {
                        const label = document.createElement('label');
                        label.style.display = 'flex';
                        label.style.alignItems = 'center';
                        label.style.gap = '8px';
                        label.style.marginBottom = '8px';
                        label.style.cursor = 'pointer';
                        label.style.fontSize = '13px';
                        label.style.color = 'var(--text-primary)';

                        const checkbox = document.createElement('input');
                        checkbox.type = 'checkbox';
                        checkbox.name = 'commissioner_departments[]';
                        checkbox.value = dept.id;
                        if (assignedArray.includes(dept.id.toString())) {
                            checkbox.checked = true;
                        }

                        // Limit to single check if single department scope is selected
                        checkbox.addEventListener('change', () => {
                            if (scopeSelect.value === 'department' && checkbox.checked) {
                                deptsChks.querySelectorAll('input[type="checkbox"]').forEach(cb => {
                                    if (cb !== checkbox) cb.checked = false;
                                });
                            }
                        });

                        label.appendChild(checkbox);
                        label.appendChild(document.createTextNode(dept.name));
                        deptsChks.appendChild(label);
                    });
                } else {
                    deptsChks.innerHTML = '<p style="color: var(--text-muted); font-size: 12px; margin: 0;">No departments found for this university.</p>';
                }
            })
            .catch(err => {
                console.error("Failed to load departments:", err);
                deptsChks.innerHTML = '<p style="color: #ef4444; font-size: 12px; margin: 0;">Error loading departments.</p>';
            });
    } else {
        deptsGroup.style.display = 'none';
        deptsChks.innerHTML = '';
    }
}

// Toggle field visibility depending on the user role selected
function onRoleChange(roleId, deptGroupId, batchGroupId, commScopeGroupId = null) {
    const deptGroup = document.getElementById(deptGroupId);
    const batchGroup = document.getElementById(batchGroupId);
    const roleSelectId = (commScopeGroupId && commScopeGroupId.startsWith('c_')) ? 'c_role' : 'e_role';
    const roleSelect = document.getElementById(roleSelectId);
    const selectedOpt = roleSelect ? roleSelect.querySelector(`option[value="${roleId}"]`) : null;
    const roleName = selectedOpt ? (selectedOpt.dataset.roleName || '') : '';
    
    // Only show departments and batches for students.
    if (roleName === 'student') {
        deptGroup.style.display = "block";
        batchGroup.style.display = "block";
        deptGroup.querySelector('select').setAttribute('required', 'required');
        batchGroup.querySelector('select').setAttribute('required', 'required');
    } else {
        deptGroup.style.display = "none";
        batchGroup.style.display = "none";
        deptGroup.querySelector('select').removeAttribute('required');
        batchGroup.querySelector('select').removeAttribute('required');
    }

    if (commScopeGroupId) {
        const commGroup = document.getElementById(commScopeGroupId);
        if (roleName === 'election_commissioner') {
            commGroup.style.display = "block";
            const uniSelectId = commScopeGroupId.startsWith('c_') ? 'c_uni' : 'e_uid_uni_id';
            const scopeSelectId = commScopeGroupId.startsWith('c_') ? 'c_comm_scope' : 'e_comm_scope';
            const deptsGroupId = commScopeGroupId.startsWith('c_') ? 'c_comm_depts_group' : 'e_comm_depts_group';
            const deptsChksId = commScopeGroupId.startsWith('c_') ? 'c_comm_depts_checkboxes' : 'e_comm_depts_checkboxes';
            toggleCommDepts(scopeSelectId, deptsGroupId, uniSelectId, deptsChksId);
        } else {
            commGroup.style.display = "none";
        }
    }
}

// Fetch departments and batches dynamically via AJAX when changing the university context
function onUniversityChange(uniId, deptSelectId, batchSelectId, deptGroupId, batchGroupId, callback = null) {
    const deptSelect = document.getElementById(deptSelectId);
    const batchSelect = document.getElementById(batchSelectId);
    
    // Reset options
    deptSelect.innerHTML = '<option value="">-- Choose Department --</option>';
    batchSelect.innerHTML = '<option value="">-- Choose Batch --</option>';

    if (!uniId) return;

    fetch("<?= url('/superadmin/get_depts_and_batches?university_id=') ?>" + uniId)
        .then(response => response.json())
        .then(res => {
            if (res.success) {
                // Populate departments
                res.data.departments.forEach(d => {
                    const opt = document.createElement('option');
                    opt.value = d.id;
                    opt.textContent = d.name;
                    deptSelect.appendChild(opt);
                });

                // Set up dynamic batches cascade on dept change
                const allBatches = res.data.batches;
                const updateBatches = (deptId) => {
                    batchSelect.innerHTML = '<option value="">-- Choose Batch --</option>';
                    allBatches.filter(b => b.department_id == deptId).forEach(b => {
                        const opt = document.createElement('option');
                        opt.value = b.id;
                        opt.textContent = b.name;
                        batchSelect.appendChild(opt);
                    });
                };

                deptSelect.onchange = (e) => {
                    updateBatches(e.target.value);
                };

                // Store raw batches in window for edit modal dynamic lookup
                window[batchSelectId + '_all_batches'] = allBatches;

                if (callback) callback(res.data);
            } else {
                console.error("Failed to load departments & batches:", res.message);
            }
        })
        .catch(err => {
            console.error("AJAX Error:", err);
        });
}

// Modal open/close actions
function openCreateModal() {
    document.getElementById('create_form').reset();
    document.getElementById('c_dept_group').style.display = "block";
    document.getElementById('c_batch_group').style.display = "block";
    document.getElementById('c_comm_scope_group').style.display = "none";
    document.getElementById('create_modal').classList.add('active');
}
function closeCreateModal() {
    document.getElementById('create_modal').classList.remove('active');
}

function openEditModal(user) {
    document.getElementById('e_uid').value = user.id;
    document.getElementById('e_uni_name').value = user.university_name;
    document.getElementById('e_role').value = user.role_id;
    document.getElementById('e_name').value = user.full_name;
    document.getElementById('e_email').value = user.email;
    document.getElementById('e_sid').value = user.student_id;
    document.getElementById('e_phone').value = user.phone || '';
    document.getElementById('e_status').value = user.status;
    document.getElementById('e_uid_uni_id').value = user.university_id;

    // Trigger role visibility check
    onRoleChange(user.role_id, 'e_dept_group', 'e_batch_group', 'e_comm_scope_group');

    if ((user.role_name || '') === 'election_commissioner') {
        document.getElementById('e_comm_scope').value = user.commissioner_scope || 'university';
        toggleCommDepts('e_comm_scope', 'e_comm_depts_group', 'e_uid_uni_id', 'e_comm_depts_checkboxes', user.commissioner_departments || '');
    }

    // Fetch depts/batches for this university, and preset selections
    onUniversityChange(user.university_id, 'e_dept', 'e_batch', 'e_dept_group', 'e_batch_group', (data) => {
        const deptSelect = document.getElementById('e_dept');
        if (deptSelect && user.department_id) {
            deptSelect.value = String(user.department_id);
        }
        
        // Filter and display batches for this department
        const batchSelect = document.getElementById('e_batch');
        batchSelect.innerHTML = '<option value="">-- Choose Batch --</option>';
        data.batches.filter(b => String(b.department_id) === String(user.department_id)).forEach(b => {
            const opt = document.createElement('option');
            opt.value = String(b.id);
            opt.textContent = b.name;
            batchSelect.appendChild(opt);
        });
        if (user.batch_id) {
            batchSelect.value = String(user.batch_id);
        }
    });

    document.getElementById('edit_modal').classList.add('active');
}
function closeEditModal() {
    document.getElementById('edit_modal').classList.remove('active');
}

function openPasswordModal(id, name) {
    document.getElementById('p_uid').value = id;
    document.getElementById('p_name').textContent = name;
    document.getElementById('p_pass').value = '';
    document.getElementById('password_modal').classList.add('active');
}
function closePasswordModal() {
    document.getElementById('password_modal').classList.remove('active');
}

// Delegated click handlers (prevents inline JS string-breakout XSS)
document.addEventListener('click', function(e) {
    const editBtn = e.target.closest('.js-open-edit-user');
    if (editBtn) {
        try {
            openEditModal(JSON.parse(editBtn.dataset.user || '{}'));
        } catch (err) {
            console.error('Failed to parse user record:', err);
        }
        return;
    }
    const pwdBtn = e.target.closest('.js-open-password-modal');
    if (pwdBtn) {
        openPasswordModal(pwdBtn.dataset.userId, pwdBtn.dataset.userName || '');
    }
    if (e.target.classList.contains('modal-overlay')) {
        e.target.classList.remove('active');
    }
});
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeCreateModal();
        closeEditModal();
        closePasswordModal();
    }
});
</script>
