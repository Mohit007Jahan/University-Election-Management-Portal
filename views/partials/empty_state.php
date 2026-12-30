<?php
/**
 * Shared Partial: Empty State Card
 * Expects: $empty_icon (string), $empty_title (string), $empty_message (string)
 */
if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}
?>
<div class="empty-state" style="text-align:center; padding:42px 24px; border-radius:16px; box-shadow:var(--neo-inset-sm);">
    <div style="margin-bottom:10px; color:var(--text-muted);"><?= uemp_icon((string)($empty_icon ?? 'inbox'), 30) ?></div>
    <h3 style="margin:0 0 6px; font-size:17px; color:var(--text-primary);"><?= esc((string)($empty_title ?? 'Nothing here yet')) ?></h3>
    <p style="margin:0; font-size:13.5px; color:var(--text-muted);"><?= esc((string)($empty_message ?? 'No records match your current view.')) ?></p>
</div>
