<?php
/**
 * University Election Management Platform (UEMP)
 * Cryptographic Audit Registry & Public Merkle Bulletin Board
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$published_roots = [];
try {
    $db = Database::getInstance();
    $published_roots = $db->query("
        SELECT m.election_id, m.merkle_root, m.leaf_count, m.published_at,
               e.title AS election_title, u.slug AS university_slug
        FROM election_merkle_roots m
        JOIN elections e ON m.election_id = e.id
        JOIN universities u ON e.university_id = u.id
        ORDER BY m.published_at DESC
        LIMIT 25
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $published_roots = [];
}
?>

<div class="container" style="padding: 36px 20px 56px; max-width: 960px; margin: 0 auto;">
    <div class="surface-card" style="padding: 32px;">
        <div style="display: flex; align-items: center; gap: 14px; margin-bottom: 24px; border-bottom: 1px solid var(--border-color); padding-bottom: 18px;">
            <span style="width:48px;height:48px;border-radius:14px;display:inline-flex;align-items:center;justify-content:center;background:var(--neo-bg);box-shadow:var(--neo-inset-sm);color:rgb(var(--color-primary-rgb));"><?= uemp_icon('shield-check', 24) ?></span>
            <div>
                <h1 style="font-size: 26px; margin: 0;">Cryptographic Audit Registry</h1>
                <p style="font-size: 13.5px; color: var(--text-muted); margin: 4px 0 0;">Public Verification, Merkle Bulletin Board &amp; End-to-End Verifiability Protocol</p>
            </div>
        </div>

        <div style="font-size: 14px; line-height: 1.7; color: var(--text-secondary);">
            <h3 style="color: rgb(var(--color-primary-rgb)); font-size: 16.5px; margin: 18px 0 8px;">1. End-to-End Ballot Verifiability</h3>
            <p>Upon casting a ballot, every voter receives a unique 64-character hexadecimal receipt token. That token proves ballot inclusion in the election tally without storing any link between voter identity and candidate choice.</p>

            <div style="margin: 18px 0; padding: 18px 20px; border-radius: 16px; background: var(--neo-bg); box-shadow: var(--neo-inset-sm); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px;">
                <div>
                    <strong style="color: var(--text-primary);">Verify Your Ballot Receipt</strong>
                    <div style="font-size: 12.5px; color: var(--text-muted);">Check inclusion using your 64-character receipt token</div>
                </div>
                <div style="display:flex; gap:10px; flex-wrap:wrap;">
                    <a href="<?= url('/auth/verify_receipt') ?>" class="btn btn-primary" style="font-size: 13px;">Open Ballot Verifier</a>
                    <a href="<?= url('/api/openapi') ?>" class="btn btn-secondary" style="font-size: 13px;" target="_blank" rel="noopener">OpenAPI 3.1 Spec</a>
                </div>
            </div>

            <h3 style="color: rgb(var(--color-primary-rgb)); font-size: 16.5px; margin: 26px 0 10px;">2. Published Merkle Roots (Bulletin Board)</h3>
            <?php if (empty($published_roots)): ?>
                <div class="empty-state" style="text-align:center; padding: 28px 18px; border-radius: 14px; box-shadow: var(--neo-inset-sm); color: var(--text-muted);">
                    No certified Merkle roots have been published yet. Roots are automatically anchored when an Election Commissioner certifies and publishes results.
                </div>
            <?php else: ?>
                <div style="overflow-x:auto; border-radius: 14px; box-shadow: var(--neo-inset-sm); padding: 8px;">
                    <table class="api-table" style="width:100%;">
                        <thead>
                            <tr><th>Election</th><th>University</th><th>Leaves</th><th>Merkle Root (SHA-256)</th><th>Published</th><th>Action</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($published_roots as $r): ?>
                                <tr>
                                    <td><strong><?= esc($r['election_title']) ?></strong></td>
                                    <td><code><?= esc($r['university_slug']) ?></code></td>
                                    <td class="tabular-nums"><?= (int)$r['leaf_count'] ?></td>
                                    <td><code style="font-size:11.5px;" title="<?= esc($r['merkle_root']) ?>"><?= esc(substr((string)$r['merkle_root'], 0, 18)) ?>…</code></td>
                                    <td class="tabular-nums" style="font-size:12px;"><?= esc(uemp_format_dt((string)$r['published_at'])) ?></td>
                                    <td>
                                        <button type="button" class="btn btn-secondary" style="padding:4px 10px;font-size:11.5px;" onclick="window.uempCopyText && window.uempCopyText(<?= json_encode((string)$r['merkle_root']) ?>, 'Merkle root copied')">Copy</button>
                                        <a href="<?= url('/api/bulletin_board?election_id=' . (int)$r['election_id']) ?>" class="auth-link" style="font-size:12px;margin-left:6px;" target="_blank" rel="noopener">JSON</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <h3 style="color: rgb(var(--color-primary-rgb)); font-size: 16.5px; margin: 26px 0 8px;">3. Immutable Audit Trails</h3>
            <p>Every administrative action, state transition, application review, and session event appends an entry to <code>audit_logs</code> capturing timestamp, client IP, tenant context, and action code.</p>
        </div>

        <div style="margin-top: 28px; padding-top: 16px; border-top: 1px solid var(--border-subtle); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <a href="<?= url('/api/v1') ?>" class="auth-link" style="font-size: 13px;">Public API Explorer &rarr;</a>
            <a href="<?= url('/') ?>" class="btn btn-secondary" style="font-size: 12.5px;">Back to Home</a>
        </div>
    </div>
</div>
