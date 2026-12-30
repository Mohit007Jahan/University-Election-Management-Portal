<?php
/**
 * UEMP - CLI Cron Worker: Prune expired audit_logs per audit_log_retention setting
 * Usage: php scripts/cron_cleanup_logs.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

define('UEMP_ALLOWED', true);
require_once dirname(__DIR__) . '/helpers.php';

$days = (int)get_global_setting('audit_log_retention', '90');
$days = max(7, min(365, $days > 0 ? $days : 90));
$cutoff = gmdate('Y-m-d H:i:sP', time() - ($days * 86400));

$db = Database::getInstance();
$stmt = $db->prepare("DELETE FROM audit_logs WHERE created_at < :cutoff");
$stmt->execute(['cutoff' => $cutoff]);
echo '[' . gmdate('c') . "] Deleted {$stmt->rowCount()} audit log row(s) older than {$days} day(s).\n";
