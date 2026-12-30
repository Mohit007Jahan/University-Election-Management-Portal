<?php
/**
 * University Election Management Platform (UEMP)
 * Admin User Management — Real Data View
 *
 * Variables provided by AdminController:
 *   $users              (array of user records, each with role_name)
 *   $pending_count       (int)
 *   $user_status_counts  (array: ['pending'=>X, 'verified'=>Y, 'suspended'=>Z, 'rejected'=>W])
 *
 * $csrf_token is set in header.php via generate_csrf_token()
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$page_title = 'User Management';
$extra_css  = ['admin'];

// Pre-calculate total for "All" tab
$total_count = count($users ?? []);
$status_counts = $user_status_counts ?? [];
?>

<style>
/* ── User Management page-specific styles ── */
.um-heading { margin-bottom: 32px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px; }
.um-heading h1 { font-family: var(--font-heading); font-size: 28px; font-weight: 800; margin-bottom: 6px; }
.um-heading p  { color: var(--text-secondary); font-size: 14px; }

/* Filter tabs */
.filter-tabs {
    display: flex; gap: 4px; flex-wrap: wrap;
    background: var(--bg-surface); border: 1px solid var(--border-color);
    border-radius: 10px; padding: 4px; margin-bottom: 24px;
}
.filter-tab {
    padding: 8px 18px; border-radius: 8px; cursor: pointer;
    font-size: 13px; font-weight: 600; border: none; background: none;
    color: var(--text-muted); transition: all var(--transition-fast);
    display: flex; align-items: center; gap: 6px;
}
.filter-tab:hover { color: var(--text-primary); background: rgba(255,255,255,0.04); }
.filter-tab.active {
    background: rgba(var(--color-secondary-rgb), 0.12);
    color: rgb(var(--color-secondary-rgb));
}
.filter-tab .tab-count {
    font-size: 11px; font-weight: 700; padding: 1px 7px;
    border-radius: 12px; background: rgba(255,255,255,0.08);
}
.filter-tab.active .tab-count {
    background: rgba(var(--color-secondary-rgb), 0.2);
}

/* Search bar */
.um-search-bar {
    background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur));
    border: 1px solid var(--border-color); border-radius: 12px;
    padding: 16px 20px; margin-bottom: 24px;
    display: flex; gap: 14px; align-items: center; flex-wrap: wrap;
}
.um-search-bar .search-input {
    flex: 1; min-width: 240px;
    padding: 10px 14px; background: var(--bg-input);
    border: 1px solid var(--border-color); color: var(--text-primary);
    border-radius: 9px; font-size: 13.5px; outline: none;
    transition: border-color var(--transition-fast), box-shadow var(--transition-fast);
}
.um-search-bar .search-input:focus {
    border-color: rgb(var(--color-secondary-rgb));
    box-shadow: 0 0 0 3px var(--border-focus);
}
.um-search-bar .result-count {
    font-size: 13px; color: var(--text-muted); font-weight: 500;
}

/* Table panel */
.um-panel {
    background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur));
    border: 1px solid var(--border-color); border-radius: 14px;
    overflow: hidden; box-shadow: var(--shadow-md);
}
.um-table { width: 100%; border-collapse: collapse; font-size: 14px; }
.um-table thead tr {
    background: rgba(255,255,255,0.03); border-bottom: 1px solid var(--border-color);
}
.um-table th {
    padding: 14px 18px; font-weight: 600; text-align: left;
    font-size: 12px; text-transform: uppercase; letter-spacing: 0.5px;
    color: var(--text-muted);
}
.um-table td { padding: 12px 18px; border-bottom: 1px solid var(--border-color); vertical-align: middle; }
.um-table tbody tr { transition: background var(--transition-fast); }
.um-table tbody tr:hover { background: rgba(255,255,255,0.02); }
.um-table tbody tr:last-child td { border-bottom: none; }

