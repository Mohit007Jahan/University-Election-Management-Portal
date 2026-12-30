<?php
/**
 * University Election Management Platform (UEMP)
 * Super Admin — Global Analytics View (Executive v3 with Bar Chart & Pagination)
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$max_voters = 1;
foreach (($top_universities ?? []) as $tu) {
    $v = (int)($tu['total_voters'] ?? 0);
    if ($v > $max_voters) $max_voters = $v;
}
?>

<style>
.sa-stats-grid {
    display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px; margin-bottom: 24px;
}
.sa-stat-card {
    background: var(--bg-surface); border: 1px solid var(--border-color);
    border-radius: 14px; padding: 20px; box-shadow: var(--shadow-sm);
}
.sa-stat-val {
    font-family: var(--font-heading); font-size: 28px; font-weight: 800; color: var(--text-primary); display: block; margin-top: 6px; font-variant-numeric: tabular-nums; letter-spacing: -0.02em;
}
.sa-stat-lbl {
    font-size: 11px; color: var(--text-muted); text-transform: uppercase; font-weight: 700; letter-spacing: 0.05em;
}
.sa-table-panel {
    background: var(--bg-surface); border: 1px solid var(--border-color);
    border-radius: 14px; overflow-x: auto; box-shadow: var(--shadow-sm);
    margin-bottom: 24px;
}
.sa-table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
.sa-table thead tr { background: var(--bg-subtle); border-bottom: 1px solid var(--border-color); }
.sa-table th { padding: 12px 16px; font-weight: 600; text-align: left; color: var(--text-muted); font-size: 11px; text-transform: uppercase; letter-spacing: 0.05em; white-space: nowrap; }
.sa-table td { padding: 12px 16px; border-bottom: 1px solid var(--border-subtle); vertical-align: middle; }
.sa-table tbody tr:hover { background: var(--bg-hover); }
.sa-table tbody tr:last-child td { border-bottom: none; }
</style>

<div style="margin-bottom: 24px;">
    <h1 class="admin-page-title">Global Platform Analytics</h1>
    <p class="admin-page-subtitle" style="margin-bottom: 0;">Cross-tenant overview of verified voters, election activity, and turnout performance.</p>
</div>

<!-- Platform Totals -->
<div class="sa-stats-grid">
    <div class="sa-stat-card">
        <span class="sa-stat-lbl">Universities</span>
        <strong class="sa-stat-val"><?php echo number_format((int)$totals['universities']); ?></strong>
    </div>
    <div class="sa-stat-card">
        <span class="sa-stat-lbl">Commissioners</span>
        <strong class="sa-stat-val"><?php echo number_format((int)$totals['commissioners']); ?></strong>
    </div>
    <div class="sa-stat-card">
        <span class="sa-stat-lbl">Verified Voters</span>
        <strong class="sa-stat-val"><?php echo number_format((int)$totals['voters']); ?></strong>
    </div>
    <div class="sa-stat-card">
        <span class="sa-stat-lbl">Total Elections</span>
        <strong class="sa-stat-val"><?php echo number_format((int)$totals['elections']); ?></strong>
    </div>
    <div class="sa-stat-card">
        <span class="sa-stat-lbl">Total Votes Cast</span>
        <strong class="sa-stat-val" style="color: #10B981;"><?php echo number_format((int)$totals['votes']); ?></strong>
    </div>
</div>

<!-- Pure-CSS Top Active Universities Bar Chart -->
<?php if (!empty($top_universities)): ?>
<div class="surface-card" style="margin-bottom: 24px;">
    <h2 style="font-family: var(--font-heading); font-size: 16px; font-weight: 700; color: var(--text-primary); margin: 0 0 14px;">Top Active Universities (Verified Voters)</h2>
    <?php foreach ($top_universities as $tu):
        $cnt = (int)$tu['total_voters'];
        $pct = max(4, round(($cnt / $max_voters) * 100, 1));
    ?>
        <div class="uemp-bar-row">
            <span style="color: var(--text-primary); font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?php echo esc($tu['name']); ?></span>
            <div class="uemp-bar-track"><div class="uemp-bar-fill" style="width: <?php echo $pct; ?>%;"></div></div>
            <span class="tabular-nums" style="text-align: right; color: var(--text-secondary); font-weight: 600;"><?php echo $cnt; ?></span>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Paginated Tenant Statistics Table -->
<div class="sa-table-panel">
    <h3 style="font-family: var(--font-heading); font-size: 15px; font-weight: 700; color: var(--text-primary); padding: 16px 18px; border-bottom: 1px solid var(--border-color); margin: 0;">Tenant Statistics</h3>
    <?php if (empty($univ_stats)): ?>
        <div class="empty-state">No university analytics available.</div>
    <?php else: ?>
        <table class="sa-table">
            <thead>
                <tr>
                    <th>University</th>
                    <th>Route Slug</th>
                    <th>Voters</th>
                    <th>Elections</th>
                    <th>Votes Cast</th>
                    <th>Turnout</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($univ_stats as $stat):
                    $voters = (int)$stat['total_voters'];
                    $votes = (int)$stat['total_votes'];
                    $participants = (int)($stat['unique_voters_participated'] ?? 0);
                    $turnout = $voters > 0 ? min(100.0, round(($participants / $voters) * 100, 1)) : 0;
                ?>
                    <tr>
                        <td style="font-weight: 600; color: var(--text-primary);"><?php echo esc($stat['name']); ?></td>
                        <td><code style="background: var(--bg-subtle); border: 1px solid var(--border-subtle); padding: 2px 6px; border-radius: 5px; font-size: 12px; white-space: nowrap;">/<?= esc($stat['slug']) ?></code></td>
                        <td class="tabular-nums"><?php echo $voters; ?></td>
                        <td class="tabular-nums"><?php echo (int)$stat['total_elections']; ?></td>
                        <td class="tabular-nums"><?php echo $votes; ?></td>
                        <td class="tabular-nums" style="font-weight: 700; color: rgb(var(--color-primary-rgb));"><?php echo $turnout; ?>%</td>
                        <td>
                            <span class="badge badge-<?php echo $stat['status'] === 'active' ? 'success' : 'muted'; ?>">
                                <?php echo esc(ucfirst($stat['status'])); ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php if (($total_pages ?? 1) > 1): ?>
            <div class="uemp-pagination">
                <span class="tabular-nums">Showing <?php echo count($univ_stats); ?> of <?php echo (int)($total_univ_stats ?? count($univ_stats)); ?> universities (Page <?php echo (int)($page ?? 1); ?> of <?php echo (int)$total_pages; ?>)</span>
                <div class="uemp-pagination-links">
                    <?php if (($page ?? 1) > 1): ?>
                        <a class="uemp-page-btn" href="<?= url('/superadmin/analytics?page=' . ((int)$page - 1)) ?>">← Prev</a>
                    <?php endif; ?>
                    <?php if (($page ?? 1) < $total_pages): ?>
                        <a class="uemp-page-btn" href="<?= url('/superadmin/analytics?page=' . ((int)$page + 1)) ?>">Next →</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
