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
    <h1 style="font-family: var(--font-heading); font-size: 28px; font-weight: 800; margin-bottom: 6px; display:flex; align-items:center; gap:10px;"><?= uemp_icon('building', 24) ?> Manage Universities</h1>
    <p style="color: var(--text-secondary); font-size: 14px;">Establish new university tenants, configure domain mappings, and suspend or activate portals globally.</p>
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
    <div class="sa-table-panel" style="overflow-x: auto;">
        <?php if (empty($universities)): ?>
            <div style="padding: 48px; text-align: center; color: var(--text-muted);">
                No universities registered in the database system.
            </div>
        <?php else: ?>
            <form method="GET" action="<?= url('/superadmin/universities') ?>" style="padding: 14px 18px; border-bottom: 1px solid var(--border-color); display: flex; gap: 10px;">
                <input type="text" name="search" id="univ-search" class="search-box" value="<?php echo esc($search ?? ''); ?>" placeholder="Search university by name, slug or domain...">
                <button type="submit" class="btn btn-secondary" style="white-space: nowrap;">Search</button>
                <?php if (!empty($search)): ?>
                    <a href="<?= url('/superadmin/universities') ?>" class="btn btn-secondary" style="white-space: nowrap;">Clear</a>
                <?php endif; ?>
            </form>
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
                                <form action="<?= url('/superadmin/switch_context') ?>" method="POST" style="display:inline; margin-right: 6px;">
                                    <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                    <input type="hidden" name="university_id" value="<?php echo (int)$univ['id']; ?>">
                                    <button type="submit" class="btn-xs" style="background: rgba(37, 99, 235, 0.12); color: rgb(59, 130, 246); font-size: 11px; padding: 4.5px 10px; border: none; cursor: pointer; font-weight: 600; display: inline-block;">Manage Portal</button>
                                </form>
                                <form action="<?= url('/superadmin/toggle_university_status') ?>" method="POST" style="display:inline;">
                                    <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                    <input type="hidden" name="id" value="<?php echo $univ['id']; ?>">
                                    <?php if ($univ['status'] === 'active'): ?>
                                        <input type="hidden" name="status" value="suspended">
                                        <button type="submit" class="btn-xs btn-delete" style="background: rgba(239, 68, 68, 0.12); color: rgb(239, 68, 68); font-size: 11px; padding: 4px 10px;" data-confirm="Suspend this university? Voters will not be able to log in." data-confirm-title="Suspend University" data-confirm-type="danger">Suspend</button>
                                    <?php else: ?>
                                        <input type="hidden" name="status" value="active">
                                        <button type="submit" class="btn-xs btn-verify" style="background: rgba(16, 185, 129, 0.12); color: rgb(16, 185, 129); font-size: 11px; padding: 4px 10px;">Activate</button>
                                    <?php endif; ?>
                                </form>
                                <details style="display: inline-block; margin-left: 6px; text-align: left;">
                                    <summary class="btn-xs" style="background: rgba(139, 92, 246, 0.12); color: #A78BFA; font-size: 11px; padding: 4px 10px; border-radius: 6px; cursor: pointer; list-style: none;">Edit</summary>
                                    <form action="<?= url('/superadmin/update_university') ?>" method="POST" style="margin-top: 8px; padding: 12px; background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 8px; min-width: 240px; display: flex; flex-direction: column; gap: 6px;">
                                        <input type="hidden" name="csrf_token" value="<?php echo esc($csrf_token); ?>">
                                        <input type="hidden" name="id" value="<?php echo (int)$univ['id']; ?>">
                                        <input type="text" name="name" class="form-input" style="padding: 5px 8px; font-size: 12px;" value="<?php echo esc($univ['name']); ?>" placeholder="Name" required>
                                        <input type="text" name="slug" class="form-input" style="padding: 5px 8px; font-size: 12px;" value="<?php echo esc($univ['slug']); ?>" placeholder="Slug" required>
                                        <input type="text" name="domain" class="form-input" style="padding: 5px 8px; font-size: 12px;" value="<?php echo esc($univ['domain'] ?? ''); ?>" placeholder="Domain">
                                        <input type="text" name="accent_color" class="form-input" style="padding: 5px 8px; font-size: 12px;" value="<?php echo esc($univ['accent_color'] ?? ''); ?>" placeholder="#3B82F6">
                                        <input type="text" name="timezone" class="form-input" style="padding: 5px 8px; font-size: 12px;" value="<?php echo esc($univ['timezone'] ?? 'UTC'); ?>" placeholder="UTC">
                                        <input type="email" name="contact_email" class="form-input" style="padding: 5px 8px; font-size: 12px;" value="<?php echo esc($univ['contact_email'] ?? ''); ?>" placeholder="Contact Email">
                                        <input type="text" name="academic_term" class="form-input" style="padding: 5px 8px; font-size: 12px;" value="<?php echo esc($univ['academic_term'] ?? ''); ?>" placeholder="Academic Term">
                                        <button type="submit" class="btn btn-primary" style="padding: 6px 10px; font-size: 12px;">Save Changes</button>
                                    </form>
                                </details>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php if (($total_pages ?? 1) > 1): ?>
                <?php $qs = !empty($search) ? '&search=' . urlencode($search) : ''; ?>
                <div class="uemp-pagination">
                    <span class="tabular-nums">Showing <?php echo count($universities); ?> of <?php echo (int)($total_universities ?? count($universities)); ?> universities (Page <?php echo (int)($page ?? 1); ?> of <?php echo (int)$total_pages; ?>)</span>
                    <div class="uemp-pagination-links">
                        <?php if (($page ?? 1) > 1): ?>
                            <a class="uemp-page-btn" href="<?= url('/superadmin/universities?page=' . ((int)$page - 1) . $qs) ?>">← Prev</a>
                        <?php endif; ?>
                        <?php if (($page ?? 1) < $total_pages): ?>
                            <a class="uemp-page-btn" href="<?= url('/superadmin/universities?page=' . ((int)$page + 1) . $qs) ?>">Next →</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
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