/* User photo thumbnail */
.user-thumb {
    width: 36px; height: 36px; border-radius: 50%; object-fit: cover;
    border: 2px solid var(--border-color);
}
.user-thumb-placeholder {
    width: 36px; height: 36px; border-radius: 50%;
    background: rgb(var(--color-secondary-rgb)); color: #fff;
    display: flex; align-items: center; justify-content: center;
    font-weight: 700; font-size: 14px;
}

/* Badge */
.badge {
    display: inline-block; padding: 3px 10px; font-size: 11px;
    font-weight: 700; border-radius: 20px; text-transform: uppercase;
    letter-spacing: 0.3px; white-space: nowrap;
}
.badge-success  { background: rgba(16,185,129,0.15); color: rgb(16,185,129); }
.badge-warning  { background: rgba(245,158,11,0.15); color: rgb(245,158,11); }
.badge-danger   { background: rgba(239,68,68,0.15);  color: rgb(239,68,68); }
.badge-info     { background: rgba(37,99,235,0.15);  color: rgb(37,99,235); }
.badge-muted    { background: rgba(156,163,175,0.15); color: rgb(156,163,175); }

/* Action buttons */
.btn-xs {
    display: inline-flex; align-items: center; justify-content: center;
    padding: 5px 10px; font-size: 11px; font-weight: 600;
    border-radius: 6px; cursor: pointer; border: none;
    transition: opacity var(--transition-fast);
}
.btn-xs:hover { opacity: 0.85; }
.btn-verify  { background: rgba(16,185,129,0.12); color: rgb(16,185,129); }
.btn-suspend { background: rgba(245,158,11,0.12); color: rgb(245,158,11); }
.btn-reject  { background: rgba(239,68,68,0.12);  color: rgb(239,68,68); }
.btn-delete  { background: rgba(239,68,68,0.08);  color: rgb(200,50,50); }
.inline-form { display: inline; }

/* Empty state */
.empty-state {
    text-align: center; padding: 40px; color: var(--text-muted); font-size: 14px;
}

/* Responsive */
@media (max-width: 768px) {
    .um-heading { flex-direction: column; align-items: flex-start; }
}
</style>

<!-- Alerts -->
<?php
$error = $_GET['error'] ?? '';
$success = $_GET['success'] ?? '';
?>
<?php if (!empty($error)): ?>
    <div class="auth-status status-error" style="margin-bottom: 24px; padding: 12px 18px; border-radius: 8px; background: rgba(239, 68, 68, 0.1); color: rgb(239, 68, 68); border: 1px solid rgba(239, 68, 68, 0.2); font-size: 14px; font-weight: 500;">
        <span>✕ <?php echo esc(str_replace('_', ' ', $error)); ?></span>
    </div>
<?php endif; ?>
<?php if (!empty($success)): ?>
    <div class="auth-status status-success" style="margin-bottom: 24px; padding: 12px 18px; border-radius: 8px; background: rgba(16, 185, 129, 0.1); color: rgb(16, 185, 129); border: 1px solid rgba(16, 185, 129, 0.2); font-size: 14px; font-weight: 500;">
        <span>✓ <?php echo esc(str_replace('_', ' ', $success)); ?></span>
    </div>
<?php endif; ?>

<!-- ── Page Header ── -->
<div class="um-heading">
    <div>
        <h1><?= uemp_icon('users', 24) ?> User Management</h1>
        <p>Review student registrations, verify accounts, and manage access across the platform.</p>
    </div>
    <div style="display: flex; gap: 12px; align-items: center;">
        <button class="btn btn-secondary" onclick="openCreateModal()" style="height: fit-content; padding: 10px 16px; font-size: 13px; font-weight: 600; border-radius: 8px; cursor: pointer; border: 1px solid var(--border-color); background: rgba(255,255,255,0.05); color: var(--text-primary);">＋ Create User</button>
        <a href="<?= url('/admin/user_management?filter=pending') ?>" class="btn btn-primary" style="text-decoration: none;">
            ⏳ <?php echo esc(number_format($pending_count ?? 0)); ?> Pending
        </a>
    </div>
