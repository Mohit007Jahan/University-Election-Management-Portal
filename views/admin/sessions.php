<?php
/**
 * University Election Management Platform (UEMP)
 * Admin Session Monitoring Dashboard
 *
 * Receives from AdminController:
 *   $active_sessions (array of active sessions joined with user info)
 *
 * $csrf_token is set in header.php via generate_csrf_token()
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$page_title = 'Session Monitor';
$extra_css = ['admin'];

// Process error or success query alerts
$error_msg = $_GET['error'] ?? '';
$success_msg = $_GET['success'] ?? '';
?>

<div style="margin-bottom: 24px; display: flex; justify-content: space-between; align-items: center;">
    <div>
        <h1 style="font-family: var(--font-heading); font-size: 28px; font-weight: 800; margin: 0; color: var(--text-primary);">Active Session Monitor</h1>
        <p style="color: var(--text-secondary); font-size: 14px; margin-top: 4px;">Enforce concurrency policies, audit logged-in users, and terminate active sessions in real-time.</p>
    </div>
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

<div style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 16px; padding: 28px; box-shadow: var(--shadow-md); overflow-x: auto;">
    <?php if (empty($active_sessions)): ?>
        <p style="color: var(--text-muted); font-size: 14px; text-align: center; padding: 32px 0;">No active database sessions found.</p>
    <?php else: ?>
        <table class="admin-table" style="width: 100%; border-collapse: collapse; text-align: left; font-size: 14px;">
            <thead>
                <tr style="border-bottom: 2px solid var(--border-color); color: var(--text-secondary); font-weight: 600;">
                    <th style="padding: 12px 16px;">User details</th>
                    <th style="padding: 12px 16px;">Role</th>
                    <th style="padding: 12px 16px;">IP Address</th>
                    <th style="padding: 12px 16px;">User Agent</th>
                    <th style="padding: 12px 16px;">Last Activity</th>
                    <th style="padding: 12px 16px; text-align: right;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($active_sessions as $sess): ?>
                    <?php 
                    $is_current = ($sess['id'] === session_id());
                    ?>
                    <tr style="border-bottom: 1px solid var(--border-color); transition: background 0.2s;">
                        <td style="padding: 16px;">
                            <strong style="color: var(--text-primary); display: block; font-size: 14px;"><?php echo esc($sess['full_name']); ?></strong>
                            <span style="color: var(--text-muted); font-size: 12px;"><?php echo esc($sess['student_id'] ?: 'N/A'); ?> | <?php echo esc($sess['email']); ?></span>
                        </td>
                        <td style="padding: 16px;">
                            <span style="font-size: 11px; font-weight: 700; text-transform: uppercase; color: <?php echo $sess['role_name'] === 'student' ? 'var(--text-secondary)' : 'rgb(var(--color-secondary-rgb))'; ?>;">
                                <?php echo esc(str_replace('_', ' ', $sess['role_name'])); ?>
                            </span>
                        </td>
                        <td style="padding: 16px; font-family: monospace; color: var(--text-secondary);">
                            <?php echo esc($sess['ip_address']); ?>
                        </td>
                        <td style="padding: 16px; font-size: 12px; color: var(--text-muted); max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?php echo esc($sess['user_agent']); ?>">
                            <?php echo esc($sess['user_agent']); ?>
                        </td>
                        <td style="padding: 16px; color: var(--text-secondary); font-size: 13px;">
                            <?php echo date('M d, Y - h:i A', strtotime($sess['last_activity'])); ?>
                        </td>
                        <td style="padding: 16px; text-align: right;">
                            <?php if ($is_current): ?>
                                <span style="font-size: 11px; font-weight: 700; text-transform: uppercase; background: rgba(16, 185, 129, 0.15); color: rgb(16, 185, 129); padding: 4px 10px; border-radius: 20px;">
                                    Current Session
                                </span>
                            <?php else: ?>
                                <form action="<?= url('/admin/revoke_session') ?>" method="POST" data-confirm="Are you sure you want to terminate this active user session? The user will be instantly logged out." data-confirm-title="Revoke Session" data-confirm-type="danger" style="display: inline;">
                                    <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                    <input type="hidden" name="session_id" value="<?php echo esc($sess['id']); ?>">
                                    <button type="submit" class="btn btn-danger" style="padding: 6px 12px; font-size: 12px; border-radius: 6px; font-weight: 600;">Revoke</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<style>
.admin-table tbody tr:hover {
    background: rgba(255, 255, 255, 0.02);
}
</style>
