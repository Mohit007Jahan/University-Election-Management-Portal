<?php
/**
 * University Election Management Platform (UEMP)
 * Super Admin — Manage Universities View
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$error = $_GET['error'] ?? '';
$success = $_GET['success'] ?? '';
?>

<style>
.sa-container {
    display: grid; grid-template-columns: 320px 1fr; gap: 32px; align-items: start;
}
.sa-card {
    background: var(--bg-surface); border: 1px solid var(--border-color);
    border-radius: 14px; padding: 24px; box-shadow: var(--sa-shadow);
}
.sa-table-panel {
    background: var(--bg-surface); border: 1px solid var(--border-color);
    border-radius: 14px; overflow: hidden; box-shadow: var(--shadow-sm);
}
.sa-table { width: 100%; border-collapse: collapse; font-size: 14px; }
.sa-table thead tr { background: rgba(255,255,255,0.03); border-bottom: 1px solid var(--border-color); }
.sa-table th { padding: 14px 18px; font-weight: 600; text-align: left; color: var(--text-muted); font-size: 12px; text-transform: uppercase; }
.sa-table td { padding: 12px 18px; border-bottom: 1px solid var(--border-color); vertical-align: middle; }
.sa-table tbody tr:hover { background: rgba(255,255,255,0.02); }
</style>

<div style="margin-bottom: 32px;">
    <h1 style="font-family: var(--font-heading); font-size: 28px; font-weight: 800; margin-bottom: 6px;">🏢 Manage Universities</h1>
    <p style="color: var(--text-secondary); font-size: 14px;">Establish new university tenants, configure domain mappings, and suspend or activate portals globally.</p>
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

<div class="sa-container">
    <!-- Create University Card -->
    <aside class="sa-card">
        <h3 style="font-family: var(--font-heading); font-size: 18px; font-weight: 700; margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 12px; color: var(--text-primary);">New Tenant</h3>
        <form action="<?= url('/superadmin/create_university') ?>" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">

            <div class="form-group">
                <label for="name" class="form-label">University Name</label>
                <input type="text" name="name" id="name" class="form-input" placeholder="e.g. Green University" required>
            </div>

            <div class="form-group">
                <label for="slug" class="form-label">URL Slug</label>
                <input type="text" name="slug" id="slug" class="form-input" placeholder="e.g. gub" required>
            </div>

            <div class="form-group">
                <label for="domain" class="form-label">Custom Domain (Optional)</label>
                <input type="text" name="domain" id="domain" class="form-input" placeholder="e.g. gub.edu">
            </div>

            <button type="submit" class="btn btn-primary btn-block" style="margin-top: 10px;">Initialize Tenant</button>
        </form>
    </aside>

    <!-- Universities Table Listing -->
    <main class="sa-table-panel">
        <?php if (empty($universities)): ?>
            <div style="padding: 48px; text-align: center; color: var(--text-muted);">
                No universities registered in the database system.
            </div>
        <?php else: ?>
            <div class="search-wrapper" style="padding: 16px 20px; border-bottom: 1px solid var(--border-color); background: rgba(0,0,0,0.015);">
                <input type="text" id="univ-search" class="search-box" style="max-width: 100%; width: 100%;" placeholder="Search university by name, slug or domain mapping...">
            </div>
            <table class="sa-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>University Name</th>
                        <th>Route Slug</th>
                        <th>Domain mapping</th>
                        <th>Status</th>
                        <th style="text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($universities as $univ): ?>
                        <tr>
                            <td><code><?php echo (int)$univ['id']; ?></code></td>
                            <td style="font-weight: 600; color: var(--text-primary);"><?php echo esc($univ['name']); ?></td>
                            <td><code style="background: rgba(0,0,0,0.2); padding: 2px 6px; border-radius: 4px;">/<?= esc($univ['slug']) ?></code></td>
                            <td><?php echo esc($univ['domain'] ?: 'None'); ?></td>
                            <td>
                                <span class="badge badge-<?php echo $univ['status'] === 'active' ? 'success' : 'muted'; ?>">
                                    <?php echo esc(ucfirst($univ['status'])); ?>
                                </span>
                            </td>
                            <td style="text-align: right;">
                                <a href="<?= url('/superadmin/switch_context?university_id=' . $univ['id']) ?>" class="btn-xs" style="background: rgba(37, 99, 235, 0.12); color: rgb(59, 130, 246); font-size: 11px; padding: 4.5px 10px; text-decoration: none; margin-right: 6px; font-weight: 600; display: inline-block;">Manage Portal</a>
                                <form action="<?= url('/superadmin/toggle_university_status') ?>" method="POST" style="display:inline;">
                                    <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                    <input type="hidden" name="id" value="<?php echo $univ['id']; ?>">
                                    <?php if ($univ['status'] === 'active'): ?>
                                        <input type="hidden" name="status" value="suspended">
                                        <button type="submit" class="btn-xs btn-delete" style="background: rgba(239, 68, 68, 0.12); color: rgb(239, 68, 68); font-size: 11px; padding: 4px 10px;" onclick="return confirm('Suspend this university? Voters will not be able to log in.');">Suspend</button>
                                    <?php else: ?>
                                        <input type="hidden" name="status" value="active">
                                        <button type="submit" class="btn-xs btn-verify" style="background: rgba(16, 185, 129, 0.12); color: rgb(16, 185, 129); font-size: 11px; padding: 4px 10px;">Activate</button>
                                    <?php endif; ?>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </main>
</div>

<script>
window.runWhenReady(() => {
    const searchInput = document.getElementById('univ-search');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const query = this.value.toLowerCase().trim();
            const rows = document.querySelectorAll('.sa-table tbody tr');
            
            rows.forEach(row => {
                const name = row.querySelector('td:nth-child(2)').textContent.toLowerCase();
                const slug = row.querySelector('td:nth-child(3)').textContent.toLowerCase();
                const domain = row.querySelector('td:nth-child(4)').textContent.toLowerCase();
                
                if (name.includes(query) || slug.includes(query) || domain.includes(query)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        });
    }
});
</script>
