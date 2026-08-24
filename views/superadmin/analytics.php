<?php
/**
 * University Election Management Platform (UEMP)
 * Super Admin — Global Analytics View
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}
?>

<style>
.sa-stats-grid {
    display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 20px; margin-bottom: 32px;
}
.sa-stat-card {
    background: var(--bg-surface); border: 1px solid var(--border-color);
    border-radius: 12px; padding: 20px; text-align: center; box-shadow: var(--shadow-sm);
    backdrop-filter: blur(var(--glass-blur));
}
.sa-stat-val {
    font-size: 24px; font-weight: 800; color: var(--text-primary); display: block; margin-top: 4px;
}
.sa-stat-lbl {
    font-size: 11px; color: var(--text-muted); text-transform: uppercase; font-weight: 700;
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
    <h1 style="font-family: var(--font-heading); font-size: 28px; font-weight: 800; margin-bottom: 6px;">📊 Global Platform Analytics</h1>
    <p style="color: var(--text-secondary); font-size: 14px;">Cross-tenant analytics tracking total voters, voter engagement, and active election counts across all active portals.</p>
</div>

<!-- Platform Totals -->
<div class="sa-stats-grid">
    <div class="sa-stat-card">
        <span class="sa-stat-lbl">🏢 Universities</span>
        <strong class="sa-stat-val"><?php echo $totals['universities']; ?></strong>
    </div>
    <div class="sa-stat-card">
        <span class="sa-stat-lbl">⚖️ Commissioners</span>
        <strong class="sa-stat-val"><?php echo $totals['commissioners']; ?></strong>
    </div>
    <div class="sa-stat-card">
        <span class="sa-stat-lbl">👤 Verified Voters</span>
        <strong class="sa-stat-val"><?php echo $totals['voters']; ?></strong>
    </div>
    <div class="sa-stat-card">
        <span class="sa-stat-lbl">🗳️ Total Elections</span>
        <strong class="sa-stat-val"><?php echo $totals['elections']; ?></strong>
    </div>
    <div class="sa-stat-card">
        <span class="sa-stat-lbl">📥 Total Votes Cast</span>
        <strong class="sa-stat-val" style="color: #10B981;"><?php echo $totals['votes']; ?></strong>
    </div>
</div>

<div class="sa-table-panel">
    <h3 style="font-family: var(--font-heading); font-size: 16px; font-weight: 700; color: var(--text-primary); padding: 18px; border-bottom: 1px solid var(--border-color);">Tenant Statistics</h3>
    <?php if (empty($univ_stats)): ?>
        <div style="padding: 48px; text-align: center; color: var(--text-muted);">
            No university analytics available.
        </div>
    <?php else: ?>
        <table class="sa-table">
            <thead>
                <tr>
                    <th>University</th>
                    <th>Route Slug</th>
                    <th>Voters</th>
                    <th>Elections</th>
                    <th>Votes Cast</th>
                    <th>Overall Turnout</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($univ_stats as $stat): ?>
                    <?php 
                    $voters = (int)$stat['total_voters'];
                    $votes = (int)$stat['total_votes'];
                    $turnout = $voters > 0 ? round(($votes / $voters) * 100, 1) : 0;
                    ?>
                    <tr>
                        <td style="font-weight: 600; color: var(--text-primary);"><?php echo esc($stat['name']); ?></td>
                        <td><code style="background: rgba(0,0,0,0.2); padding: 2px 6px; border-radius: 4px;">/<?= esc($stat['slug']) ?></code></td>
                        <td><?php echo $voters; ?></td>
                        <td><?php echo (int)$stat['total_elections']; ?></td>
                        <td><?php echo $votes; ?></td>
                        <td style="font-weight: 700; color: #2563EB;"><?php echo $turnout; ?>%</td>
                        <td>
                            <span class="badge badge-<?php echo $stat['status'] === 'active' ? 'success' : 'muted'; ?>">
                                <?php echo esc(ucfirst($stat['status'])); ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