</div>

<!-- ═══════════════════════════════════════════
     SECTION 1: Status Filter Tabs
     ═══════════════════════════════════════════ -->
<div class="filter-tabs" id="filterTabs">
    <button class="filter-tab active" data-filter="all" type="button">
        All <span class="tab-count"><?php echo esc(number_format($total_count)); ?></span>
    </button>
    <button class="filter-tab" data-filter="pending" type="button">
        Pending <span class="tab-count"><?php echo esc(number_format($status_counts['pending'] ?? 0)); ?></span>
    </button>
    <button class="filter-tab" data-filter="verified" type="button">
        Verified <span class="tab-count"><?php echo esc(number_format($status_counts['verified'] ?? 0)); ?></span>
    </button>
    <button class="filter-tab" data-filter="suspended" type="button">
        Suspended <span class="tab-count"><?php echo esc(number_format($status_counts['suspended'] ?? 0)); ?></span>
    </button>
    <button class="filter-tab" data-filter="rejected" type="button">
        Rejected <span class="tab-count"><?php echo esc(number_format($status_counts['rejected'] ?? 0)); ?></span>
    </button>
</div>

<!-- ═══════════════════════════════════════════
     SECTION 2: Search Bar
     ═══════════════════════════════════════════ -->
<div class="um-search-bar">
    <input type="text" id="userSearch" class="search-input"
           placeholder="Search by name, student ID, or email...">
    <span class="result-count tabular-nums" id="resultCount"><?php echo esc(number_format($total_count)); ?> users</span>
    <a href="<?= url('/admin/export_voters_csv') ?>" class="btn btn-secondary" style="padding: 8px 14px; font-size: 13px; white-space: nowrap;">Export CSV</a>
</div>

<?php
$csv_report = $_SESSION['csv_import_report'] ?? null;
if (is_array($csv_report)) {
    unset($_SESSION['csv_import_report']);
}
?>
<?php if (is_array($csv_report)): ?>
    <div class="surface-card" style="margin-bottom: 20px; padding: 16px 20px; border-left: 3px solid <?= !empty($csv_report['error_count']) ? '#F59E0B' : '#10B981' ?>;">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:8px;">
            <strong style="font-size:14px;">
                <?= !empty($csv_report['dry_run']) ? 'CSV Dry-Run Validation Report' : 'CSV Bulk Import Report' ?>
            </strong>
            <span class="tabular-nums" style="font-size:12.5px; color:var(--text-secondary);">
                Rows: <?= (int)($csv_report['total_rows'] ?? 0) ?> &middot;
                Valid: <?= (int)($csv_report['valid_rows'] ?? 0) ?> &middot;
                <?php if (empty($csv_report['dry_run'])): ?>
                    Created: <?= (int)($csv_report['created'] ?? 0) ?> &middot;
                <?php endif; ?>
                Duplicates Skipped: <?= (int)($csv_report['skipped_duplicate'] ?? 0) ?> &middot;
                Errors: <?= (int)($csv_report['error_count'] ?? 0) ?>
            </span>
        </div>
        <?php if (!empty($csv_report['errors'])): ?>
            <ul style="margin:6px 0 0; padding-left:18px; font-size:12.5px; color:var(--text-secondary); line-height:1.5;">
                <?php foreach ($csv_report['errors'] as $cerr): ?>
                    <li><?= esc($cerr) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
<?php endif; ?>

