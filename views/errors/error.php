<?php
/**
 * University Election Management Platform (UEMP)
 * Branded Error Page Template (403 / 404 / 500 / 503)
 */

if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}

$err_code = (int)($error_code ?? 404);
$err_title = (string)($error_title ?? 'Page Not Found');
$err_message = (string)($error_message ?? 'The requested page could not be found.');
$err_cta_href = (string)($error_cta_href ?? url('/'));
$err_cta_label = (string)($error_cta_label ?? 'Return Home');
$err_tone = ($err_code === 403 || $err_code === 503) ? '#F59E0B' : '#EF4444';
$err_icon = $err_code === 403 ? 'lock' : ($err_code === 503 ? 'clock' : 'alert');
?>

<section style="max-width: 560px; margin: 72px auto; padding: 0 16px;">
    <div class="surface-card" style="padding: 44px 36px; text-align: center;">
        <div style="width: 54px; height: 54px; margin: 0 auto 18px; border-radius: 14px; display: inline-flex; align-items: center; justify-content: center; background: var(--bg-subtle); border: 1px solid var(--border-color); color: <?= esc($err_tone) ?>;">
            <?= uemp_icon($err_icon, 26) ?>
        </div>
        <div style="font-family: var(--font-heading); font-size: 56px; font-weight: 800; line-height: 1; letter-spacing: -0.04em; color: <?= esc($err_tone) ?>; font-variant-numeric: tabular-nums;">
            <?= $err_code ?>
        </div>
        <h1 style="font-family: var(--font-heading); font-size: 24px; font-weight: 700; margin: 12px 0 10px; color: var(--text-primary);">
            <?= esc($err_title) ?>
        </h1>
        <p style="font-size: 14.5px; color: var(--text-secondary); line-height: 1.6; margin: 0 0 26px;">
            <?= esc($err_message) ?>
        </p>
        <div style="display: flex; justify-content: center; gap: 10px; flex-wrap: wrap;">
            <a href="<?= esc($err_cta_href) ?>" class="btn btn-primary"><?= esc($err_cta_label) ?></a>
            <a href="<?= esc(url('/auth/verify_receipt')) ?>" class="btn btn-secondary">Verify Receipt</a>
        </div>
        <?php if (!empty($error_request_id)): ?>
            <p style="margin: 22px 0 0; font-size: 11.5px; color: var(--text-muted); font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;">
                Reference ID: <?= esc((string)$error_request_id) ?>
            </p>
        <?php endif; ?>
    </div>
</section>
