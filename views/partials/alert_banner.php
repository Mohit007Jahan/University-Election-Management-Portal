<?php
/**
 * Shared Partial: Alert / Status Banner
 * Expects: $alert_error (string), $alert_success (string)
 */
if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}
?>
<?php if (!empty($alert_error)): ?>
    <div class="auth-status status-error" role="alert" style="margin-bottom: 20px;">
        <span><?= uemp_icon('x-circle', 16) ?></span>
        <span><?= esc(ucfirst(str_replace('_', ' ', (string)$alert_error))) ?></span>
    </div>
<?php endif; ?>
<?php if (!empty($alert_success)): ?>
    <div class="auth-status status-success" role="status" style="margin-bottom: 20px;">
        <span><?= uemp_icon('check-circle', 16) ?></span>
        <span><?= esc(ucfirst(str_replace('_', ' ', (string)$alert_success))) ?></span>
    </div>
<?php endif; ?>