<details class="surface-card" style="margin-bottom: 20px; padding: 14px 20px;">
    <summary style="cursor:pointer; font-weight:600; font-size:13.5px; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
        <?= uemp_icon('upload', 15) ?> Bulk Import Students (CSV)
        <span style="font-weight:400; font-size:12px; color:var(--text-muted);">Max 2 MB &middot; up to 500 rows &middot; dry-run preview</span>
    </summary>
    <form action="<?= url('/admin/import_voters_csv') ?>" method="POST" enctype="multipart/form-data" style="margin-top:14px; display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:12px; align-items:end;">
        <input type="hidden" name="csrf_token" value="<?= esc($csrf_token) ?>">
        <div class="form-group" style="margin-bottom:0;">
            <label for="csv_file" class="form-label">CSV File</label>
            <input type="file" name="csv_file" id="csv_file" class="form-input" accept=".csv,text/csv" required style="padding:7px 10px; font-size:13px;">
        </div>
        <div class="form-group" style="margin-bottom:0;">
            <label for="initial_status" class="form-label">Initial Account Status</label>
            <select name="initial_status" id="initial_status" class="form-input" style="font-size:13px;">
                <option value="pending" selected>Pending Review (Recommended)</option>
                <option value="verified">Verified Immediately</option>
            </select>
        </div>
        <div style="display:flex; flex-direction:column; gap:6px; font-size:12.5px; color:var(--text-secondary);">
            <label style="display:flex; align-items:center; gap:7px; cursor:pointer;">
                <input type="checkbox" name="dry_run" value="1" checked> Dry-run preview (no DB writes)
            </label>
            <label style="display:flex; align-items:center; gap:7px; cursor:pointer;">
                <input type="checkbox" name="send_welcome" value="1" checked> Queue welcome emails (reset link)
            </label>
        </div>
        <div>
            <button type="submit" class="btn btn-primary" style="width:100%; font-size:13px; padding:9px 14px;">Run CSV Import</button>
        </div>
    </form>
    <p style="margin:10px 0 0; font-size:12px; color:var(--text-muted); line-height:1.5;">
        Required headers: <code>student_id, full_name, email</code>. Optional headers: <code>phone, department, batch</code> (matched to active departments &amp; batches in this university). Imported accounts receive a random strong password and set their own password via Forgot Password.
    </p>
</details>

<!-- ═══════════════════════════════════════════
     SECTION 3: Users Table
     ═══════════════════════════════════════════ -->
