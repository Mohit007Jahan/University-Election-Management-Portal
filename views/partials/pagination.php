<?php
/**
 * Shared Partial: Accessible Pagination Bar
 * Expects: $pg_page (int), $pg_total_pages (int), $pg_base_url (string)
 */
if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}
$_cur = max(1, (int)($pg_page ?? 1));
$_tot = max(1, (int)($pg_total_pages ?? 1));
$_base = (string)($pg_base_url ?? '?page=');
if ($_tot > 1):
?>
<nav aria-label="Pagination" style="display:flex; justify-content:center; align-items:center; gap:10px; margin-top:20px; flex-wrap:wrap;">
    <?php if ($_cur > 1): ?>
        <a href="<?= esc($_base . ($_cur - 1)) ?>" class="btn btn-secondary" style="padding:7px 14px; font-size:12.5px;">&larr; Prev</a>
    <?php endif; ?>
    <span class="tabular-nums" style="font-size:12.5px; color:var(--text-muted); padding:6px 12px; border-radius:10px; box-shadow:var(--neo-inset-sm);">Page <?= $_cur ?> of <?= $_tot ?></span>
    <?php if ($_cur < $_tot): ?>
        <a href="<?= esc($_base . ($_cur + 1)) ?>" class="btn btn-secondary" style="padding:7px 14px; font-size:12.5px;">Next &rarr;</a>
    <?php endif; ?>
</nav>
<?php endif; ?>
