<?php
/**
 * University Election Management Platform (UEMP)
 * Admin Backup and Recovery View
 *
 * Receives from AdminController:
 *   $backup_logs (array of backup logs with creator name joined)
 *
 * $csrf_token is set in header.php via generate_csrf_token()
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$page_title = 'Backup Management';
$extra_css = ['admin'];

// Process error or success query alerts
$error_msg = $_GET['error'] ?? '';
$success_msg = $_GET['success'] ?? '';
?>

<div style="margin-bottom: 24px;">
    <h1 style="font-family: var(--font-heading); font-size: 28px; font-weight: 800; margin: 0; color: var(--text-primary);">System Backup & Recovery</h1>
    <p style="color: var(--text-secondary); font-size: 14px; margin-top: 4px;">Archive student upload records and download PostgreSQL-compatible raw database SQL dumps.</p>
</div>

<!-- Alerts -->
<?php if (!empty($error_msg)): ?>
    <div class="auth-status status-error" style="margin-bottom: 24px; padding: 14px 20px; border-radius: 8px; display: flex; align-items: center; gap: 10px; background: rgba(239, 68, 68, 0.1); color: rgb(239, 68, 68); border: 1px solid rgba(239, 68, 68, 0.2);">
        <span style="display:inline-flex;align-items:center;gap:8px;"><?= uemp_icon('x-circle', 16) ?> <?php echo esc(str_replace('_', ' ', $error_msg)); ?></span>
    </div>
<?php endif; ?>

<?php if (!empty($success_msg)): ?>
    <div class="auth-status status-success" style="margin-bottom: 24px; padding: 14px 20px; border-radius: 8px; display: flex; align-items: center; gap: 10px; background: rgba(16, 185, 129, 0.1); color: rgb(16, 185, 129); border: 1px solid rgba(16, 185, 129, 0.2);">
        <span style="display:inline-flex;align-items:center;gap:8px;"><?= uemp_icon('check-circle', 16) ?> <?php echo esc(str_replace('_', ' ', $success_msg)); ?></span>
    </div>
<?php endif; ?>

<div style="display: grid; grid-template-columns: 1fr 2fr; gap: 32px; align-items: start; margin-bottom: 32px;">
    <!-- Manual Exporters Card -->
    <div style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 16px; padding: 28px; box-shadow: var(--shadow-md); display: flex; flex-direction: column; gap: 24px;">
        <h3 style="font-family: var(--font-heading); font-size: 18px; font-weight: 700; color: var(--text-primary); margin: 0; border-bottom: 1px dashed var(--border-color); padding-bottom: 10px;">Manual System Exports</h3>
        
        <!-- Database Backup trigger (POST + CSRF + Re-auth, Super Admin only) -->
        <div style="background: var(--bg-subtle); border: 1px solid var(--border-color); border-radius: 10px; padding: 20px; display: flex; flex-direction: column; gap: 12px;">
            <div>
                <strong style="color: var(--text-primary); display: block; font-size: 15px; margin-bottom: 4px;">PostgreSQL Database Dump</strong>
                <p style="color: var(--text-secondary); font-size: 12px; margin: 0; line-height: 1.5;">Export table data insert lines (excludes ephemeral session &amp; reset tokens). Password confirmation required.</p>
            </div>
            <form action="<?= url('/admin/download_db_backup') ?>" method="POST" style="margin: 0; display: flex; flex-direction: column; gap: 10px;">
                <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                <input type="password" name="confirm_password" class="form-input" placeholder="Confirm your password" autocomplete="current-password" required aria-label="Confirm password for SQL dump">
                <button type="submit" class="btn btn-primary" style="width: 100%; font-weight: 600; padding: 10px; font-size: 13px;">Download SQL Dump</button>
            </form>
        </div>

        <!-- File uploads zip trigger (POST + CSRF + Re-auth, Super Admin only) -->
        <div style="background: var(--bg-subtle); border: 1px solid var(--border-color); border-radius: 10px; padding: 20px; display: flex; flex-direction: column; gap: 12px;">
            <div>
                <strong style="color: var(--text-primary); display: block; font-size: 15px; margin-bottom: 4px;">Media Uploads Archive</strong>
                <p style="color: var(--text-secondary); font-size: 12px; margin: 0; line-height: 1.5;">Compresses and archives validated candidate and student images inside a ZIP download. Password confirmation required.</p>
            </div>
            <form action="<?= url('/admin/download_uploads_backup') ?>" method="POST" style="margin: 0; display: flex; flex-direction: column; gap: 10px;">
                <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                <input type="password" name="confirm_password" class="form-input" placeholder="Confirm your password" autocomplete="current-password" required aria-label="Confirm password for uploads ZIP">
                <button type="submit" class="btn btn-primary" style="width: 100%; font-weight: 600; padding: 10px; font-size: 13px;">Download Uploads ZIP</button>
            </form>
        </div>

        <!-- Database Restore Notice (raw web SQL execution disabled for security) -->
        <div style="background: var(--bg-subtle); border: 1px dashed rgba(245, 158, 11, 0.45); border-radius: 10px; padding: 20px; display: flex; flex-direction: column; gap: 8px;">
            <strong style="color: var(--text-primary); display: block; font-size: 15px;">Database Restoration (CLI Only)</strong>
            <p style="color: var(--text-secondary); font-size: 12px; margin: 0; line-height: 1.55;">
                For security reasons, uploading and executing arbitrary SQL files via the web interface is disabled. Restore verified backups from the server CLI using <code style="background: var(--bg-surface); border: 1px solid var(--border-color); padding: 1px 5px; border-radius: 4px;">psql</code> or <code style="background: var(--bg-surface); border: 1px solid var(--border-color); padding: 1px 5px; border-radius: 4px;">pg_restore</code> during a maintenance window.
            </p>
        </div>
    </div>

    <!-- Log History Card -->
    <div style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 16px; padding: 28px; box-shadow: var(--shadow-md); overflow-x: auto;">
        <h3 style="font-family: var(--font-heading); font-size: 18px; font-weight: 700; color: var(--text-primary); margin: 0 0 20px 0; border-bottom: 1px dashed var(--border-color); padding-bottom: 10px;">Recent Backups Log</h3>
        
        <?php if (empty($backup_logs)): ?>
            <p style="color: var(--text-muted); font-size: 14px; text-align: center; padding: 32px 0;">No backup logs recorded.</p>
        <?php else: ?>
            <table class="admin-table" style="width: 100%; border-collapse: collapse; text-align: left; font-size: 13px;">
                <thead>
                    <tr style="border-bottom: 2px solid var(--border-color); color: var(--text-secondary); font-weight: 600;">
                        <th style="padding: 10px 12px;">Filename</th>
                        <th style="padding: 10px 12px;">Size</th>
                        <th style="padding: 10px 12px;">Status</th>
                        <th style="padding: 10px 12px;">Triggered By</th>
                        <th style="padding: 10px 12px;">Timestamp</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($backup_logs as $log): ?>
                        <?php 
                        $size = (int)$log['file_size'];
                        if ($size >= 1024 * 1024) {
                            $size_str = round($size / (1024 * 1024), 2) . ' MB';
                        } elseif ($size >= 1024) {
                            $size_str = round($size / 1024, 2) . ' KB';
                        } else {
                            $size_str = $size . ' B';
                        }
                        ?>
                        <tr style="border-bottom: 1px solid var(--border-color); transition: background 0.2s;">
                            <td style="padding: 12px; font-family: monospace; color: var(--text-primary);">
                                <?php echo esc($log['file_name']); ?>
                            </td>
                            <td style="padding: 12px; color: var(--text-secondary);">
                                <?php echo $size_str; ?>
                            </td>
                            <td style="padding: 12px;">
                                <span style="font-size: 10px; font-weight: 700; text-transform: uppercase; padding: 2px 6px; border-radius: 4px; border: 1px solid currentColor;
                                    <?php echo $log['status'] === 'success' ? 'background: rgba(16, 185, 129, 0.1); color: rgb(16, 185, 129);' : 'background: rgba(239, 68, 68, 0.1); color: rgb(239, 68, 68);'; ?>
                                ">
                                    <?php echo esc($log['status']); ?>
                                </span>
                            </td>
                            <td style="padding: 12px; color: var(--text-secondary);">
                                <?php echo esc($log['author_name']); ?>
                            </td>
                            <td style="padding: 12px; color: var(--text-muted);">
                                <?php echo date('M d, Y - h:i A', strtotime($log['created_at'])); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<style>
.admin-table tbody tr:hover {
    background: rgba(255, 255, 255, 0.02);
}
</style>