<div class="um-panel">
    <?php if (!empty($users)): ?>
        <div style="overflow-x: auto;">
            <table class="um-table">
                <thead>
                    <tr>
                        <th style="width: 50px;"></th>
                        <th>Student ID</th>
                        <th>Full Name</th>
                        <th>Email</th>
                        <th>Department</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Registered</th>
                        <th style="text-align: right;">Actions</th>
                    </tr>
                </thead>
                <tbody id="usersTableBody">
                    <?php foreach ($users as $user): ?>
                        <?php
                            $user_status = $user['status'] ?? 'pending';
                            $status_badge_map = [
                                'pending'   => 'badge-warning',
                                'verified'  => 'badge-success',
                                'suspended' => 'badge-danger',
                                'rejected'  => 'badge-muted',
                            ];
                            $badge_class  = $status_badge_map[$user_status] ?? 'badge-muted';
                            $role_display = ucwords(str_replace('_', ' ', $user['role_name'] ?? 'student'));
                        ?>
                        <tr class="user-row"
                            data-status="<?php echo esc($user_status); ?>"
                            data-search="<?php echo esc(strtolower(($user['student_id'] ?? '') . ' ' . ($user['full_name'] ?? '') . ' ' . ($user['email'] ?? ''))); ?>">

                            <!-- Photo -->
                            <td>
                                <?php if (!empty($user['photo'])): ?>
                                    <img src="<?= esc(asset_url('/Public/uploads/' . $user['photo'])) ?>"
                                         alt="Photo" class="user-thumb">
                                <?php else: ?>
                                    <div class="user-thumb-placeholder">
                                        <?php echo esc(mb_strtoupper(mb_substr((string)($user['full_name'] ?? '?'), 0, 1))); ?>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <!-- Student ID -->
                            <td style="font-weight: 600; font-size: 13px;">
                                <?php echo esc($user['student_id'] ?? '—'); ?>
                            </td>

                            <!-- Full Name -->
                            <td style="font-weight: 600; color: var(--text-primary);">
                                <?php echo esc($user['full_name'] ?? '—'); ?>
                            </td>

                            <!-- Email -->
                            <td style="color: var(--text-secondary); font-size: 13px;">
                                <div><?php echo esc($user['email'] ?? '—'); ?></div>
                                <?php if (!empty($user['email_verified'])): ?>
                                    <span style="font-size: 10.5px; font-weight: 700; color: #10B981;">✓ Email Verified</span>
                                <?php else: ?>
                                    <span style="font-size: 10.5px; font-weight: 600; color: var(--text-muted);">Unverified</span>
                                <?php endif; ?>
                            </td>

                            <!-- Department -->
                            <td><?php echo esc($user['department'] ?? '—'); ?></td>

                            <!-- Role -->
                            <td>
                                <span class="badge badge-info"><?php echo esc($role_display); ?></span>
                            </td>

                            <!-- Status -->
                            <td>
                                <span class="badge <?php echo $badge_class; ?>">
                                    <?php echo esc(ucfirst($user_status)); ?>
                                </span>
                            </td>

                            <!-- Registered Date -->
                            <td style="color: var(--text-muted); font-size: 13px;">
                                <?php echo esc(isset($user['created_at']) ? date('M d, Y', strtotime($user['created_at'])) : '—'); ?>
                            </td>

                            <!-- Actions -->
                            <td style="text-align: right;">
                                <div style="display: inline-flex; gap: 4px; flex-wrap: wrap; justify-content: flex-end;">
                                    <?php if ($user_status === 'pending'): ?>
                                        <!-- Verify -->
                                        <form method="POST" action="<?= url('/admin/verify_user') ?>" class="inline-form">
                                            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                            <input type="hidden" name="user_id" value="<?php echo esc((string)$user['id']); ?>">
                                            <button type="submit" class="btn-xs btn-verify" title="Verify user">✓</button>
                                        </form>
                                        <!-- Reject -->
                                        <form method="POST" action="<?= url('/admin/reject_user') ?>" class="inline-form">
                                            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                            <input type="hidden" name="user_id" value="<?php echo esc((string)$user['id']); ?>">
                                            <button type="submit" class="btn-xs btn-reject" title="Reject user"
                                                    data-confirm="Reject this registration?" data-confirm-title="Reject User" data-confirm-type="danger">✗</button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($user_status === 'verified'): ?>
                                        <!-- Suspend -->
                                        <form method="POST" action="<?= url('/admin/suspend_user') ?>" class="inline-form">
                                            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                            <input type="hidden" name="user_id" value="<?php echo esc((string)$user['id']); ?>">
                                            <button type="submit" class="btn-xs btn-suspend" title="Suspend user"
                                                    data-confirm="Suspend this user?" data-confirm-title="Suspend User" data-confirm-type="warning">⏸</button>
                                        </form>
                                    <?php endif; ?>

                                    <!-- Delete (always available) -->
                                    <form method="POST" action="<?= url('/admin/delete_user') ?>" class="inline-form">
                                        <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                        <input type="hidden" name="user_id" value="<?php echo esc((string)$user['id']); ?>">
                                        <button type="submit" class="btn-xs btn-delete" title="Delete user"
                                                data-confirm="Permanently delete this user? This cannot be undone." data-confirm-title="Delete User" data-confirm-type="danger">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty-state">No users found in the system.</div>
    <?php endif; ?>
</div>

<!-- ═══════════════════════════════════════════
     Client-Side JS: Filter & Search
     ═══════════════════════════════════════════ -->
