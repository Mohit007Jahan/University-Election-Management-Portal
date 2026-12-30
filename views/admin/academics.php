<?php
/**
 * University Election Management Platform (UEMP)
 * Admin — Academic Structure CRUD (Faculties, Departments, Batches)
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$error = $_GET['error'] ?? '';
$success = $_GET['success'] ?? '';
?>

<div style="margin-bottom: 28px; display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;">
    <div>
        <h1 style="font-family: var(--font-heading); font-size: 28px; font-weight: 800; margin-bottom: 6px; display:flex; align-items:center; gap:10px;"><?= uemp_icon('building', 24) ?> Academic Structure</h1>
        <p style="color: var(--text-secondary); font-size: 14px; margin: 0;">Manage faculties, departments, and batches for your university portal. Archiving hides units without breaking historical voter records.</p>
    </div>
    <div style="display: flex; gap: 10px;">
        <a href="<?= url('/admin/export_voters_csv') ?>" class="btn" style="background: rgba(16,185,129,0.12); color: #10B981; border: 1px solid rgba(16,185,129,0.3); font-size: 13px; display:inline-flex; align-items:center; gap:6px;"><?= uemp_icon('file-text', 14) ?> Export Voters CSV</a>
        <a href="<?= url('/admin/export_turnout_csv') ?>" class="btn" style="background: rgba(59,130,246,0.12); color: #3B82F6; border: 1px solid rgba(59,130,246,0.3); font-size: 13px; display:inline-flex; align-items:center; gap:6px;"><?= uemp_icon('chart', 14) ?> Export Turnout CSV</a>
    </div>
</div>

<?php if ($error !== ''): ?>
    <div class="auth-status status-error" style="margin-bottom: 20px; padding: 12px 18px; border-radius: 8px; display:flex; align-items:center; gap:8px;"><?= uemp_icon('x-circle', 16) ?> <?php echo esc(ucwords(str_replace('_', ' ', $error))); ?></div>
<?php endif; ?>
<?php if ($success !== ''): ?>
    <div class="auth-status status-success" style="margin-bottom: 20px; padding: 12px 18px; border-radius: 8px; display:flex; align-items:center; gap:8px;"><?= uemp_icon('check-circle', 16) ?> <?php echo esc(ucwords(str_replace('_', ' ', $success))); ?></div>
<?php endif; ?>

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 24px;">
    <!-- Faculties -->
    <section style="background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 12px; padding: 20px;">
        <h2 style="font-size: 18px; font-weight: 700; margin-bottom: 14px;">Faculties</h2>
        <form action="<?= url('/admin/create_faculty') ?>" method="POST" style="display: flex; gap: 8px; margin-bottom: 16px;">
            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
            <input type="text" name="name" class="form-input" placeholder="New faculty name" maxlength="150" required>
            <button type="submit" class="btn btn-primary" style="white-space: nowrap;">Add</button>
        </form>
        <?php foreach ($faculties as $fac): ?>
            <div style="display: flex; gap: 6px; align-items: center; padding: 8px 0; border-bottom: 1px solid var(--border-color); opacity: <?php echo !empty($fac['is_archived']) ? '0.55' : '1'; ?>;">
                <form action="<?= url('/admin/update_faculty') ?>" method="POST" style="display: flex; gap: 6px; flex: 1;">
                    <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                    <input type="hidden" name="id" value="<?php echo (int)$fac['id']; ?>">
                    <input type="text" name="name" class="form-input" style="padding: 6px 8px; font-size: 13px;" value="<?php echo esc($fac['name']); ?>" maxlength="150" required>
                    <button type="submit" class="btn-xs" style="background: rgba(59,130,246,0.12); color: #3B82F6; padding: 6px 8px; border: none; border-radius: 6px; cursor: pointer;">Save</button>
                </form>
                <form action="<?= url('/admin/archive_faculty') ?>" method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                    <input type="hidden" name="id" value="<?php echo (int)$fac['id']; ?>">
                    <input type="hidden" name="is_archived" value="<?php echo !empty($fac['is_archived']) ? '0' : '1'; ?>">
                    <button type="submit" class="btn-xs" style="background: rgba(245,158,11,0.12); color: #F59E0B; padding: 6px 8px; border: none; border-radius: 6px; cursor: pointer;"><?php echo !empty($fac['is_archived']) ? 'Restore' : 'Archive'; ?></button>
                </form>
            </div>
        <?php endforeach; ?>
    </section>

    <!-- Departments -->
    <section style="background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 12px; padding: 20px;">
        <h2 style="font-size: 18px; font-weight: 700; margin-bottom: 14px;">Departments</h2>
        <form action="<?= url('/admin/create_department') ?>" method="POST" style="display: flex; flex-direction: column; gap: 8px; margin-bottom: 16px;">
            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
            <select name="faculty_id" class="form-input" required>
                <option value="">Select faculty...</option>
                <?php foreach ($faculties as $fac): if (!empty($fac['is_archived'])) continue; ?>
                    <option value="<?php echo (int)$fac['id']; ?>"><?php echo esc($fac['name']); ?></option>
                <?php endforeach; ?>
            </select>
            <div style="display: flex; gap: 8px;">
                <input type="text" name="name" class="form-input" placeholder="New department name" maxlength="150" required>
                <button type="submit" class="btn btn-primary" style="white-space: nowrap;">Add</button>
            </div>
        </form>
        <?php foreach ($departments as $dept): ?>
            <div style="padding: 8px 0; border-bottom: 1px solid var(--border-color); opacity: <?php echo !empty($dept['is_archived']) ? '0.55' : '1'; ?>;">
                <div style="font-size: 11px; color: var(--text-muted); margin-bottom: 4px;"><?php echo esc($dept['faculty_name']); ?></div>
                <div style="display: flex; gap: 6px; align-items: center;">
                    <form action="<?= url('/admin/update_department') ?>" method="POST" style="display: flex; gap: 6px; flex: 1;">
                        <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                        <input type="hidden" name="id" value="<?php echo (int)$dept['id']; ?>">
                        <input type="text" name="name" class="form-input" style="padding: 6px 8px; font-size: 13px;" value="<?php echo esc($dept['name']); ?>" maxlength="150" required>
                        <button type="submit" class="btn-xs" style="background: rgba(59,130,246,0.12); color: #3B82F6; padding: 6px 8px; border: none; border-radius: 6px; cursor: pointer;">Save</button>
                    </form>
                    <form action="<?= url('/admin/archive_department') ?>" method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                        <input type="hidden" name="id" value="<?php echo (int)$dept['id']; ?>">
                        <input type="hidden" name="is_archived" value="<?php echo !empty($dept['is_archived']) ? '0' : '1'; ?>">
                        <button type="submit" class="btn-xs" style="background: rgba(245,158,11,0.12); color: #F59E0B; padding: 6px 8px; border: none; border-radius: 6px; cursor: pointer;"><?php echo !empty($dept['is_archived']) ? 'Restore' : 'Archive'; ?></button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </section>

    <!-- Batches -->
    <section style="background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 12px; padding: 20px;">
        <h2 style="font-size: 18px; font-weight: 700; margin-bottom: 14px;">Batches</h2>
        <form action="<?= url('/admin/create_batch') ?>" method="POST" style="display: flex; flex-direction: column; gap: 8px; margin-bottom: 16px;">
            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
            <select name="department_id" class="form-input" required>
                <option value="">Select department...</option>
                <?php foreach ($departments as $dept): if (!empty($dept['is_archived'])) continue; ?>
                    <option value="<?php echo (int)$dept['id']; ?>"><?php echo esc($dept['name']); ?></option>
                <?php endforeach; ?>
            </select>
            <div style="display: flex; gap: 8px;">
                <input type="text" name="name" class="form-input" placeholder="e.g. Batch 2026" maxlength="50" required>
                <button type="submit" class="btn btn-primary" style="white-space: nowrap;">Add</button>
            </div>
        </form>
        <?php foreach ($batches as $batch): ?>
            <div style="padding: 8px 0; border-bottom: 1px solid var(--border-color); opacity: <?php echo !empty($batch['is_archived']) ? '0.55' : '1'; ?>;">
                <div style="font-size: 11px; color: var(--text-muted); margin-bottom: 4px;"><?php echo esc($batch['department_name']); ?></div>
                <div style="display: flex; gap: 6px; align-items: center;">
                    <form action="<?= url('/admin/update_batch') ?>" method="POST" style="display: flex; gap: 6px; flex: 1;">
                        <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                        <input type="hidden" name="id" value="<?php echo (int)$batch['id']; ?>">
                        <input type="text" name="name" class="form-input" style="padding: 6px 8px; font-size: 13px;" value="<?php echo esc($batch['name']); ?>" maxlength="50" required>
                        <button type="submit" class="btn-xs" style="background: rgba(59,130,246,0.12); color: #3B82F6; padding: 6px 8px; border: none; border-radius: 6px; cursor: pointer;">Save</button>
                    </form>
                    <form action="<?= url('/admin/archive_batch') ?>" method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                        <input type="hidden" name="id" value="<?php echo (int)$batch['id']; ?>">
                        <input type="hidden" name="is_archived" value="<?php echo !empty($batch['is_archived']) ? '0' : '1'; ?>">
                        <button type="submit" class="btn-xs" style="background: rgba(245,158,11,0.12); color: #F59E0B; padding: 6px 8px; border: none; border-radius: 6px; cursor: pointer;"><?php echo !empty($batch['is_archived']) ? 'Restore' : 'Archive'; ?></button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </section>
</div>
