<?php
/**
 * University Election Management Platform (UEMP)
 * Super Admin — Global System Monitoring & Logs View
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}
?>

<style>
.monitor-grid {
    display: grid; grid-template-columns: 280px 1fr; gap: 32px; align-items: start;
}
@media (max-width: 900px) {
    .monitor-grid { grid-template-columns: 1fr; }
}
.monitor-card {
    background: var(--bg-surface); border: 1px solid var(--border-color);
    border-radius: 14px; padding: 24px; box-shadow: var(--shadow-md);
    backdrop-filter: blur(var(--glass-blur));
}
.sa-table-panel {
    background: var(--bg-surface); border: 1px solid var(--border-color);
    border-radius: 14px; overflow: hidden; box-shadow: var(--shadow-sm);
    backdrop-filter: blur(var(--glass-blur));
}
.sa-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.sa-table thead tr { background: rgba(255,255,255,0.03); border-bottom: 1px solid var(--border-color); }
.sa-table th { padding: 12px 16px; font-weight: 600; text-align: left; color: var(--text-muted); font-size: 11px; text-transform: uppercase; }
.sa-table td { padding: 12px 16px; border-bottom: 1px solid var(--border-color); vertical-align: middle; }
.sa-table tbody tr:hover { background: rgba(255,255,255,0.02); }
</style>

<div style="margin-bottom: 32px;">
    <h1 style="font-family: var(--font-heading); font-size: 28px; font-weight: 800; margin-bottom: 6px; display:flex; align-items:center; gap:10px;"><?= uemp_icon('activity', 24) ?> System Monitoring</h1>
    <p style="color: var(--text-secondary); font-size: 14px;">Track server environment variables, active user sessions, and inspect overall system-wide logs.</p>
</div>

<div class="monitor-grid">
    <!-- Left Column: System Health Card -->
    <aside style="display: flex; flex-direction: column; gap: 24px;">
        <div class="monitor-card">
            <h3 style="font-family: var(--font-heading); font-size: 16px; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 10px; color: var(--text-primary); display:flex; align-items:center; gap:8px;"><?= uemp_icon('activity', 16) ?> Server Health</h3>
            <div style="font-size: 13px; display: flex; flex-direction: column; gap: 12px; color: var(--text-secondary);">
                <div>
                    <strong style="display: block; color: var(--text-primary); font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px;">Active Session Driver</strong>
                    <span style="color: #10B981; font-weight: 600;"><?php echo esc(strtoupper($health['db_driver'] ?? 'unknown')); ?> sessions table</span>
                </div>
                <div>
                    <strong style="display: block; color: var(--text-primary); font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px;">Active Online Sessions</strong>
                    <span><?php echo (int)$active_sessions; ?> online session(s)</span>
                </div>
                <div>
                    <strong style="display: block; color: var(--text-primary); font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px;">PHP Engine Version</strong>
                    <span>PHP <?php echo esc(PHP_VERSION); ?> (mem limit: <?php echo esc($health['memory_limit'] ?? 'n/a'); ?>)</span>
                </div>
                <div>
                    <strong style="display: block; color: var(--text-primary); font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px;">Database Status</strong>
                    <span style="color: <?php echo !empty($health['db_online']) ? '#10B981' : '#EF4444'; ?>; font-weight: 600;">
                        <?php echo !empty($health['db_online']) ? 'Online' : 'Offline'; ?>
                        <?php if (!empty($health['db_version'])): ?>(<?php echo esc($health['db_version']); ?>)<?php endif; ?>
                    </span>
                    <?php if (isset($health['db_latency_ms'])): ?>
                        <small style="display: block; color: var(--text-muted);">Ping: <?php echo esc((string)$health['db_latency_ms']); ?> ms</small>
                    <?php endif; ?>
                </div>
                <div>
                    <strong style="display: block; color: var(--text-primary); font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px;">SSL Mode</strong>
                    <span><?php echo esc($health['ssl_mode'] ?? 'n/a'); ?></span>
                </div>
                <div>
                    <strong style="display: block; color: var(--text-primary); font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px;">Disk Free Space</strong>
                    <span><?php echo esc($health['disk_free'] ?? 'n/a'); ?></span>
                </div>
            </div>
        </div>
    </aside>

    <!-- Right Column: System Logs Viewer -->
    <div style="display: flex; flex-direction: column; gap: 24px;">
        <div class="sa-table-panel">
            <div style="padding: 20px; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
                <h3 style="font-family: var(--font-heading); font-size: 16px; font-weight: 700; color: var(--text-primary); margin: 0; display:flex; align-items:center; gap:8px;"><?= uemp_icon('file-text', 16) ?> Global System Logs</h3>
                
                <form action="<?= url('/superadmin/monitoring') ?>" method="GET" style="display: flex; gap: 10px; width: 100%; max-width: 320px;">
                    <input type="text" name="search" placeholder="Search logs..." value="<?php echo esc($search); ?>" style="background: rgba(0,0,0,0.2); border: 1px solid var(--border-color); color: var(--text-primary); padding: 8px 14px; border-radius: 8px; font-size: 13px; outline: none; flex-grow: 1;">
                    <button type="submit" class="btn" style="background: #2563EB; color: white; border: none; font-size: 13px; font-weight: 600; padding: 8px 14px; border-radius: 8px; cursor: pointer;">Search</button>
                </form>
            </div>

            <?php if (empty($system_logs)): ?>
                <div style="padding: 48px; text-align: center; color: var(--text-muted);">
                    No security logs match the current query parameters.
                </div>
            <?php else: ?>
                <table class="sa-table">
                    <thead>
                        <tr>
                            <th>Action Type</th>
                            <th>Detail / Event Message</th>
                            <th>University Tenant</th>
                            <th>Trigger User</th>
                            <th>IP Address</th>
                            <th>Timestamp</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($system_logs as $log): ?>
                            <tr>
                                <td style="font-weight: 600; color: var(--text-primary);">
                                    <code style="background: var(--bg-subtle); border: 1px solid var(--border-subtle); padding: 2px 8px; border-radius: 6px; font-size: 11.5px; white-space: nowrap; display: inline-block;"><?php echo esc(str_replace('_', ' ', $log['action'])); ?></code>
                                </td>
                                <td style="color: var(--text-secondary); max-width: 250px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?php echo esc($log['details']); ?>">
                                    <?php echo esc($log['details']); ?>
                                </td>
                                <td><?php echo esc($log['university_name'] ?: 'Global (System)'); ?></td>
                                <td>
                                    <?php if ($log['full_name']): ?>
                                        <span style="font-weight: 600;"><?php echo esc($log['full_name']); ?></span><br>
                                        <small style="color: var(--text-muted); font-size: 10px;"><?php echo esc($log['email']); ?></small>
                                    <?php else: ?>
                                        <span style="color: var(--text-muted);">Guest / System</span>
                                    <?php endif; ?>
                                </td>
                                <td style="font-family: monospace; color: var(--text-muted);"><?php echo esc($log['ip_address']); ?></td>
                                <td style="color: var(--text-muted);"><?php echo date('Y-m-d H:i:s', strtotime($log['created_at'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <!-- Pagination controls -->
                <?php if ($total_pages > 1): ?>
                    <div style="display: flex; justify-content: center; align-items: center; gap: 16px; padding: 18px; border-top: 1px solid var(--border-color);">
                        <?php if ($page > 1): ?>
                            <a href="?search=<?= urlencode($search) ?>&page=<?= $page - 1 ?>" class="btn" style="background: rgba(255,255,255,0.05); color: var(--text-primary); border: 1px solid var(--border-color); text-decoration: none; padding: 6px 12px; border-radius: 6px; font-size: 12px; font-weight: 600;">← Previous</a>
                        <?php endif; ?>
                        <span style="font-size: 13px; color: var(--text-secondary);">Page <?= $page ?> of <?= $total_pages ?></span>
                        <?php if ($page < $total_pages): ?>
                            <a href="?search=<?= urlencode($search) ?>&page=<?= $page + 1 ?>" class="btn" style="background: rgba(255,255,255,0.05); color: var(--text-primary); border: 1px solid var(--border-color); text-decoration: none; padding: 6px 12px; border-radius: 6px; font-size: 12px; font-weight: 600;">Next →</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>