<script>
(function() {
    'use strict';

    const rows       = document.querySelectorAll('.user-row');
    const tabs       = document.querySelectorAll('.filter-tab');
    const searchBox  = document.getElementById('userSearch');
    const countLabel = document.getElementById('resultCount');

    const initParams = new URLSearchParams(window.location.search);
    const initialFilter = initParams.get('filter');
    let activeFilter = (initialFilter && ['all', 'pending', 'verified', 'suspended', 'rejected'].includes(initialFilter)) ? initialFilter : 'all';

    function applyFilters() {
        const query   = (searchBox.value || '').toLowerCase().trim();
        let visible = 0;

        rows.forEach(function(row) {
            const status   = row.dataset.status;
            const haystack = row.dataset.search;

            const matchesTab    = (activeFilter === 'all' || status === activeFilter);
            const matchesSearch = (!query || haystack.indexOf(query) !== -1);

            if (matchesTab && matchesSearch) {
                row.style.display = '';
                visible++;
            } else {
                row.style.display = 'none';
            }
        });

        countLabel.textContent = visible + ' user' + (visible !== 1 ? 's' : '');
    }

    // Tab click handler
    tabs.forEach(function(tab) {
        tab.addEventListener('click', function() {
            tabs.forEach(function(t) { t.classList.remove('active'); });
            tab.classList.add('active');
            activeFilter = tab.dataset.filter;
            applyFilters();
        });
    });

    // Search input handler (debounced)
    let debounce;
    searchBox.addEventListener('input', function() {
        clearTimeout(debounce);
        debounce = setTimeout(applyFilters, 150);
    });
})();
</script>

<!-- ═══════════════════════════════════════════
     SECTION 4: Create User Modal
     ═══════════════════════════════════════════ -->
