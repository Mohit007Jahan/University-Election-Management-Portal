<?php
/**
 * Shared Partial: Status Badge
 * Expects: $badge_status (string)
 */
if (!defined('UEMP_ALLOWED')) {
    exit('No direct script access allowed');
}
$_st = strtolower(trim((string)($badge_status ?? '')));
$_cls = match ($_st) {
    'verified', 'approved', 'active', 'sent', 'result_publication', 'archive', 'success' => 'badge-success',
    'pending', 'draft', 'result_verification', 'campaign_period', 'warning' => 'badge-warning',
    'suspended', 'rejected', 'disqualified', 'failed', 'error', 'danger' => 'badge-danger',
    'voting_period', 'open' => 'badge-info',
    default => 'badge-muted',
};
?>
<span class="badge <?= $_cls ?>"><?= esc(ucwords(str_replace('_', ' ', $_st ?: 'unknown'))) ?></span>
