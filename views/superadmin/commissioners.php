<?php
/**
 * University Election Management Platform (UEMP)
 * Super Admin — Manage Commissioners View
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$error = $_GET['error'] ?? '';
$success = $_GET['success'] ?? '';
?>

<style>
.sa-container {
    display: grid; grid-template-columns: 350px 1fr; gap: 32px; align-items: start;
}
.sa-card {
    background: var(--bg-surface); border: 1px solid var(--border-color);
    border-radius: 14px; padding: 24px; box-shadow: var(--shadow-md);
    backdrop-filter: blur(var(--glass-blur));
}
.sa-table-panel {
    background: var(--bg-surface); border: 1px solid var(--border-color);
    border-radius: 14px; overflow: hidden; box-shadow: var(--shadow-sm);
    backdrop-filter: blur(var(--glass-blur));
}
.sa-table { width: 100%; border-collapse: collapse; font-size: 14px; }
.sa-table thead tr { background: rgba(255,255,255,0.03); border-bottom: 1px solid var(--border-color); }
.sa-table th { padding: 14px 18px; font-weight: 600; text-align: left; color: var(--text-muted); font-size: 12px; text-transform: uppercase; }
.sa-table td { padding: 12px 18px; border-bottom: 1px solid var(--border-color); vertical-align: middle; }
.sa-table tbody tr:hover { background: rgba(255,255,255,0.02); }
</style>

<div style="margin-bottom: 32px;">
    <h1 style="font-family: var(--font-heading); font-size: 28px; font-weight: 800; margin-bottom: 6px; display:flex; align-items:center; gap:10px;"><?= uemp_icon('scale', 24) ?> Manage Commissioners</h1>
    <p style="color: var(--text-secondary); font-size: 14px;">Deploy and manage independent Election Commissioners to supervise tenant university elections.</p>
</div>

<!-- Alerts -->
<?php if (!empty($error)): ?>
    <div class="auth-status status-error" style="margin-bottom: 24px; padding: 12px 18px; border-radius: 8px;">
        <span style="display:inline-flex;align-items:center;gap:8px;"><?= uemp_icon('x-circle', 16) ?> <?php echo esc(str_replace('_', ' ', $error)); ?></span>
    </div>
<?php endif; ?>
<?php if (!empty($success)): ?>
    <div class="auth-status status-success" style="margin-bottom: 24px; padding: 12px 18px; border-radius: 8px;">
        <span style="display:inline-flex;align-items:center;gap:8px;"><?= uemp_icon('check-circle', 16) ?> <?php echo esc(str_replace('_', ' ', $success)); ?></span>
    </div>
<?php endif; ?>

<div class="sa-container">
    <!-- Create Commissioner Card -->
    <aside class="sa-card">
        <h3 style="font-family: var(--font-heading); font-size: 18px; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 12px; color: var(--text-primary);">New Commissioner</h3>
        <form action="<?= url('/superadmin/create_commissioner') ?>" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">

            <div class="form-group">
                <label for="university_id" class="form-label">Assign University</label>
                <select name="university_id" id="university_id" class="form-input" style="background: var(--bg-surface-opaque); color: var(--text-primary);" required>
                    <option value="">-- Select University --</option>
                    <?php foreach ($universities as $univ): ?>
                        <option value="<?php echo $univ['id']; ?>"><?php echo esc($univ['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="commissioner_scope" class="form-label">Oversight Scope</label>
                <select name="commissioner_scope" id="commissioner_scope" class="form-input" style="background: var(--bg-surface-opaque); color: var(--text-primary);" required>
                    <option value="university">University-wide</option>
                    <option value="department">Single Department</option>
                    <option value="combined">Combined Departments</option>
                </select>
            </div>

            <div class="form-group" id="dept_select_container" style="display: none;">
                <label class="form-label">Assigned Department(s)</label>
                <div id="dept_checkboxes" style="max-height: 180px; overflow-y: auto; border: 1px solid var(--border-color); padding: 12px; border-radius: 8px; background: rgba(0,0,0,0.15);">
                    <p style="color: var(--text-muted); font-size: 12px; margin: 0;">Please select a university first...</p>
                </div>
            </div>

            <div class="form-group">
                <label for="student_id" class="form-label">Staff / Commissioner ID</label>
                <input type="text" name="student_id" id="student_id" class="form-input" placeholder="e.g. EC-2026-01" required>
            </div>

            <div class="form-group">
                <label for="full_name" class="form-label">Full Name</label>
                <input type="text" name="full_name" id="full_name" class="form-input" placeholder="e.g. Dr. John Doe" required>
            </div>

            <div class="form-group">
                <label for="email" class="form-label">Email Address</label>
                <input type="email" name="email" id="email" class="form-input" placeholder="e.g. jdoe@commission.gov" required>
            </div>

            <div class="form-group">
                <label for="password" class="form-label">Temporary Password</label>
                <input type="password" name="password" id="password" class="form-input" placeholder="••••••••" required>
            </div>

            <button type="submit" class="btn btn-primary btn-block" style="margin-top: 10px;">Register Commissioner</button>
        </form>
    </aside>

    <!-- Commissioners Table Listing -->
    <div class="sa-table-panel" style="overflow-x: auto;">
        <?php if (empty($commissioners)): ?>
            <div style="padding: 48px; text-align: center; color: var(--text-muted);">
                No election commissioners deployed in the database system.
            </div>
        <?php else: ?>
            <table class="sa-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Commissioner ID</th>
                        <th>Email</th>
                        <th>Assigned University</th>
                        <th>Oversight Scope</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($commissioners as $comm): ?>
                        <tr>
                            <td><code><?php echo (int)$comm['id']; ?></code></td>
                            <td style="font-weight: 600; color: var(--text-primary);"><?php echo esc($comm['full_name']); ?></td>
                            <td><code style="background: rgba(0,0,0,0.2); padding: 2px 6px; border-radius: 4px;"><?= esc($comm['student_id']) ?></code></td>
                            <td><?php echo esc($comm['email']); ?></td>
                            <td style="font-weight: 500; color: var(--text-primary);"><?php echo esc($comm['university_name']); ?></td>
                            <td>
                                <?php if (($comm['commissioner_scope'] ?? 'university') === 'university'): ?>
                                    <span class="badge badge-role badge-role-super_admin" style="background: rgba(59, 130, 246, 0.12); color: rgb(59, 130, 246);">University-wide</span>
                                <?php else: ?>
                                    <span class="badge badge-role badge-role-university_admin" style="background: rgba(245, 158, 11, 0.12); color: rgb(245, 158, 11); display: inline-block; margin-bottom: 4px;">
                                        <?= ($comm['commissioner_scope'] === 'department') ? 'Department' : 'Combined' ?>
                                    </span>
                                    <div style="font-size: 11px; color: var(--text-muted); line-height: 1.3;">
                                        <?= esc(get_department_names_by_ids($comm['commissioner_departments'] ?? '', (int)($comm['university_id'] ?? 0))) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge badge-success">
                                    <?php echo esc(ucfirst($comm['status'])); ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<script>
window.runWhenReady(() => {
    const universitySelect = document.getElementById('university_id');
    const scopeSelect = document.getElementById('commissioner_scope');
    const deptContainer = document.getElementById('dept_select_container');
    const deptCheckboxes = document.getElementById('dept_checkboxes');

    const updateDeptVisibility = () => {
        const val = scopeSelect.value;
        if (val === 'department' || val === 'combined') {
            deptContainer.style.display = 'block';
        } else {
            deptContainer.style.display = 'none';
        }
    };

    const fetchDepartments = () => {
        const uniId = universitySelect.value;
        deptCheckboxes.innerHTML = '';
        
        if (!uniId) {
            deptCheckboxes.innerHTML = '<p style="color: var(--text-muted); font-size: 12px; margin: 0;">Please select a university first...</p>';
            return;
        }

        deptCheckboxes.innerHTML = '<p style="color: var(--text-muted); font-size: 12px; margin: 0;">Loading departments...</p>';

        fetch("<?= url('/superadmin/get_depts_and_batches?university_id=') ?>" + uniId)
            .then(res => res.json())
            .then(res => {
                if (res.success && res.data.departments && res.data.departments.length > 0) {
                    deptCheckboxes.innerHTML = '';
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

                        // Limit to single check if single department scope is selected
                        checkbox.addEventListener('change', () => {
                            if (scopeSelect.value === 'department' && checkbox.checked) {
                                deptCheckboxes.querySelectorAll('input[type="checkbox"]').forEach(cb => {
                                    if (cb !== checkbox) cb.checked = false;
                                });
                            }
                        });

                        label.appendChild(checkbox);
                        label.appendChild(document.createTextNode(dept.name));
                        deptCheckboxes.appendChild(label);
                    });
                } else {
                    deptCheckboxes.innerHTML = '<p style="color: var(--text-muted); font-size: 12px; margin: 0;">No departments found for this university.</p>';
                }
            })
            .catch(err => {
                console.error("Failed to load departments:", err);
                deptCheckboxes.innerHTML = '<p style="color: #ef4444; font-size: 12px; margin: 0;">Error loading departments.</p>';
            });
    };

    scopeSelect.addEventListener('change', () => {
        updateDeptVisibility();
        // Clear checkboxes if switched back to single dept to keep it clean
        if (scopeSelect.value === 'department') {
            let checkedOne = false;
            deptCheckboxes.querySelectorAll('input[type="checkbox"]').forEach(cb => {
                if (cb.checked) {
                    if (checkedOne) cb.checked = false;
                    else checkedOne = true;
                }
            });
        }
    });
    universitySelect.addEventListener('change', fetchDepartments);
});
</script>
