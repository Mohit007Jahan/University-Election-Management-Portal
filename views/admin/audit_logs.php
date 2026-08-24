<?php
/**
 * University Election Management Platform (UEMP)
 * Admin Audit Logs Viewer
 *
 * Receives from AdminController:
 *   $logs (array of paginated audit log entries)
 *   $total_logs (integer total matches)
 *   $total_pages (integer total pages)
 *   $page (current page number)
 *   $search (current search query)
 *   $action_filter (current action filter)
 *   $actions_list (list of all distinct action names)
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$page_title = 'System Audit Registry';
$extra_css = ['admin'];
?>

<div style="margin-bottom: 24px;">
    <h1 style="font-family: var(--font-heading); font-size: 28px; font-weight: 800; margin: 0; color: var(--text-primary);">System Audit Registry</h1>
    <p style="color: var(--text-secondary); font-size: 14px; margin-top: 4px;">Review administrative, authentication, and voter transactions with high integrity logs.</p>
</div>

<!-- Filters Bar -->
<div style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 12px; padding: 20px; margin-bottom: 32px; box-shadow: var(--shadow-sm);">
    <form action="/admin/audit_logs" method="GET" style="display: flex; flex-wrap: wrap; gap: 16px; align-items: center; justify-content: space-between; width: 100%;">
        <div style="display: flex; flex-wrap: wrap; gap: 16px; flex-grow: 1; max-width: 700px;">
            <input type="text" name="search" value="<?php echo esc($search); ?>" placeholder="Search student ID, name, or log details..." style="flex-grow: 1; background: rgba(0,0,0,0.2); border: 1px solid var(--border-color); color: var(--text-primary); padding: 8px 16px; border-radius: 8px; font-size: 14px; outline: none;">
            
            <select name="action_filter" style="background: rgba(0,0,0,0.2); border: 1px solid var(--border-color); color: var(--text-primary); padding: 8px 16px; border-radius: 8px; font-size: 14px; cursor: pointer; outline: none;">
                <option value="">All Actions</option>
                <?php foreach ($actions_list as $action_name): ?>
                    <option value="<?php echo esc($action_name); ?>" <?php echo $action_filter === $action_name ? 'selected' : ''; ?>>
                        <?php echo esc(str_replace('_', ' ', $action_name)); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div style="display: flex; gap: 12px;">
            <a href="/admin/audit_logs" class="btn btn-secondary" style="padding: 8px 16px; font-size: 14px; text-decoration: none;">Clear</a>
            <button type="submit" class="btn btn-primary" style="padding: 8px 20px; font-size: 14px; font-weight: 600;">Filter Logs</button>
        </div>
    </form>
</div>

<div style="background: var(--bg-surface); backdrop-filter: blur(var(--glass-blur)); border: 1px solid var(--border-color); border-radius: 16px; padding: 28px; box-shadow: var(--shadow-md); overflow-x: auto;">
    <?php if (empty($logs)): ?>
        <p style="color: var(--text-muted); font-size: 14px; text-align: center; padding: 32px 0;">No matching audit logs found.</p>
    <?php else: ?>
        <table class="admin-table" style="width: 100%; border-collapse: collapse; text-align: left; font-size: 14px;">
            <thead>
                <tr style="border-bottom: 2px solid var(--border-color); color: var(--text-secondary); font-weight: 600;">
                    <th style="padding: 12px 16px;">Timestamp</th>
                    <th style="padding: 12px 16px;">User context</th>
                    <th style="padding: 12px 16px;">Action</th>
                    <th style="padding: 12px 16px;">Details</th>
                    <th style="padding: 12px 16px;">IP Address</th>
                    <th style="padding: 12px 16px;">User Agent</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($logs as $log): ?>
                    <tr style="border-bottom: 1px solid var(--border-color); transition: background 0.2s;">
                        <td style="padding: 16px; white-space: nowrap; color: var(--text-secondary); font-size: 13px;">
                            <?php echo date('M d, Y - h:i A', strtotime($log['created_at'])); ?>
                        </td>
                        <td style="padding: 16px;">
                            <?php if ($log['user_id']): ?>
                                <strong style="color: var(--text-primary); display: block; font-size: 13px;"><?php echo esc($log['full_name']); ?></strong>
                                <span style="color: var(--text-muted); font-size: 11px;"><?php echo esc($log['student_id'] ?: 'Admin'); ?></span>
                            <?php else: ?>
                                <span style="color: var(--text-muted); font-style: italic;">Anonymous / Guest</span>
                            <?php endif; ?>
                        </td>
                        <td style="padding: 16px;">
                            <span style="font-size: 11px; font-weight: 700; text-transform: uppercase; padding: 3px 8px; border-radius: 4px; border: 1px solid currentColor;
                                <?php
                                if (strpos($log['action'], 'failed') !== false || strpos($log['action'], 'reject') !== false || strpos($log['action'], 'block') !== false) {
                                    echo 'background: rgba(239, 68, 68, 0.1); color: rgb(239, 68, 68);';
                                } elseif (strpos($log['action'], 'success') !== false || strpos($log['action'], 'verify') !== false || strpos($log['action'], 'approve') !== false) {
                                    echo 'background: rgba(16, 185, 129, 0.1); color: rgb(16, 185, 129);';
                                } else {
                                    echo 'background: rgba(245, 158, 11, 0.1); color: rgb(245, 158, 11);';
                                }
                                ?>
                            ">
                                <?php echo esc(str_replace('_', ' ', $log['action'])); ?>
                            </span>
                        </td>
                        <td style="padding: 16px; color: var(--text-secondary); font-size: 13px; max-width: 250px; overflow: hidden; text-overflow: ellipsis; white-space: normal; line-height: 1.4;">
                            <?php echo esc($log['details']); ?>
                        </td>
                        <td style="padding: 16px; font-family: monospace; color: var(--text-muted); font-size: 12px;">
                            <?php echo esc($log['ip_address']); ?>
                        </td>
                        <td style="padding: 16px; font-size: 11px; color: var(--text-muted); max-width: 140px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?php echo esc($log['user_agent']); ?>">
                            <?php echo esc($log['user_agent']); ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <!-- Pagination Bar -->
        <?php if ($total_pages > 1): ?>
            <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 24px; border-top: 1px solid var(--border-color); padding-top: 20px;">
                <span style="font-size: 13px; color: var(--text-muted);">
                    Showing page <?php echo $page; ?> of <?php echo $total_pages; ?> (Total logs: <?php echo $total_logs; ?>)
                </span>
                <div style="display: flex; gap: 8px;">
                    <?php if ($page > 1): ?>
                        <a href="/admin/audit_logs?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>&action_filter=<?php echo urlencode($action_filter); ?>" class="btn btn-secondary" style="padding: 6px 12px; font-size: 13px; text-decoration: none; border-radius: 6px;">Previous</a>
                    <?php endif; ?>

                    <?php if ($page < $total_pages): ?>
                        <a href="/admin/audit_logs?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>&action_filter=<?php echo urlencode($action_filter); ?>" class="btn btn-secondary" style="padding: 6px 12px; font-size: 13px; text-decoration: none; border-radius: 6px;">Next</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<style>
.admin-table tbody tr:hover {
    background: rgba(255, 255, 255, 0.02);
}
</style>