<div id="create_modal" class="modal-overlay">
    <div class="modal-card">
        <div class="modal-header">
            <h3 class="modal-title">＋ Create New User</h3>
            <button class="modal-close" onclick="closeCreateModal()">&times;</button>
        </div>
        <form action="<?= url('/admin/create_user') ?>" method="POST" id="create_form">
            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="c_sid" class="form-label">Student ID / Staff ID</label>
                    <input type="text" name="student_id" id="c_sid" class="form-input" placeholder="e.g. CSE-2201" required>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="c_name" class="form-label">Full Name</label>
                    <input type="text" name="full_name" id="c_name" class="form-input" placeholder="e.g. Mohit Jahan" required>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="c_email" class="form-label">Email Address</label>
                    <input type="email" name="email" id="c_email" class="form-input" placeholder="e.g. user@test.com" required>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="c_phone" class="form-label">Phone Number</label>
                    <input type="text" name="phone" id="c_phone" class="form-input" placeholder="e.g. +88017...">
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="c_role" class="form-label">System Role</label>
                    <select name="role_id" id="c_role" class="form-input" onchange="onRoleChange(this.value)" required>
                        <option value="">-- Choose Role --</option>
                        <?php foreach ($roles as $r): ?>
                            <?php 
                            // Only allow Election Commissioner to create university_admin, and both to create student
                            $creator_role = $_SESSION['role_name'] ?? '';
                            if ($creator_role === 'university_admin' && $r['name'] !== 'student') {
                                continue;
                            }
                            ?>
                            <option value="<?php echo $r['id']; ?>" data-role-name="<?php echo esc($r['name']); ?>">
                                <?php echo esc(ucwords(str_replace('_', ' ', $r['name']))); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="c_status" class="form-label">Account Status</label>
                    <select name="status" id="c_status" class="form-input" required>
                        <option value="verified" selected>Verified (Active)</option>
                        <option value="pending">Pending Review</option>
                        <option value="suspended">Suspended</option>
                        <option value="rejected">Rejected</option>
                    </select>
                </div>
            </div>

            <div class="form-group" style="margin-bottom: 16px;">
                <label for="c_pass" class="form-label">Initial Password</label>
                <div class="password-input-container">
                    <input type="password" name="password" id="c_pass" class="form-input" placeholder="Min 8 chars, 1 uppercase, 1 symbol" required>
                    <button type="button" class="btn-toggle-password" onclick="togglePasswordVisibility(this)" title="Show password">Show</button>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                <div class="form-group" id="c_dept_group" style="margin-bottom: 0;">
                    <label for="c_dept" class="form-label">Academic Department</label>
                    <select name="department_id" id="c_dept" class="form-input">
                        <option value="">-- Choose Department --</option>
                        <?php foreach ($departments as $d): ?>
                            <option value="<?php echo $d['id']; ?>"><?php echo esc($d['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" id="c_batch_group" style="margin-bottom: 0;">
                    <label for="c_batch" class="form-label">Student Batch</label>
                    <select name="batch_id" id="c_batch" class="form-input">
                        <option value="">-- Choose Batch --</option>
                    </select>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeCreateModal()">Cancel</button>
                <button type="submit" class="btn btn-primary">Create Account</button>
            </div>
        </form>
    </div>
</div>

<style>
/* Modal overlay styling */
.modal-overlay {
    position: fixed; top: 0; left: 0; right: 0; bottom: 0;
    background: rgba(0,0,0,0.6); backdrop-filter: blur(8px);
    display: flex; align-items: center; justify-content: center;
    z-index: 1000; opacity: 0; pointer-events: none;
    transition: opacity 0.25s ease;
}
.modal-overlay.active { opacity: 1; pointer-events: auto; }
.modal-card {
    background: var(--bg-surface); border: 1px solid var(--border-color);
    border-radius: 16px; width: 100%; max-width: 580px;
    padding: 28px; box-shadow: var(--shadow-2xl);
    transform: translateY(20px); transition: transform 0.25s ease;
    text-align: left;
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
.form-label { display: block; font-size: 12px; font-weight: 600; color: var(--text-secondary); margin-bottom: 6px; text-align: left; }
.form-input {
    width: 100%; padding: 10px 14px; background: rgba(0,0,0,0.15);
    border: 1px solid var(--border-color); color: var(--text-primary);
    border-radius: 8px; font-size: 14px; outline: none;
    transition: border-color var(--transition-fast);
}
.form-input:focus { border-color: rgb(var(--color-secondary-rgb)); }
</style>

<script>
const batchesData = <?php echo json_encode($batches); ?>;

function openCreateModal() {
    document.getElementById('create_form').reset();
    document.getElementById('c_dept_group').style.display = "block";
    document.getElementById('c_batch_group').style.display = "block";
    document.getElementById('create_modal').classList.add('active');
}

function closeCreateModal() {
    document.getElementById('create_modal').classList.remove('active');
}

function onRoleChange(roleId) {
    const deptGroup = document.getElementById('c_dept_group');
    const batchGroup = document.getElementById('c_batch_group');
    const deptSelect = document.getElementById('c_dept');
    const batchSelect = document.getElementById('c_batch');
    const roleSelect = document.getElementById('c_role');
    const selectedOpt = roleSelect ? roleSelect.querySelector(`option[value="${roleId}"]`) : null;
    const roleName = selectedOpt ? (selectedOpt.dataset.roleName || '') : '';

    // If role is Student, display and require Department & Batch selection
    if (roleName === 'student') {
        deptGroup.style.display = "block";
        batchGroup.style.display = "block";
        deptSelect.setAttribute('required', 'required');
        batchSelect.setAttribute('required', 'required');
    } else {
        deptGroup.style.display = "none";
        batchGroup.style.display = "none";
        deptSelect.removeAttribute('required');
        batchSelect.removeAttribute('required');
    }
}

// Cascade batches selection dynamically
document.getElementById('c_dept').addEventListener('change', function() {
    const deptId = this.value;
    const batchSelect = document.getElementById('c_batch');
    batchSelect.innerHTML = '<option value="">-- Choose Batch --</option>';
    if (deptId) {
        batchesData.filter(b => b.department_id == deptId).forEach(b => {
            const opt = document.createElement('option');
            opt.value = b.id;
            opt.textContent = b.name;
            batchSelect.appendChild(opt);
        });
    }
});
</script>
